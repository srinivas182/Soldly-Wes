<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Shared\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Security (Sprint 62.2): security alerts and sign-in events from the audit log. Super admins only. */
class SecurityLogController extends Controller
{
    /** Audit events shown, grouped as the page's filters. */
    public const GROUPS = [
        'alerts' => ['security.alert.%'],
        'sign_ins' => ['auth.failed', 'auth.two_factor_failed', 'auth.new_device', 'auth.account_secured', 'auth.signed_out_others', 'auth.device_signed_out', 'auth.device_trusted'],
        'uploads' => ['security.upload_blocked', 'security.upload_scanner_unavailable'],
    ];

    public static function routes(): void
    {
        Route::get('security', [self::class, 'index'])->name('security');
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isSuperAdmin(), 403);

        $group = $request->string('show')->toString();
        $group = array_key_exists($group, self::GROUPS) ? $group : 'alerts';

        $rows = AuditLog::query()->with('user:id,name,email')
            ->where(function ($q) use ($group) {
                foreach (self::GROUPS[$group] as $event) {
                    str_contains($event, '%') ? $q->orWhere('event', 'like', $event) : $q->orWhere('event', $event);
                }
            })
            ->where('created_at', '>=', now()->subDays(30))
            ->latest('id')->limit(200)->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'event' => $log->event,
                'at' => $log->created_at->toIso8601String(),
                'who' => $log->user === null ? null : ['name' => $log->user->name, 'email' => $log->user->email],
                'ip' => $log->ip_address,
                'details' => $log->new_values ?? [],
            ])->all();

        $counts = [];
        foreach (self::GROUPS as $key => $events) {
            $counts[$key] = AuditLog::query()->where('created_at', '>=', now()->subDay())
                ->where(function ($q) use ($events) {
                    foreach ($events as $event) {
                        str_contains($event, '%') ? $q->orWhere('event', 'like', $event) : $q->orWhere('event', $event);
                    }
                })->count();
        }

        return Inertia::render('admin/security', ['rows' => array_values($rows), 'show' => $group, 'counts24h' => $counts]);
    }
}
