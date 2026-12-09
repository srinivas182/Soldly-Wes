<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\SellerReport;
use App\Domain\Marketplace\SellerReports;
use App\Domain\Marketplace\VendorReports;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An agency listing's vendor report (Sprint 11.5): who gets it and how often, this week's note
 * (with an AI draft the agent edits), hold this week, send now, and every report sent.
 */
class VendorReportsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly VendorReports $reports) {}

    public static function routes(string $area): void
    {
        $id = '[0-9a-z]{26}';
        Route::get('listings/{listing}/vendor-report', [self::class, 'show'])->defaults('area', $area)->where('listing', $id)->name('vendor-report.show');
        Route::put('listings/{listing}/vendor-report', [self::class, 'update'])->defaults('area', $area)->where('listing', $id)->name('vendor-report.update');
        Route::post('listings/{listing}/vendor-report/draft', [self::class, 'draft'])->defaults('area', $area)->where('listing', $id)->middleware('throttle:10,1')->name('vendor-report.draft');
        Route::post('listings/{listing}/vendor-report/send', [self::class, 'send'])->defaults('area', $area)->where('listing', $id)->middleware('throttle:10,1')->name('vendor-report.send');
    }

    public function show(Request $request, string $listing): Response
    {
        $model = $this->listing($request, $listing);
        $s = $this->reports->settings($model);
        $preview = app(SellerReports::class)->build($model, now('Australia/Sydney')->subDays(7)->startOfDay(), keep: false);

        return Inertia::render('pipeline/vendor-report', [
            'area' => $this->area($request),
            'listing' => ['id' => $model->public_id, 'address' => $model->displayAddress()],
            'included' => $this->reports->included($this->agency()),
            'settings' => ['frequency' => $s->frequency, 'recipients' => $s->recipients ?? [], 'held' => $s->held_until !== null && $s->held_until->isFuture(), 'note' => $s->note,
                'last_sent_at' => $s->last_sent_at?->setTimezone('Australia/Sydney')->format('j M g:ia')],
            'preview' => $preview->toDisplay(),
            'sent' => SellerReport::query()->where('listing_id', $model->id)->whereNotNull('sent_at')->latest('week_starting')->limit(26)->get()
                ->map(fn (SellerReport $r) => [...$r->toDisplay(), 'sent_to' => $r->sent_to ?? []])->values(),
            'vendor_url' => url('/vendor/'.$this->reports->vendorToken($model)),
            'ai' => app(AiClient::class)->available(),
        ]);
    }

    public function update(Request $request, string $listing): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $data = $request->validate([
            'frequency' => ['required', Rule::in(['weekly', 'fortnightly', 'off'])],
            'recipients' => ['array', 'max:6'], 'recipients.*.name' => ['required', 'string', 'max:120'], 'recipients.*.email' => ['required', 'email', 'max:190'],
            'held' => ['boolean'], 'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $s = $this->reports->settings($model);
        $note = isset($data['note']) && trim((string) $data['note']) !== '' ? trim((string) $data['note']) : null;
        $s->forceFill([
            'frequency' => $data['frequency'], 'recipients' => array_values(array_map(fn ($r) => ['name' => trim($r['name']), 'email' => mb_strtolower(trim($r['email']))], (array) ($data['recipients'] ?? []))),
            'held_until' => ($data['held'] ?? false) ? now('Australia/Sydney')->endOfWeek()->addWeek()->toDateString() : null,
            'note' => $note, 'note_written_at' => $note !== $s->note ? now() : $s->note_written_at,
        ])->save();

        return back()->with('status', ($data['held'] ?? false) ? 'Saved. Next Monday\'s report is held.' : 'Saved.');
    }

    public function draft(Request $request, string $listing): JsonResponse
    {
        return response()->json(['note' => $this->reports->draftNote($this->listing($request, $listing))]);
    }

    public function send(Request $request, string $listing): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        abort_unless($this->reports->included($this->agency()), 403, 'Vendor reports come with the Pro and Network plans.');
        $this->reports->send($model, now('Australia/Sydney')->subDays(7)->startOfDay(), $this->user($request));

        return back()->with('status', 'Sent to the vendors.');
    }

    private function listing(Request $request, string $publicId): Listing
    {
        $query = Listing::acrossAgencies()->where('agency_id', (int) $this->current->id())->whereNull('seller_id')->where('public_id', $publicId);
        if ($this->area($request) === 'agent') {
            $query->where('lead_agent_id', $this->user($request)->id);
        }

        return $query->firstOrFail();
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail((int) $this->current->id());
    }

    private function area(Request $request): string
    {
        return $request->route('area') === 'agent' ? 'agent' : 'agency';
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
