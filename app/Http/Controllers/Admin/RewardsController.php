<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ideas\Idea;
use App\Domain\Ideas\Rewards;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: reward rules, giving credits by hand, and thank-you posts people said yes to (Sprint 35.2). */
class RewardsController extends Controller
{
    public function __construct(private readonly Rewards $rewards) {}

    /** Inside the admin group. */
    public static function routes(): void
    {
        Route::get('rewards', [self::class, 'index'])->name('rewards.index');
        Route::put('rewards/rules', [self::class, 'rules'])->middleware('platform:super_admin')->name('rewards.rules');
        Route::post('rewards/give', [self::class, 'give'])->middleware('platform:super_admin')->name('rewards.give');
        Route::post('rewards/posts/{idea}', [self::class, 'posted'])->whereNumber('idea')->name('rewards.posted');
    }

    public function index(): Response
    {
        return Inertia::render('admin/rewards', [
            'rules' => $this->rewards->rules(),
            'posts' => Idea::query()->with('user:id,name')->where('shoutout', 'yes')->whereNull('shoutout_posted_at')->latest('shipped_at')->limit(50)->get()
                ->map(fn (Idea $i) => ['id' => $i->id, 'title' => $i->title, 'post' => $i->shoutout_post, 'who' => $i->user?->name])->values(),
            'given' => DB::table('ai_credit_entries')->join('users', 'users.id', '=', 'ai_credit_entries.user_id')->where('ai_credit_entries.amount', '>', 0)
                ->latest('ai_credit_entries.id')->limit(50)->get(['users.name', 'users.email', 'ai_credit_entries.amount', 'ai_credit_entries.reason', 'ai_credit_entries.note', 'ai_credit_entries.created_at'])
                ->map(fn ($r) => ['who' => $r->name.' ('.$r->email.')', 'amount' => (int) $r->amount, 'reason' => $r->reason, 'note' => $r->note, 'at' => Carbon::parse($r->created_at)->toIso8601String()])->values(),
            'founding' => User::query()->whereNotNull('founding_contributor_at')->count(),
        ]);
    }

    public function rules(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'idea_shipped' => ['required', 'integer', 'min:0', 'max:10000'], 'problem_confirmed' => ['required', 'integer', 'min:0', 'max:10000'],
            'security_confirmed' => ['required', 'integer', 'min:0', 'max:10000'], 'monthly_cap' => ['required', 'integer', 'min:0', 'max:100000'],
            'credit_months' => ['required', 'integer', 'min:1', 'max:60'], 'founding_until' => ['required', 'date'],
        ]);
        $this->rewards->saveRules($data, $this->authUser($request));

        return back()->with('status', 'Reward rules saved.');
    }

    public function give(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'amount' => ['required', 'integer', 'min:1', 'max:10000'], 'note' => ['required', 'string', 'min:3', 'max:200']]);
        $user = User::query()->where('email', mb_strtolower((string) $data['email']))->first();
        if ($user === null) {
            return back()->withErrors(['email' => 'No one has that email.']);
        }
        $this->rewards->give($user, (int) $data['amount'], 'hq_grant', (string) $data['note'], $this->authUser($request));

        return back()->with('status', "Gave {$data['amount']} credits to {$user->name}.");
    }

    public function posted(int $idea): RedirectResponse
    {
        Idea::query()->where('shoutout', 'yes')->findOrFail($idea)->forceFill(['shoutout_posted_at' => now()])->save();

        return back();
    }
}
