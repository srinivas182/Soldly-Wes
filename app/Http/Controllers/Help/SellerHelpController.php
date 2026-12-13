<?php

namespace App\Http\Controllers\Help;

use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\HelpBookings;
use App\Domain\Marketplace\HelpPayments;
use App\Domain\Marketplace\HelpWork;
use App\Domain\Marketplace\MarketplaceDirectory;
use App\Domain\Marketplace\MarketplaceRanking;
use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Reviews;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use App\Support\Leave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Get Help for sellers (Sprint 10.2): choose a task and a property, see the top three local
 * agencies with their prices and why they rank there, book, and follow the job to done.
 */
class SellerHelpController extends Controller
{
    public function __construct(private readonly HelpBookings $bookings, private readonly MarketplaceDirectory $directory, private readonly HelpPayments $payments, private readonly HelpWork $work) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $listings = Listing::acrossAgencies()->where('seller_id', $user->id)->whereNull('agency_id')->latest('id')->get();
        $estimates = PriceEstimate::query()->where('user_id', $user->id)->whereNotNull('suburb_id')->latest('id')->limit(5)->get();
        $task = (string) $request->query('task', '');
        $property = $this->chosen($request, $user);

        $shortlist = null;
        if ($property !== null && array_key_exists($task, (array) config('marketplace.tasks'))) {
            [$suburb, $listing] = $this->suburb($property);
            $included = HelpBookings::included($listing, $task);
            $rows = $suburb === null ? [] : $this->bookings->shortlist($suburb, $task, $included);
            $places = (int) config('marketplace.shortlist', 3);
            $card = fn (array $r) => [
                ...$this->directory->card($r['marketplace']->agency),
                'price' => $included ? 'Included in your Assisted package' : AgencyService::money($r['service']->price_cents),
                'distance' => round($r['distance'], 1),
                'score' => $r['score'],
                'parts' => $r['parts'],
                'hours' => $r['marketplace']->availability,
            ];
            $shortlist = [
                'top' => array_map($card, array_slice($rows, 0, $places)),
                'more' => array_map($card, array_slice($rows, $places)),
                'included' => $included,
                'why' => MarketplaceRanking::explanation(),
            ];
        }

        // Sellers on an agency's storefront: that agency looks after their sale (Sprint 24.3).
        $withAgency = Listing::acrossAgencies()->with('agency:id,name,phone,email')->where('seller_id', $user->id)->whereNotNull('agency_id')->latest('id')->get();

