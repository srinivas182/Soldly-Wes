<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Billing\Gst;
use App\Domain\Copilot\Copilot;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** The agency's Soldly AI credits (Sprint 39.1): included, used by what and by whom, top-ups. */
class AiCreditsController extends Controller
{
    public function __construct(private readonly AiCredits $credits, private readonly CurrentAgency $current) {}

    public static function routes(): void
    {
        Route::get('ai-credits', [self::class, 'index'])->name('ai-credits.index');
        Route::post('ai-credits/top-up', [self::class, 'topUp'])->middleware('throttle:5,1')->name('ai-credits.top-up');
        Route::redirect('copilot-usage', '/agency/ai-credits'); // the copilot's own page until Sprint 39.1
    }

    public function index(Request $request): Response
    {
        abort_unless($this->current->role() === AgencyRole::Principal, 403);
        $agencyId = (int) $this->current->id();
        $period = AiCredits::period();
        $uses = DB::table('agency_ai_credits')->where('agency_id', $agencyId)->where('kind', 'use')->where('period', $period);
        $bySource = (clone $uses)->selectRaw('source, sum(credits) as n')->groupBy('source')->pluck('n', 'source');
        $byPerson = (clone $uses)->whereNotNull('user_id')->selectRaw('user_id, sum(credits) as n')->groupBy('user_id')->orderByDesc('n')->pluck('n', 'user_id');
        $names = User::query()->whereIn('id', $byPerson->keys())->pluck('name', 'id');
        $outcomes = CopilotRequest::query()->where('agency_id', $agencyId)->where('created_at', '>=', now('Australia/Sydney')->startOfMonth()->utc())
            ->whereNotNull('outcome')->selectRaw('outcome, count(*) as n')->groupBy('outcome')->pluck('n', 'outcome');
        $pack = $this->credits->pack();

        return Inertia::render('areas/agency/ai-credits', [
            'summary' => $this->credits->summary($agencyId),
            'bySource' => collect(AiCredits::SOURCES)->map(fn (string $label, string $key) => ['label' => Brand::text($label), 'used' => (int) ($bySource[$key] ?? 0)])->values(),
            'byPerson' => $byPerson->map(fn ($n, $id) => ['name' => $names[$id] ?? 'Former staff', 'used' => (int) $n])->values(),
            'pack' => ['credits' => $pack['credits'], 'price_cents' => $pack['price_cents'], 'gst_cents' => Gst::on($pack['price_cents'])],
            'topups' => DB::table('agency_ai_credits')->where('agency_id', $agencyId)->where('kind', 'topup')->latest('id')->limit(12)->get()
                ->map(fn ($t) => ['id' => $t->id, 'credits' => (int) $t->credits, 'price_cents' => (int) $t->price_cents, 'at' => (string) $t->created_at])->values(),
            'outcomes' => ['used' => (int) ($outcomes['used'] ?? 0), 'edited' => (int) ($outcomes['edited'] ?? 0), 'discarded' => (int) ($outcomes['discarded'] ?? 0)],
            'copilotOn' => app(Copilot::class)->available(),
        ]);
    }

    public function topUp(Request $request): RedirectResponse
    {
        abort_unless($this->current->role() === AgencyRole::Principal, 403);
        $agency = $this->current->get();
        abort_unless($agency instanceof Agency, 404);
        $by = $request->user();
        abort_unless($by instanceof User, 403);
        // One pack per minute: a double click or a second tab does not buy twice (CRED-02, 19 Dec 2026).
        $recent = DB::table('agency_ai_credits')->where('agency_id', $agency->id)->where('kind', 'topup')->where('created_at', '>=', now()->subMinute())->exists();
        if ($recent) {
            return back()->with('status', 'You just added a pack of AI credits a moment ago, so we didn’t add another. Try again in a minute if you need more.');
        }
        $credits = $this->credits->topUp($agency, $by);

        return back()->with('status', "{$credits} AI credits added. They’re on your next invoice and never expire.");
    }
}
