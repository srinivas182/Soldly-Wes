<?php

namespace App\Domain\Agent\Calendar;

use App\Domain\Agent\Models\CalendarConnection;
use App\Domain\Agent\Models\CalendarEvent;
use App\Domain\Agent\Tasks;
use App\Domain\Booking\Booking;
use App\Domain\Leads\Models\Appraisal;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Two-way calendar sync for agents (Sprint 14.4):
 * - the agent's own events come in as busy times (titles only when they aren't private);
 * - SoldSolo's appointments (open homes, private inspections and appraisals) go into the calendar;
 * - an appraisal moved in the calendar moves in SoldSolo. An inspection moved there becomes a task,
 *   because buyers who booked must be told, which happens when the agent moves it in SoldSolo.
 */
class CalendarSync
{
    public function __construct(private readonly CalendarProviders $providers, private readonly Tasks $tasks) {}

    public function sync(CalendarConnection $c): void
    {
        $provider = $this->providers->for($c->provider);
        try {
            if ((int) ($c->tokens['expires_at'] ?? 0) < now()->addMinutes(2)->getTimestamp()) {
                $c->tokens = $provider->refresh($c);
            }
            $this->pull($c, $provider);
            $this->push($c, $provider);
            $c->forceFill(['status' => 'active', 'last_error' => null, 'last_synced_at' => now()])->save();
        } catch (CalendarFailed $e) {
            $c->forceFill(['status' => $e->reconnect ? 'disconnected' : 'failing', 'last_error' => mb_substr($e->getMessage(), 0, 290)])->save();
        }
    }

    private function pull(CalendarConnection $c, CalendarProvider $provider): void
    {
        $changes = $provider->changes($c);
        foreach ($changes['events'] as $e) {
            $row = CalendarEvent::query()->where('calendar_connection_id', $c->id)->where('provider_event_id', $e['id'])->first();
            if ($row !== null && $row->source_type !== null) {
                $this->ours($c, $row, $e);

                continue;
            }
            if ($e['cancelled']) {
                $row?->delete();

                continue;
            }
            CalendarEvent::query()->updateOrCreate(['calendar_connection_id' => $c->id, 'provider_event_id' => $e['id']], [
                'user_id' => $c->user_id, 'starts_at' => $e['starts_at'], 'ends_at' => $e['ends_at'], 'busy' => $e['busy'], 'title' => $e['private'] ? null : $e['title'],
            ]);
        }
        $c->sync_token = $changes['sync_token'];
        CalendarEvent::query()->where('calendar_connection_id', $c->id)->whereNull('source_type')->where('ends_at', '<', now()->subDays(2))->delete();
    }

    /**
     * One of SoldSolo's appointments changed in the calendar.
     *
     * @param  array{id: string, starts_at: Carbon, ends_at: Carbon, busy: bool, private: bool, title: string|null, cancelled: bool}  $e
     */
    private function ours(CalendarConnection $c, CalendarEvent $row, array $e): void
    {
        if ($e['cancelled']) {
            $row->forceFill(['source_hash' => 'removed-by-agent'])->save(); // not put back; the appointment itself is unchanged

            return;
        }
        if ($e['starts_at']->equalTo($row->starts_at) && $e['ends_at']->equalTo($row->ends_at)) {
            return;
        }
        $user = User::query()->find($c->user_id);
        if ($row->source_type === 'appraisal' && ($appraisal = Appraisal::query()->find($row->source_id)) !== null && $e['starts_at']->isFuture()) {
            $appraisal->forceFill(['starts_at' => $e['starts_at'], 'minutes' => max(15, (int) $e['starts_at']->diffInMinutes($e['ends_at']))])->save();
        } elseif ($row->source_type === 'inspection' && ($inspection = Inspection::query()->find($row->source_id)) !== null && $user !== null) {
            $listing = Listing::acrossAgencies()->whereKey($inspection->listing_id)->first();
            if ($listing !== null && $listing->agency_id !== null) {
                $this->tasks->create($listing->agency_id, $user, [
                    'title' => 'Open home at '.$listing->displayAddress().' was moved in your calendar to '.$e['starts_at']->timezone('Australia/Sydney')->format('D j M, g:ia').'. Move it in '.Brand::name().' so everyone booked is told.',
                    'due_at' => now('Australia/Sydney')->toDateTimeString(), 'about_type' => 'listing', 'about_id' => $listing->id,
                ], 'calendar');
            }
        }
        $row->forceFill(['starts_at' => $e['starts_at'], 'ends_at' => $e['ends_at']])->save();
    }

