<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Sre\SreAgentAccounts;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An agent's own socialrealestate.ai account (Sprint 31.3): see what would be shared, agree, and
 * disconnect. Principals invite their agents; each agent agrees for themselves.
 */
class SreAgentAccountController extends Controller
{
    public function __construct(private readonly SreAgentAccounts $accounts, private readonly CurrentAgency $current) {}

    public static function agentRoutes(): void
    {
        Route::get('socialrealestate', [self::class, 'show'])->name('sre.account');
        Route::post('socialrealestate/account', [self::class, 'store'])->defaults('area', 'agent')->middleware('throttle:5,60')->name('sre.account.store');
        Route::delete('socialrealestate/account', [self::class, 'destroy'])->name('sre.account.destroy');
    }

    public static function agencyRoutes(): void
    {
        Route::post('socialrealestate/account', [self::class, 'store'])->defaults('area', 'agency')->middleware('throttle:5,60')->name('sre.account.store');
        Route::post('socialrealestate/invite', [self::class, 'invite'])->middleware('throttle:5,60')->name('sre.invite');
    }

    public function show(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('areas/agent/sre', ['sre' => $this->accounts->panel($user, $this->agentAgency($user))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Tick the box to agree to sharing these details.']);
        $agency = $request->route('area') === 'agency' ? $this->current->get() : $this->agentAgency($user);
        $this->accounts->create($user, $agency);

        return back()->with('status', 'Your socialrealestate.ai account is ready. Your listings can go there now.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->accounts->disconnect($this->user($request));

        return back()->with('status', 'Disconnected. Your socialrealestate.ai account is still yours.');
    }

    public function invite(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        abort_unless($agency->principals()->contains('id', $user->id), 403);
        $count = $this->accounts->invite($agency, $user);

        return back()->with('status', $count === 0 ? 'Every agent already has a socialrealestate.ai account.' : "Invited {$count} agent".($count === 1 ? '' : 's').'. Each one agrees for themselves.');
    }

    private function agentAgency(User $user): ?Agency
    {
        $agencyId = AgentProfile::query()->withoutGlobalScopes()->where('user_id', $user->id)->value('agency_id');

        return is_numeric($agencyId) ? Agency::query()->whereKey((int) $agencyId)->first() : null;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
