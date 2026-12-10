<?php

namespace App\Http\Controllers\Rental;

use App\Domain\Inspection\InspectionAccess;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Rental\Handoff\TenancyHandoff;
use App\Domain\Rental\Handoff\TenancyHandoffs;
use App\Domain\Rental\Models\RentalApplication;
use App\Domain\Rental\Models\RentalApplicationDocument;
use App\Domain\Rental\RentalApplications;
use App\Domain\Rental\TenantSelection;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Applications for a rental listing, for the landlord or the agency (Sprint 17.3). */
class ApplicationsController extends Controller
{
    public function __construct(private readonly InspectionAccess $access, private readonly RentalApplications $applications) {}

    public static function routes(string $area): void
    {
        Route::get('listings/{listing}/applications', [self::class, 'index'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->name('listings.applications');
        Route::get('listings/{listing}/applications/{application}/documents/{document}', [self::class, 'document'])->defaults('area', $area)
            ->where('listing', '[0-9a-z]{26}')->whereNumber(['application', 'document'])->name('listings.applications.document');
        // Choosing a tenant (Sprint 17.4).
        foreach (['shortlist', 'approve', 'decline', 'handoff'] as $action) {
            Route::post("listings/{listing}/applications/{application}/{$action}", [self::class, $action])->defaults('area', $area)
                ->where('listing', '[0-9a-z]{26}')->whereNumber('application')->middleware('throttle:30,1')->name("listings.applications.{$action}");
        }
        Route::get('listings/{listing}/applications/{application}/tenancy.csv', [self::class, 'tenancy'])->defaults('area', $area)
            ->where('listing', '[0-9a-z]{26}')->whereNumber('application')->name('listings.applications.tenancy');
    }

    public function index(Request $request, string $listing, TenancyHandoffs $handoffsService): Response
    {
        $model = $this->listing($request, $listing);
        $rows = RentalApplication::query()->with('applicant.verification')->where('listing_id', $model->id)->where('status', '!=', 'withdrawn')
            ->orderByRaw("case status when 'approved' then 0 when 'shortlisted' then 1 when 'submitted' then 2 else 3 end")->latest('submitted_at')->get();
        $handoffs = TenancyHandoff::query()->whereIn('rental_application_id', $rows->pluck('id'))->get()->groupBy('rental_application_id');
        $docs = RentalApplicationDocument::query()->whereIn('id', $rows->pluck('document_ids')->flatten()->filter()->all())->get()->keyBy('id');

        return Inertia::render('listing/applications', [
            'area' => $request->route('area'),
            'listing' => ['id' => $model->public_id, 'address' => $model->displayAddress(), 'rent_per_week' => $model->rent_per_week],
            'agency' => $model->agency_id !== null && $model->seller_id === null,
            'providers' => $model->agency_id !== null && $model->seller_id === null ? $handoffsService->options() : [],
            'applications' => $rows->map(fn (RentalApplication $a) => [
                'id' => $a->id,
                'status' => $a->status,
                'label' => $a->label(),
                'decided_at' => $a->decided_at?->toIso8601String(),
                'decision_message' => $a->decision_message,
                'handoffs' => ($handoffs->get($a->id) ?? collect())->map(fn (TenancyHandoff $h) => ['provider' => $h->provider, 'status' => $h->status, 'error' => $h->error])->values(),
                'references' => count((array) ($a->snapshot['history'] ?? [])) + count(array_filter((array) ($a->snapshot['employment'] ?? []), fn ($j) => is_array($j) && filled($j['contact'] ?? null))),
                'details' => $a->snapshot,
                'move_in_on' => $a->move_in_on?->toDateString(),
                'lease_months' => $a->lease_months,
                'rent_per_week' => $a->rent_per_week,
                'message' => $a->message,
                'id_verified' => $a->id_verified,
                'submitted_at' => $a->submitted_at?->toIso8601String(),
                'income_ratio' => $model->rent_per_week ? round((int) ($a->snapshot['income_per_week'] ?? 0) / $model->rent_per_week, 1) : null,
                'documents' => collect($a->document_ids ?? [])->map(fn (int $id) => $docs->get($id))->filter()
                    ->map(fn (RentalApplicationDocument $d) => ['id' => $d->id, 'label' => $d->label(), 'name' => $d->original_name, 'deleted' => $d->file_deleted_at !== null])->values(),
            ])->values(),
        ]);
    }

    public function document(Request $request, string $listing, int $application, int $document, AuditLogger $audit): HttpResponse
    {
        $model = $this->listing($request, $listing);
        $app = RentalApplication::query()->where('listing_id', $model->id)->findOrFail($application);
        abort_unless(in_array($document, $app->document_ids ?? [], true), 404);
        $doc = RentalApplicationDocument::query()->where('rental_applicant_id', $app->rental_applicant_id)->findOrFail($document);
        $audit->log('rental.document_viewed', $model, [], ['application' => $app->id, 'document' => $doc->id], $this->user($request));

        return response($this->applications->read($doc), 200, ['Content-Type' => $doc->mime, 'Content-Disposition' => 'attachment; filename="'.Str::slug($doc->label()).'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function shortlist(Request $request, string $listing, int $application, TenantSelection $selection): RedirectResponse
    {
        [$model, $app] = $this->application($request, $listing, $application);
        $selection->shortlist($app, $request->boolean('on', true), $this->user($request));

        return back()->with('status', $request->boolean('on', true) ? 'Added to your shortlist.' : 'Taken off your shortlist.');
    }

    public function approve(Request $request, string $listing, int $application, TenantSelection $selection): RedirectResponse
    {
        [, $app] = $this->application($request, $listing, $application);
        $data = $request->validate(['message' => ['nullable', 'string', 'max:2000'], 'off_market' => ['boolean'], 'decline_others' => ['boolean']]);
        $selection->approve($app, $this->user($request), $data['message'] ?? null, (bool) ($data['off_market'] ?? true), (bool) ($data['decline_others'] ?? false));

        return back()->with('status', 'Approved. '.($app->snapshot['name'] ?? 'The applicant').' has your message.');
    }

    public function decline(Request $request, string $listing, int $application, TenantSelection $selection): RedirectResponse
    {
        [, $app] = $this->application($request, $listing, $application);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $selection->decline($app, $this->user($request), $data['note'] ?? null);

        return back()->with('status', 'Declined. They have been told kindly, without reasons.');
    }

    public function handoff(Request $request, string $listing, int $application, TenancyHandoffs $handoffs): RedirectResponse
    {
        [$model, $app] = $this->application($request, $listing, $application);
        abort_if($model->seller_id !== null, 404);
        $data = $request->validate(['provider' => ['required', 'string', 'max:20']]);
        $handoff = $handoffs->send($app, (string) $data['provider'], $this->user($request));

        return back()->with('status', $handoff->status === 'sent' ? 'Sent to '.($handoffs->providers()[$handoff->provider]->name()).'.' : 'Not sent: '.$handoff->error);
    }

    public function tenancy(Request $request, string $listing, int $application, TenancyHandoffs $handoffs): HttpResponse
    {
        [, $app] = $this->application($request, $listing, $application);
        abort_unless($app->status === 'approved', 404);

        return response($handoffs->csv($app), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="tenancy-'.$app->id.'.csv"',
            'Cache-Control' => 'private, no-store']);
    }

    /** @return array{0: Listing, 1: RentalApplication} */
    private function application(Request $request, string $listing, int $application): array
    {
        $model = $this->listing($request, $listing);

        return [$model, RentalApplication::query()->with('listing')->where('listing_id', $model->id)->findOrFail($application)];
    }

    private function listing(Request $request, string $publicId): Listing
    {
        return $this->access->listings($this->user($request), (string) $request->route('area'))->where('public_id', $publicId)
            ->where('listing_type', ListingType::Rental->value)->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
