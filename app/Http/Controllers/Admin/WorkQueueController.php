<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Hq\WorkQueue;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** The HQ work queue (Sprint 59.2): everything waiting for a person at HQ, in one list. */
class WorkQueueController extends Controller
{
    public static function routes(): void
    {
        Route::get('queue', [self::class, 'index'])->name('queue');
        Route::post('queue/assign', [self::class, 'assign'])->middleware('throttle:60,1')->name('queue.assign');
    }

    public function index(Request $request, WorkQueue $queue): Response
    {
        $user = $this->staff($request);

        return Inertia::render('admin/queue', [
            'items' => $queue->items(),
            'groups' => WorkQueue::GROUPS,
            'staff' => User::query()->whereNotNull('platform_role')->orderBy('name')->get(['id', 'name'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'me' => $user->id,
        ]);
    }

    public function assign(Request $request, AuditLogger $audit, WorkQueue $queue): RedirectResponse
    {
        $user = $this->staff($request);
        $data = $request->validate(['key' => ['required', 'string', 'max:80', 'regex:/^[a-z-]+-\d+$/'], 'user_id' => ['nullable', 'integer']]);
        $to = isset($data['user_id']) ? User::query()->whereNotNull('platform_role')->find((int) $data['user_id']) : null;
        abort_if(isset($data['user_id']) && $to === null, 422, 'That person is not HQ staff.');
        $queue->assign((string) $data['key'], $to, $user);
        $audit->log('hq.queue_assigned', null, [], ['item' => $data['key'], 'to' => $to?->id], $user);

        return back()->with('status', $to === null ? 'Nobody is looking after it now.' : ($to->is($user) ? 'It’s yours.' : 'Given to '.$to->name.'.'));
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPlatformStaff(), 403);

        return $user;
    }
}
