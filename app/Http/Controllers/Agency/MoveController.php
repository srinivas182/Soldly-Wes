<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Move\AgencyMove;
use App\Domain\Agency\Move\AgencyMoves;
use App\Domain\Agency\Move\Assist\SupportAccess;
use App\Domain\Agency\Move\Assist\SupportGrant;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "Move to Soldly": everything an agency needs to leave MRI or another CRM, in one place (Sprint 34.1). */
class MoveController extends Controller
{
    public function __construct(private readonly AgencyMoves $moves, private readonly CurrentAgency $current) {}

    /** Inside the principal-and-admin group; going live is for principals only. */
    public static function routes(): void
    {
        Route::get('move', [self::class, 'show'])->name('move');
        Route::put('move', [self::class, 'save'])->name('move.save');
        Route::put('move/checklist', [self::class, 'tick'])->name('move.checklist');
        Route::post('move/stop-sending', [self::class, 'stopSending'])->name('move.stop-sending');
        Route::middleware('agency.role:principal')->group(function (): void {
            SupportAccessController::routes(); // assisted moves (Sprint 34.5)
            Route::post('move/go-live', [self::class, 'goLive'])->middleware('throttle:5,1')->name('move.go-live');
            Route::post('move/disconnect', [self::class, 'disconnect'])->name('move.disconnect');
            Route::post('move/finish', [self::class, 'finish'])->name('move.finish');
        });
    }

    public function show(): Response
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $move = $this->moves->for($agency);
        $waiting = $this->moves->waiting($agency);

        $subscription = $agency->subscription;
        $trialing = $subscription !== null && $subscription->status === SubscriptionStatus::Trialing && $subscription->trial_ends_at !== null;

        $assist = app(SupportAccess::class);
        $grant = $assist->open($agency) ?? SupportGrant::query()->where('agency_id', $agency->id)->latest('id')->first();

        return Inertia::render('areas/agency/move', [
            'trial_ends_at' => $trialing ? $subscription->trial_ends_at->toIso8601String() : null, // the trial and the move together (Sprint 34.4)
            // Assisted moves (Sprint 34.5): asking, the access given, and everything the team did.
            'assist' => [
                'scope' => SupportAccess::SCOPE,
                'price_cents' => max(0, (int) app(Settings::class)->get('moves.assisted_price_cents', 0)),
                'is_support' => request()->attributes->get('support_grant') !== null,
                'grant' => $grant === null ? null : [
                    'id' => $grant->id, 'open' => $grant->isOpen(), 'until' => $grant->access_until->toIso8601String(), 'notes' => $grant->notes,
                    'scope' => $grant->scope, 'assignee' => $grant->assignee !== null ? strtok($grant->assignee->name, ' ') : null,
                    'more_time_requested' => $grant->more_time_requested_at !== null, 'activity' => $assist->activity($grant),
                ],
            ],
            'move' => $move === null ? null : [
                'source' => $move->source, 'source_name' => $move->source_name, 'label' => $this->moves->sourceLabel($move),
                'ends_on' => $move->old_system_ends_on?->toDateString(), 'status' => $move->status,
                'checklist' => $move->checklist ?? [], 'went_live_at' => $move->went_live_at?->toIso8601String(), 'report' => $move->go_live_report,
            ],
            'progress' => $this->moves->progress($agency, $move),
            'sources' => collect(AgencyMoves::SOURCES)->map(fn (array $s, string $key) => ['key' => $key, 'label' => $s['label'], 'api' => $s['crm'] !== null])->values(),
            'checklist' => collect(AgencyMoves::CHECKLIST)->map(fn (string $label, string $key) => ['key' => $key, 'label' => Brand::text($label)])->values(),
            'waiting' => $waiting->take(50)->map(fn ($l) => ['id' => $l->id, 'address' => $l->displayAddress()])->values(),
            'request_email' => $move === null ? null : $this->requestEmail($move, $agency->name),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $data = $request->validate([
            'source' => ['required', Rule::in(array_keys(AgencyMoves::SOURCES))],
            'source_name' => ['nullable', 'string', 'max:80'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $this->moves->save($agency, (string) $data['source'], $data['source_name'] ?? null, $data['ends_on'] ?? null, $this->authUser($request));

        return back()->with('status', 'Saved.');
    }

    public function tick(Request $request): RedirectResponse
    {
        $data = $request->validate(['item' => ['required', Rule::in(array_keys(AgencyMoves::CHECKLIST))], 'done' => ['required', 'boolean']]);
        $this->moves->tick($this->move(), (string) $data['item'], (bool) $data['done'], $this->authUser($request));

        return back();
    }

    public function goLive(Request $request): RedirectResponse
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $data = $request->validate(['documents_note' => ['nullable', 'string', 'max:500']]);
        $result = $this->moves->goLive($agency, $this->move(), $this->authUser($request), $data['documents_note'] ?? null);
        $held = count($result['held']);

        return back()->with('status', "{$result['live']} listings are live".($held > 0 ? "; {$held} need a fix first (listed below)." : '.'));
    }

    public function stopSending(Request $request): RedirectResponse
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $move = $this->move();
        $this->moves->stopSending($agency, $move, $this->authUser($request));

        return back()->with('status', Brand::name().' no longer writes anything back to '.$this->moves->sourceLabel($move).'.');
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $move = $this->move();
        $this->moves->disconnect($agency, $move, $this->authUser($request));

        return back()->with('status', 'Disconnected from '.$this->moves->sourceLabel($move).'. Everything already brought across stays.');
    }

    public function finish(Request $request): RedirectResponse
    {
        $this->moves->finish($this->move(), $this->authUser($request));

        return back()->with('status', 'Welcome to '.Brand::name().'. Your move is finished.');
    }

    private function move(): AgencyMove
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return $this->moves->for($agency) ?? abort(404);
    }

    /** @return array{subject: string, body: string} */
    private function requestEmail(AgencyMove $move, string $agency): array
    {
        $from = $this->moves->sourceLabel($move);

        return [
            'subject' => "{$agency}: full data export",
            'body' => implode("\n", [
                'Hello,',
                '',
                "{$agency} is moving to ".Brand::name().'. Please send us a full export of our data:',
                '',
                '1. All our listings in REAXML, including sold and leased ones, with photo and floor plan links and the listing agents.',
                '2. All our contacts as a CSV file, with email, mobile, other phone, address, categories or groups, the agent who looks after each contact, the date added, notes, and whether each person agreed to marketing.',
                '3. A list of our staff with their emails.',
                '',
                $move->old_system_ends_on !== null ? "Our service with {$from} ends on ".$move->old_system_ends_on->format('j F Y').'. We need the files before then.' : "We need the files before our service with {$from} ends.",
                '',
                'Thank you,',
                $agency,
            ]),
        ];
    }
}
