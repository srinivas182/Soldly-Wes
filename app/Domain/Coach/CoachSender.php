<?php

namespace App\Domain\Coach;

use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Buyer\Models\PushSubscription;
use App\Domain\Buyer\Push\WebPush;
use App\Domain\Coach\Models\CoachPref;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends the morning tip and the evening cheer to phones (Sprint 42.6). Runs every 15 minutes: each person gets
 * at most one of each a day, at their chosen time in their own time zone, on weekdays unless they chose weekends.
 */
class CoachSender
{
    public function __construct(private readonly Coach $coach, private readonly WebPush $push) {}

    /** @return array{tips: int, cheers: int} */
    public function run(): array
    {
        $sent = ['tips' => 0, 'cheers' => 0];
        if (! $this->coach->hqOn() || ! $this->push->configured()) {
            return $sent;
        }
        $people = DB::table('agency_user')->join('agencies', 'agencies.id', '=', 'agency_user.agency_id')
            ->where('agency_user.status', MembershipStatus::Active->value)->where('agencies.coach_on', true)
            ->whereIn('agency_user.user_id', PushSubscription::query()->select('user_id'))
            ->orderBy('agency_user.user_id')->get(['agency_user.user_id', 'agency_user.agency_id', 'agency_user.role'])->unique('user_id');

        foreach ($people as $row) {
            $user = User::query()->find((int) $row->user_id);
            if ($user === null) {
                continue;
            }
            $pref = CoachPref::for($user->id);
            $now = now($pref->timezone);
            if (! $pref->weekends && $now->isWeekend()) {
                continue;
            }
            $home = in_array((string) $row->role, ['principal', 'admin'], true) ? '/agency' : '/agent';
            try {
                if ($pref->push_morning && $now->format('H:i') >= $pref->morning_at && $now->format('H:i') < $pref->evening_at) {
                    $tip = $this->coach->tip($user, (int) $row->agency_id);
                    if ($tip->pushed_at === null && $this->deliver($user, 'Your tip for today', $tip->text, $home)) {
                        $tip->forceFill(['pushed_at' => now()])->save();
                        $sent['tips']++;
                    }
                }
                if ($pref->push_evening && $now->format('H:i') >= $pref->evening_at && $now->format('H:i') < '22:00') {
                    $cheer = $this->coach->cheer($user, (int) $row->agency_id);
                    if ($cheer !== null && $cheer->pushed_at === null && $this->deliver($user, 'Nice work today', $cheer->text, $home)) {
                        $cheer->forceFill(['pushed_at' => now()])->save();
                        $sent['cheers']++;
                    }
                }
            } catch (Throwable) {
                // one person's problem doesn't stop the rest
            }
        }

        return $sent;
    }

    private function deliver(User $user, string $title, string $body, string $url): bool
    {
        $any = false;
        foreach (PushSubscription::query()->where('user_id', $user->id)->get() as $sub) {
            $any = $this->push->send($sub, ['title' => $title, 'body' => $body, 'url' => $url]) || $any;
        }

        return $any;
    }
}