    /** Puts the agent's coming appointments in the calendar, and updates or removes changed ones. */
    private function push(CalendarConnection $c, CalendarProvider $provider): void
    {
        $wanted = $this->appointments($c->user_id);
        $existing = CalendarEvent::query()->where('calendar_connection_id', $c->id)->whereNotNull('source_type')->get()->keyBy(fn (CalendarEvent $e) => $e->source_type.':'.$e->source_id);
        foreach ($wanted as $key => $a) {
            $row = $existing->get($key);
            $hash = hash('sha256', $a['title'].$a['starts_at']->getTimestamp().$a['ends_at']->getTimestamp().$a['location']);
            if ($row !== null && ($row->source_hash === $hash || $row->source_hash === 'removed-by-agent')) {
                continue;
            }
            $id = $provider->save($c, $row?->provider_event_id, $a['title'], $a['starts_at'], $a['ends_at'], $a['location'], $a['details']);
            CalendarEvent::query()->updateOrCreate(['calendar_connection_id' => $c->id, 'provider_event_id' => $id], [
                'user_id' => $c->user_id, 'starts_at' => $a['starts_at'], 'ends_at' => $a['ends_at'], 'busy' => true, 'title' => $a['title'],
                'source_type' => $a['type'], 'source_id' => $a['id'], 'source_hash' => $hash,
            ]);
            if ($row !== null && $row->provider_event_id !== $id) {
                $row->delete();
            }
        }
        foreach ($existing as $key => $row) {
            if (! isset($wanted[$key]) && $row->ends_at->isFuture()) {
                if ($row->source_hash !== 'removed-by-agent') {
                    $provider->delete($c, $row->provider_event_id);
                }
                $row->delete();
            }
        }
    }

    /**
     * The agent's appointments in the coming weeks, keyed "type:id".
     *
     * @return array<string, array{type: string, id: int, title: string, starts_at: Carbon, ends_at: Carbon, location: string, details: string}>
     */
    public function appointments(int $userId): array
    {
        $until = now()->addDays((int) config('calendar.days_ahead', 60));
        $out = [];
        foreach (Inspection::query()->where('host_user_id', $userId)->whereNull('cancelled_at')->where('starts_at', '>', now())->where('starts_at', '<', $until)->get() as $i) {
            $listing = Listing::acrossAgencies()->whereKey($i->listing_id)->first();
            $address = $listing?->displayAddress() ?? 'Inspection';
            $out["inspection:{$i->id}"] = ['type' => 'inspection', 'id' => $i->id, 'title' => ($i->type->value === 'private' ? 'Private inspection: ' : 'Open home: ').$address,
                'starts_at' => $i->starts_at, 'ends_at' => $i->ends_at, 'location' => $address, 'details' => 'From '.Brand::name().'. Change it in '.Brand::name().' so everyone booked is told.'];
        }
        foreach (Appraisal::query()->where('agent_id', $userId)->whereNull('outcome')->where('starts_at', '>', now())->where('starts_at', '<', $until)->get() as $a) {
            $deal = PipelineDeal::query()->withoutGlobalScopes()->whereKey($a->pipeline_deal_id)->first();
            $out["appraisal:{$a->id}"] = ['type' => 'appraisal', 'id' => $a->id, 'title' => 'Appraisal: '.($deal->name ?? $a->location), 'starts_at' => $a->starts_at,
                'ends_at' => $a->starts_at->copy()->addMinutes($a->minutes), 'location' => (string) $a->location, 'details' => 'From '.Brand::name().'. Move it here or in '.Brand::name().'.'];
        }

        // Sprint 33.3: calls and video calls people booked (appraisals are above).
        foreach (Booking::query()->with('contact')->where('user_id', $userId)->where('status', 'booked')->whereNull('appraisal_id')->where('starts_at', '>', now())->where('starts_at', '<', $until)->get() as $b) {
            $out["booking:{$b->id}"] = ['type' => 'booking', 'id' => $b->id, 'title' => $b->label().': '.$b->contact->displayName(), 'starts_at' => $b->starts_at,
                'ends_at' => $b->ends_at, 'location' => $b->kind === 'call' ? (string) ($b->contact->mobile ?? '') : '', 'details' => 'Booked through '.Brand::name().'. Change it in '.Brand::name().' so they are told.'];
        }

        return $out;
    }

    /**
     * Busy times from the agent's own calendar that overlap a time (SoldSolo's own appointments
     * aren't counted: SoldSolo already knows about those).
     *
     * @return Collection<int, CalendarEvent>
     */
    public static function busy(int $userId, Carbon $start, Carbon $end): Collection
    {
        return CalendarEvent::query()->where('user_id', $userId)->whereNull('source_type')->where('busy', true)
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->orderBy('starts_at')->get();
    }

    /** Stops a booking that clashes with the agent's calendar. @throws ValidationException */
    public static function ensureFree(int $userId, Carbon $start, Carbon $end, string $field = 'starts_at'): void
    {
        $clash = self::busy($userId, $start, $end)->first();
        if ($clash !== null) {
            $from = $clash->starts_at->timezone('Australia/Sydney')->format('g:ia');
            $to = $clash->ends_at->timezone('Australia/Sydney')->format('g:ia');
            throw ValidationException::withMessages([$field => "Your calendar shows you’re busy then ({$from} to {$to}). Choose another time."]);
        }
    }
}
