<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Marketing\Analytics\Channel;
use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Analytics\FunnelEvent;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super admin: the public-site funnel over the last 7, 30 or 90 days, by step and by channel
 * (unique visits).
 */
class FunnelController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $days = in_array($request->integer('days'), [7, 30, 90], true) ? $request->integer('days') : 30;
        $since = now()->subDays($days);

        $rows = FunnelEvent::query()
            ->where('created_at', '>=', $since)
            ->selectRaw('event, channel, COUNT(DISTINCT visitor) as visits')
            ->groupBy('event', 'channel')
            ->get();

        $byStep = [];
        foreach (Funnel::STEPS as $event => $label) {
            $byStep[] = ['event' => $event, 'label' => $label, 'visits' => (int) FunnelEvent::query()->where('created_at', '>=', $since)->where('event', $event)->distinct()->count('visitor')];
        }

        $channels = [];
        foreach (Channel::cases() as $channel) {
            $counts = [];
            foreach (array_keys(Funnel::STEPS) as $event) {
                $row = $rows->first(fn ($r) => $r->getAttribute('event') === $event && $r->getAttribute('channel') === $channel->value);
                $counts[$event] = $row === null ? 0 : (int) $row->getAttribute('visits');
            }
            if (array_sum($counts) > 0) {
                $channels[] = ['channel' => $channel->value, 'label' => $channel->label(), 'counts' => $counts];
            }
        }

        return Inertia::render('admin/funnel', ['days' => $days, 'steps' => $byStep, 'channels' => $channels]);
    }
}
