<?php

namespace App\Http\Controllers\Rental;

use App\Domain\Inspection\InspectionAccess;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Rental\Models\RentalApplication;
use App\Domain\Rental\Models\RentalApplicationDocument;
use App\Domain\Rental\RentalApplications;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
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
    }

    public function index(Request $request, string $listing): Response
    {
        $model = $this->listing($request, $listing);
        $rows = RentalApplication::query()->with('applicant.verification')->where('listing_id', $model->id)->where('status', '!=', 'withdrawn')->latest('submitted_at')->get();
        $docs = RentalApplicationDocument::query()->whereIn('id', $rows->pluck('document_ids')->flatten()->filter()->all())->get()->keyBy('id');

        return Inertia::render('listing/applications', [
            'area' => $request->route('area'),
            'listing' => ['id' => $model->public_id, 'address' => $model->displayAddress(), 'rent_per_week' => $model->rent_per_week],
            'applications' => $rows->map(fn (RentalApplication $a) => [
                'id' => $a->id,
                'status' => $a->status,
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
