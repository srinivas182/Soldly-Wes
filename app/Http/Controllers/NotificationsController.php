<?php

namespace App\Http\Controllers;

use App\Domain\Shared\Notifications\InAppNotifications;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** The notification bell and the notifications page (Sprint 14.7). */
class NotificationsController extends Controller
{
    public static function routes(): void
    {
        Route::get('notifications', [self::class, 'index'])->name('notifications.index');
        Route::get('notifications/latest', [self::class, 'latest'])->middleware('throttle:60,1')->name('notifications.latest');
        Route::post('notifications/read-all', [self::class, 'readAll'])->name('notifications.read-all');
        Route::get('notifications/{notification}', [self::class, 'open'])->whereUuid('notification')->name('notifications.open');
    }

    public function index(Request $request): Response
    {
        $page = $this->user($request)->notifications()->latest()->paginate(30);

        return Inertia::render('notifications', [
            'notifications' => collect($page->items())->map(fn (DatabaseNotification $n) => self::present($n))->all(),
            'unread' => $this->user($request)->unreadNotifications()->count(),
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage()],
        ]);
    }

    public function latest(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items' => $user->notifications()->latest()->limit(8)->get()->map(fn (DatabaseNotification $n) => self::present($n))->all(),
        ]);
    }

    /** Marks it read and goes to what it's about. */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $n = $this->user($request)->notifications()->whereKey($notification)->firstOrFail();
        $n->markAsRead();

        return redirect(InAppNotifications::path(is_string($n->data['url'] ?? null) ? $n->data['url'] : null) ?? '/notifications');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'All caught up.');
    }

    /** @return array{id: string, title: string, body: string|null, url: string|null, read: bool, at: string|null} */
    public static function present(DatabaseNotification $n): array
    {
        return ['id' => (string) $n->id, 'title' => (string) ($n->data['title'] ?? 'Update'), 'body' => ($n->data['body'] ?? '') !== '' ? (string) $n->data['body'] : null,
            'url' => is_string($n->data['url'] ?? null) ? $n->data['url'] : null, 'read' => $n->read_at !== null, 'at' => $n->created_at?->toIso8601String()];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