        return Inertia::render('help/index', [
            'area' => $listings->isNotEmpty() || $withAgency->isNotEmpty() ? 'seller' : 'buyer',
            'agency_listings' => $withAgency->map(fn (Listing $l) => ['address' => $l->displayAddress(), 'agency' => $l->agency?->name, 'phone' => $l->agency?->phone, 'email' => $l->agency?->email])->values(),
            'properties' => [
                ...$listings->map(fn (Listing $l) => ['key' => 'listing:'.$l->public_id, 'label' => $l->displayAddress(), 'assisted' => $l->package?->slug === 'assisted'])->all(),
                ...$estimates->map(fn (PriceEstimate $e) => ['key' => 'estimate:'.$e->public_id, 'label' => $e->address_label.' (price estimate)', 'assisted' => false])->all(),
            ],
            'tasks' => collect((array) config('marketplace.tasks'))->map(fn (array $t, string $k) => ['value' => $k, 'label' => $t['label'], 'help' => $t['help'], 'scheduled' => (bool) $t['scheduled']])->values(),
            'chosen' => ['task' => $task, 'property' => $property === null ? '' : ($property instanceof Listing ? 'listing:'.$property->public_id : 'estimate:'.$property->public_id)],
            'shortlist' => $shortlist,
            'mobile' => (string) $user->phone,
            'jobs' => HelpTask::query()->where('seller_id', $user->id)->with('agency')->latest('id')->limit(20)->get()->map(fn (HelpTask $t) => [
                'id' => $t->id,
                'label' => $t->label(),
                'address' => $t->address,
                'agency' => $t->agency?->name,
                'when' => $t->when(),
                'status' => $t->statusLabel(),
            ])->values(),
            'fee_percent' => (int) config('marketplace.fee_bps') / 100,
        ]);
    }

    public function book(Request $request): HttpResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'task' => ['required', Rule::in(array_keys((array) config('marketplace.tasks')))],
            'property' => ['required', 'string', 'max:40'],
            'agency_id' => ['required', 'integer'],
            'scheduled_for' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'due_by' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'mobile' => ['required', 'string', 'max:32'],
            'agree' => ['accepted'],
        ], ['agree.accepted' => 'Please read and agree to how Get Help works.']);
        $property = $this->resolve((string) $data['property'], $user);
        abort_if($property === null, 404);

        $task = $this->bookings->book($user, $property, (string) $data['task'], [
            'agency_id' => (int) $data['agency_id'],
            'scheduled_for' => $data['scheduled_for'] ?? null,
            'due_by' => $data['due_by'] ?? null,
            'notes' => $data['notes'] ?? null,
            'mobile' => (string) $data['mobile'],
            'agree' => true,
        ]);
        if ($user->phone === null || $user->phone === '') {
            $user->forceFill(['phone' => $data['mobile']])->save();
        }

        return $task->status === 'requested' ? $this->cardRedirect($task) : redirect('/get-help/tasks/'.$task->id)->with('status', 'Sent to the agency. They have '.(int) config('marketplace.response_hours').' business hours to accept.');
    }

    public function show(Request $request, HelpTask $task): Response
    {
        $this->owned($request, $task);
        $task->load(['agency', 'offers.agency', 'messages.user']);
        $tz = (string) config("sale.timezones.{$task->state}", 'Australia/Sydney');
        $items = (array) config("marketplace.checklists.{$task->task_type}", []);
        $signer = $task->envelope_id !== null ? EnvelopeSigner::query()->where('envelope_id', $task->envelope_id)->where('role', 'seller')->first() : null;
        $waiting = $task->offers->first(fn ($o) => $o->response === 'waiting' && $o->offered_at !== null);

        return Inertia::render('help/task', [
            'task' => [
                'id' => $task->id,
                'label' => $task->label(),
                'address' => $task->address,
                'when' => $task->when(),
                'status' => $task->status,
                'status_label' => $task->statusLabel(),
                'price' => $task->assisted ? ($task->task_type === 'signboard' ? 'Paid with your signboard add-on' : 'Included in your Assisted package') : AgencyService::money($task->price_cents),
                'charged' => $task->charged_cents > 0 ? AgencyService::money($task->charged_cents - $task->refunded_cents) : null,
                'agency' => $task->agency !== null ? $this->directory->card($task->agency) : null,
                'waiting_for' => $waiting?->agency->name,
                'waiting_until' => $waiting?->expires_at?->setTimezone($task->timezone())->format('g:ia D j M'),
                'sign_url' => $task->status === 'agreement_sent' && $signer !== null && $signer->signed_at === null ? $signer->url() : null,
                'agreement_wait' => $task->status === 'accepted' && $task->agreement_due_at !== null ? $task->agreement_due_at->setTimezone($task->timezone())->format('l j F') : null,
                'done_note' => $task->done_note,
                'can_cancel' => ! in_array($task->status, ['confirmed', 'cancelled', 'unmatched', 'done', 'disputed'], true) && $task->task_type !== 'signboard',
                'late_cancel' => $task->status === 'booked' && ! $task->assisted && $task->scheduled_for !== null && $task->scheduled_for->isBefore(now()->addHours((int) config('marketplace.free_cancel_hours', 24))),
                'needs_card' => in_array($task->status, ['requested', 'payment_failed'], true) && ! $task->assisted,
                'approve' => $task->status === 'approve',
                'disputed' => $task->status === 'disputed' ? $task->dispute_reason : null,
                'resolution' => $task->resolution,
                'proof' => $task->proof !== null ? [...$task->proof, 'photo' => isset($task->proof['photo']) ? '/get-help/tasks/'.$task->id.'/photo' : null] : null,
                'can_message' => in_array($task->status, [...HelpTask::ACTIVE, 'approve'], true) && $task->agency_id !== null,
            ],
            'suggestions' => $task->status === 'offered' ? $task->offers->filter(fn ($o) => $o->response === 'suggested' && $o->suggested_for !== null)->map(fn ($o) => [
                'offer' => $o->id,
                'agency' => $o->agency->name,
                'when' => $o->suggested_for?->copy()->setTimezone($tz)->format('l j F, g:ia'),
                'price' => $task->assisted ? 'Included' : AgencyService::money($o->price_cents),
            ])->values() : [],
            'can_review' => app(Reviews::class)->canReview($task),
            'review' => ($r = AgencyReview::query()->with('seller')->where('help_task_id', $task->id)->first()) !== null ? $r->toPublicArray() : null,
            'checklist' => array_map(fn ($item, $i) => ['label' => $item, 'done' => (bool) ($task->checklist[(string) $i] ?? false)], $items, array_keys($items)),
            'messages' => $task->messages->map(fn ($m) => ['id' => $m->id, 'side' => $m->side, 'name' => $m->user?->name, 'body' => $m->body, 'at' => $m->created_at->setTimezone($tz)->format('g:ia D j M')])->values(),
        ]);
    }

    public function message(Request $request, HelpTask $task): RedirectResponse
    {
        $this->owned($request, $task);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->work->message($task, $this->user($request), 'seller', (string) $data['body']);

        return back();
    }

    public function dispute(Request $request, HelpTask $task): RedirectResponse
    {
        $this->owned($request, $task);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']]);
        $this->work->dispute($task, $this->user($request), (string) $data['reason']);

        return back()->with('status', 'Thanks. Nothing is charged while the '.Brand::name().' team looks at it. We\'ll be in touch within one business day.');
    }

    public function review(Request $request, HelpTask $task): RedirectResponse
    {
        $this->owned($request, $task);
        $data = $request->validate(['stars' => ['required', 'integer', 'min:1', 'max:5'], 'text' => ['nullable', 'string', 'max:600']]);
        app(Reviews::class)->write($task, $this->user($request), (int) $data['stars'], $data['text'] ?? null);

        return back()->with('status', 'Thanks for your review. It helps other sellers choose.');
    }

    public function approve(Request $request, HelpTask $task): RedirectResponse
    {
        $this->owned($request, $task);
        $this->bookings->approve($task, $this->user($request));

        return back()->with('status', 'Confirmed.');
    }

    public function suggestion(Request $request, HelpTask $task, int $offer): RedirectResponse
    {
        $this->owned($request, $task);
        $data = $request->validate(['take' => ['required', 'boolean']]);
        $this->bookings->answerSuggestion($task, $offer, (bool) $data['take'], $this->user($request));

        return back()->with('status', $data['take'] ? 'New time agreed.' : 'We\'ve asked the next agency.');
    }

    public function photo(Request $request, HelpTask $task): StreamedResponse
    {
        $this->owned($request, $task);
        $path = (string) ($task->proof['photo'] ?? '');
        abort_if($path === '', 404);

        return Storage::disk((string) config('compliance.vault.disk', 'local'))->response($path);
    }

    public function card(Request $request, HelpTask $task): HttpResponse
    {
        $this->owned($request, $task);

        return $this->cardRedirect($task);
    }

    public function cardReturned(Request $request, HelpTask $task): RedirectResponse
    {
        $this->owned($request, $task);
        $session = (string) $request->query('session_id', '');
        $ok = $session !== '' && $this->bookings->cardSaved($task, $session);

        return redirect('/get-help/tasks/'.$task->id)->with('status', $ok ? 'Card saved. It is only charged when you confirm the job is done.' : 'Your card wasn\'t saved. Please try again.');
    }

    public function confirm(Request $request, HelpTask $task): RedirectResponse
    {
        $this->owned($request, $task);
        $this->bookings->confirm($task, $this->user($request));

        return back()->with('status', $task->refresh()->status === 'confirmed' ? 'Thanks for confirming.' : 'Your card didn\'t go through. Please add another card.');
    }

    public function cancel(Request $request, HelpTask $task): RedirectResponse
    {
        $this->owned($request, $task);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->bookings->cancel($task, 'seller', (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Cancelled.');
    }

    private function cardRedirect(HelpTask $task): HttpResponse
    {
        abort_unless($this->payments->configured(), 503, 'Payments are not available right now.');

        return Leave::to($this->payments->setupUrl($task, url('/get-help/tasks/'.$task->id.'/card/return'), url('/get-help/tasks/'.$task->id)));
    }

    private function chosen(Request $request, User $user): Listing|PriceEstimate|null
    {
        $key = (string) $request->query('property', '');
        if ($key === '' && $request->query('estimate')) {
            $key = 'estimate:'.$request->query('estimate');
        }
        if ($key === '' && $request->query('listing')) {
            $key = 'listing:'.$request->query('listing');
        }

        return $key === '' ? null : $this->resolve($key, $user);
    }

    private function resolve(string $key, User $user): Listing|PriceEstimate|null
    {
        [$type, $id] = array_pad(explode(':', $key, 2), 2, '');

        return match ($type) {
            'listing' => Listing::acrossAgencies()->where('public_id', $id)->where('seller_id', $user->id)->whereNull('agency_id')->first(),
            'estimate' => PriceEstimate::query()->where('public_id', $id)->where('user_id', $user->id)->first(),
            default => null,
        };
    }

    /**
     * @return array{0: Suburb|null, 1: Listing|null}
     */
    private function suburb(Listing|PriceEstimate $property): array
    {
        if ($property instanceof PriceEstimate) {
            return [$property->suburb, null];
        }

        return [$property->suburb_id !== null ? Suburb::query()->find($property->suburb_id)
            : Suburb::query()->whereRaw('lower(name) = ?', [mb_strtolower($property->suburb_name)])->where('postcode', $property->postcode)->first(), $property];
    }

    private function owned(Request $request, HelpTask $task): void
    {
        abort_unless($task->seller_id === $this->user($request)->id, 404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
