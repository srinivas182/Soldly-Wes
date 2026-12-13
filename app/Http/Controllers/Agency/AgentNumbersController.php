<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Messaging\AgentNumbers;
use App\Domain\Messaging\MessageUsage;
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

/** Agents' own text numbers: principals give and take them back (Sprint 33.6). */
class AgentNumbersController extends Controller
{
    public function __construct(private readonly AgentNumbers $numbers, private readonly CurrentAgency $current) {}

    public static function routes(): void
    {
        Route::get('agent-numbers', [self::class, 'index'])->name('agent-numbers.index');
        Route::post('agent-numbers/{user}', [self::class, 'store'])->whereNumber('user')->middleware('throttle:10,1')->name('agent-numbers.store');
        Route::delete('agent-numbers/{user}', [self::class, 'destroy'])->whereNumber('user')->name('agent-numbers.destroy');
    }

    public function index(Request $request, MessageUsage $usage): Response
    {
        $agency = $this->agency();
        abort_unless($this->numbers->canManage($this->authUser($request), $agency->id), 403);
        $numbers = DB::table('agent_numbers')->where('agency_id', $agency->id)->where('status', 'active')->pluck('number', 'user_id');
        $team = User::query()->whereIn('id', DB::table('agency_user')->where('agency_id', $agency->id)->where('status', 'active')->select('user_id'))->orderBy('name')->get(['id', 'name']);

        return Inertia::render('areas/agency/agent-numbers', [
            'team' => $team->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'number' => $numbers[$u->id] ?? null])->values(),
            'available' => $this->numbers->available(),
            'usage' => $usage->summary($agency),
        ]);
    }

    public function store(Request $request, int $user): RedirectResponse
    {
        $agency = $this->agency();
        $agent = User::query()->findOrFail($user);
        $number = $this->numbers->give($agency, $agent, $this->authUser($request));

        return back()->with('status', "{$agent->name}’s number is {$number}. Texts they send go from it, and replies land in their inbox.");
    }

    public function destroy(Request $request, int $user): RedirectResponse
    {
        $this->numbers->release($this->agency(), User::query()->findOrFail($user), $this->authUser($request));

        return back()->with('status', 'Number given back. Their texts go from '.Brand::name().'’s number again.');
    }

    private function agency(): Agency
    {
        return $this->current->get() ?? abort(404);
    }
}
