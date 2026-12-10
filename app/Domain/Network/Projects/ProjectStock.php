<?php

namespace App\Domain\Network\Projects;

use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Network\NetworkMembers;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Domain\Network\Projects\Models\DeveloperAccess;
use App\Domain\Network\Projects\Models\Lot;
use App\Domain\Network\Projects\Models\Project;
use App\Domain\Network\Projects\Models\Reservation;
use App\Domain\Network\Projects\Models\Stage;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Shared project stock (Sprint 18.4): lots that any approved network agent can hold and reserve for
 * a buyer, without double booking; the developer accepts reservations and sees progress; exchange
 * and settlement flow into the agent's pipeline, so referral fees and revenue share follow.
 */
class ProjectStock
{
    public const CSV_COLUMNS = ['lot', 'stage', 'bedrooms', 'bathrooms', 'car_spaces', 'internal_m2', 'external_m2', 'land_m2', 'level', 'aspect', 'price'];

    public function __construct(private readonly NetworkMembers $members, private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data */
    public function create(Agency $agency, array $data, User $by): Project
    {
        $base = Str::slug((string) $data['name']) ?: 'project';
        $slug = $base;
        for ($i = 2; Project::query()->where('agency_id', $agency->id)->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }
        $project = new Project($data);
        $project->forceFill(['agency_id' => $agency->id, 'slug' => $slug])->save();
        $this->audit->log('project.created', $agency, [], ['project' => $project->id], $by);

        return $project;
    }

    /**
     * Add lots from a CSV price list: lot, stage, bedrooms, bathrooms, car_spaces, internal_m2,
     * external_m2, land_m2, level, aspect, price. Existing lot numbers get their details and price updated
     * while they're still available.
     *
     * @return array{added: int, updated: int, skipped: list<string>}
     */
    public function import(Project $project, string $csv, User $by): array
    {
        $rows = array_map(fn (string $l) => str_getcsv($l), preg_split('/\r\n|\n|\r/', trim($csv)) ?: []);
        if ($rows === [] || $rows[0] === [null]) {
            throw ValidationException::withMessages(['csv' => 'The file is empty.']);
        }
        $header = array_map(fn ($h) => Str::snake(trim((string) $h)), $rows[0]);
        if (! in_array('lot', $header, true) || ! in_array('price', $header, true)) {
            throw ValidationException::withMessages(['csv' => 'The first row needs column names, including lot and price.']);
        }
        $added = $updated = 0;
        $skipped = [];
        foreach (array_slice($rows, 1) as $n => $row) {
            if (array_filter($row, fn ($cell) => trim((string) $cell) !== '') === []) {
                continue; // a blank line
            }
            $v = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));
            $number = trim((string) ($v['lot'] ?? ''));
            $price = (int) round((float) preg_replace('/[^\d.]/', '', (string) ($v['price'] ?? '')) * 100);
            if ($number === '' || $price < 1000000) {
                $skipped[] = 'Row '.($n + 2).': needs a lot number and a price.';

                continue;
            }
            $stage = filled($v['stage'] ?? null) ? Stage::query()->firstOrCreate(['project_id' => $project->id, 'name' => trim((string) $v['stage'])], ['position' => $project->stages()->count()]) : null;
            $int = fn (string $k) => is_numeric($v[$k] ?? null) ? (int) $v[$k] : null;
            $details = ['stage_id' => $stage?->id, 'bedrooms' => $int('bedrooms'), 'bathrooms' => $int('bathrooms'), 'car_spaces' => $int('car_spaces'), 'internal_m2' => $int('internal_m2'),
                'external_m2' => $int('external_m2'), 'land_m2' => $int('land_m2'), 'level' => filled($v['level'] ?? null) ? (string) $v['level'] : null,
                'aspect' => filled($v['aspect'] ?? null) ? (string) $v['aspect'] : null, 'price_cents' => $price];
            $lot = Lot::query()->where('project_id', $project->id)->where('lot_number', $number)->first();
            if ($lot === null) {
                Lot::query()->create([...$details, 'project_id' => $project->id, 'lot_number' => $number, 'status' => 'available']);
                $added++;
            } elseif ($lot->status === 'available') {
                $lot->update($details);
                $updated++;
            } else {
                $skipped[] = "Lot {$number} is ".strtolower(Lot::STATUSES[$lot->status] ?? $lot->status).', so it wasn\'t changed.';
            }
        }
        $this->audit->log('project.lots_imported', $project->agency, [], ['project' => $project->id, 'added' => $added, 'updated' => $updated], $by);

        return ['added' => $added, 'updated' => $updated, 'skipped' => $skipped];
    }

    /** Whether this agent may sell the project's stock. */
    public function canSell(Project $project, User $agent): bool
    {
        if ($project->status !== 'selling') {
            return false;
        }
        $member = $this->members->memberFor($agent, $project->agency_id);
        if ($member === null || ! $member->canPublish()) {
            return false;
        }

        return $project->sell_scope === 'network' || DB::table('project_agents')->where('project_id', $project->id)->where('user_id', $agent->id)->exists();
    }

    /** @return Collection<int, Project> */
    public function sellable(User $agent, int $agencyId): Collection
    {
        return Project::query()->where('agency_id', $agencyId)->where('status', 'selling')->orderBy('name')->get()->filter(fn (Project $p) => $this->canSell($p, $agent))->values();
    }

    /** Hold a lot for a buyer for the project's hold time. Only one agent can hold a lot. */
    public function hold(Lot $lot, User $agent): void
    {
        abort_unless($this->canSell($lot->project, $agent), 403);
        DB::transaction(function () use ($lot, $agent): void {
            $locked = Lot::query()->lockForUpdate()->findOrFail($lot->id);
            if ($locked->status !== 'available') {
                throw ValidationException::withMessages(['lot' => "Lot {$locked->lot_number} isn't available any more."]);
            }
            $holding = Lot::query()->where('project_id', $locked->project_id)->where('status', 'held')->where('held_by', $agent->id)->count();
            if ($holding >= $lot->project->max_holds_per_agent) {
                throw ValidationException::withMessages(['lot' => 'You already hold '.$holding.' lots in this project. Release one or reserve it first.']);
            }
            $locked->forceFill(['status' => 'held', 'held_by' => $agent->id, 'held_until' => now()->addHours($lot->project->hold_hours)])->save();
        });
        $this->audit->log('project.lot_held', $lot->project->agency, [], ['lot' => $lot->id], $agent);
    }

    public function release(Lot $lot, User $by, bool $asNetwork = false): void
    {
        abort_unless($lot->status === 'held' && ($asNetwork || $lot->held_by === $by->id), 403);
        $lot->forceFill(['status' => 'available', 'held_by' => null, 'held_until' => null])->save();
        $this->audit->log('project.lot_released', $lot->project->agency, [], ['lot' => $lot->id], $by);
    }

    /** Every few minutes: holds past their time go back on sale. */
    public function expireHolds(): int
    {
        return Lot::query()->where('status', 'held')->where('held_until', '<', now())->update(['status' => 'available', 'held_by' => null, 'held_until' => null]);
    }

    /**
     * The agent reserves a lot for their buyer. The developer (or the network) accepts or declines.
     *
     * @param  array{buyer_name: string, buyer_email: string, buyer_phone?: string|null, buyer_solicitor?: string|null, foreign_buyer?: bool, notes?: string|null}  $buyer
     */
    public function reserve(Lot $lot, User $agent, array $buyer): Reservation
    {
        abort_unless($this->canSell($lot->project, $agent), 403);
        $reservation = DB::transaction(function () use ($lot, $agent, $buyer): Reservation {
            $locked = Lot::query()->lockForUpdate()->findOrFail($lot->id);
            if (! ($locked->status === 'available' || ($locked->status === 'held' && $locked->held_by === $agent->id))) {
                throw ValidationException::withMessages(['lot' => "Lot {$locked->lot_number} isn't available to reserve."]);
            }
            $locked->forceFill(['status' => 'reserved', 'held_by' => $agent->id, 'held_until' => null])->save();

            return Reservation::query()->create([
                'project_id' => $lot->project_id, 'lot_id' => $lot->id, 'agent_user_id' => $agent->id, 'buyer_name' => trim($buyer['buyer_name']),
                'buyer_email' => Str::lower(trim($buyer['buyer_email'])), 'buyer_phone' => $buyer['buyer_phone'] ?? null, 'buyer_solicitor' => $buyer['buyer_solicitor'] ?? null,
                'foreign_buyer' => (bool) ($buyer['foreign_buyer'] ?? false), 'notes' => $buyer['notes'] ?? null, 'price_cents' => $locked->price_cents,
                'commission_cents' => $lot->project->commissionFor($locked->price_cents), 'status' => 'requested',
            ]);
        });
        $this->audit->log('project.reserved', $lot->project->agency, [], ['reservation' => $reservation->id], $agent);
        $this->tellDeciders($lot->project, new NetworkNotice('reservation', "Reservation request: lot {$lot->lot_number}, {$lot->project->name}", [
            "{$agent->name} has reserved lot {$lot->lot_number} for {$reservation->buyer_name}".($reservation->foreign_buyer ? ' (a foreign buyer: foreign investment approval applies)' : '').'.',
            'Accept or decline it.',
        ]));

        return $reservation;
    }

    public function decide(Reservation $reservation, bool $accept, ?string $reason, User $by): void
    {
        abort_unless($reservation->status === 'requested', 422);
        DB::transaction(function () use ($reservation, $accept, $reason, $by): void {
            $reservation->forceFill(['status' => $accept ? 'accepted' : 'declined', 'decline_reason' => $accept ? null : $reason, 'decided_by' => $by->id, 'decided_at' => now()])->save();
            if (! $accept) {
                $reservation->lot->forceFill(['status' => 'available', 'held_by' => null])->save();
            }
        });
        $this->audit->log('project.reservation_'.($accept ? 'accepted' : 'declined'), $reservation->project->agency, [], ['reservation' => $reservation->id], $by);
        $reservation->agent->notify(new NetworkNotice('reservation_decided', "Lot {$reservation->lot->lot_number}: reservation ".($accept ? 'accepted' : 'declined'), array_values(array_filter([
            $accept ? "{$reservation->project->name} has accepted the reservation for {$reservation->buyer_name}. The contract goes to their solicitor next." : "{$reservation->project->name} declined the reservation for {$reservation->buyer_name}.",
            ! $accept && filled($reason) ? 'Reason: '.$reason : null,
        ])), 'Open the project', url('/agent/projects/'.$reservation->project_id)));
    }

    /** Contracts exchanged: the sale goes into the agent's pipeline, so settlement pays fees and revenue share. */
    public function exchange(Reservation $reservation, User $by): void
    {
        abort_unless($reservation->status === 'accepted', 422);
        DB::transaction(function () use ($reservation): void {
            $lot = $reservation->lot;
            $project = $reservation->project;
            $deal = PipelineDeal::query()->create([
                'agency_id' => $project->agency_id, 'agent_id' => $reservation->agent_user_id, 'name' => $reservation->buyer_name, 'email' => $reservation->buyer_email,
                'phone' => $reservation->buyer_phone, 'address' => "Lot {$lot->lot_number}, {$project->name}, {$project->suburb_name} {$project->state}", 'source' => 'project', 'stage' => 'sold',
                'expected_price' => intdiv($reservation->price_cents, 100), 'commission_percent' => number_format($reservation->commission_cents / max(1, $reservation->price_cents) * 100, 2, '.', ''),
                'message' => 'Project sale through the network.',
            ]);
            $deal->forceFill(['stage_changed_at' => now()])->save();
            $reservation->forceFill(['status' => 'exchanged', 'exchanged_at' => now(), 'deal_id' => $deal->id])->save();
            $lot->forceFill(['status' => 'exchanged'])->save();
        });
        $this->audit->log('project.exchanged', $reservation->project->agency, [], ['reservation' => $reservation->id], $by);
        $reservation->agent->notify(new NetworkNotice('exchanged', "Lot {$reservation->lot->lot_number} has exchanged", [
            "Contracts have exchanged for lot {$reservation->lot->lot_number} at {$reservation->project->name}. Your commission is ".self::money($reservation->commission_cents)
            .', '.$reservation->project->paid_on_exchange_percent.'% paid now and the rest at settlement.',
        ]));
    }

    public function settle(Reservation $reservation, User $by): void
    {
        abort_unless($reservation->status === 'exchanged', 422);
        $reservation->forceFill(['status' => 'settled', 'settled_at' => now()])->save();
        $reservation->lot->forceFill(['status' => 'settled'])->save();
        $deal = $reservation->deal_id !== null ? PipelineDeal::query()->find($reservation->deal_id) : null;
        if ($deal !== null) {
            app(Pipeline::class)->move($deal, 'settled', $by);
        }
        $this->audit->log('project.settled', $reservation->project->agency, [], ['reservation' => $reservation->id], $by);
    }

    public function cancel(Reservation $reservation, User $by): void
    {
        abort_unless(in_array($reservation->status, ['requested', 'accepted'], true), 422);
        $reservation->forceFill(['status' => 'cancelled'])->save();
        $reservation->lot->forceFill(['status' => 'available', 'held_by' => null])->save();
        $this->audit->log('project.reservation_cancelled', $reservation->project->agency, [], ['reservation' => $reservation->id], $by);
    }

    /** @return array{lots: int, by_status: array<string, int>, sold_value_cents: int, available_value_cents: int} */
    public function progress(Project $project): array
    {
        $lots = Lot::query()->where('project_id', $project->id)->get();

        return [
            'lots' => $lots->count(),
            'by_status' => collect(Lot::STATUSES)->map(fn ($label, string $s) => $lots->where('status', $s)->count())->all(),
            'sold_value_cents' => (int) $lots->whereIn('status', ['exchanged', 'settled'])->sum('price_cents'),
            'available_value_cents' => (int) $lots->where('status', 'available')->sum('price_cents'),
        ];
    }

    /** The developer gets their own login to see progress and decide reservations. */
    public function inviteDeveloper(Project $project, string $email, User $by): void
    {
        $email = Str::lower(trim($email));
        $token = Str::random(48);
        DeveloperAccess::query()->updateOrCreate(['project_id' => $project->id, 'email' => $email], ['token_hash' => hash('sha256', $token), 'invited_at' => now(), 'accepted_at' => null, 'user_id' => null]);
        $this->audit->log('project.developer_invited', $project->agency, [], ['project' => $project->id, 'email' => $email], $by);
        Notification::route('mail', $email)->notify(new NetworkNotice('developer_invited', 'Follow sales of '.$project->name.' on Soldly', [
            "{$project->agency->name} is selling {$project->name} through its network of agents on Soldly.",
            'Sign in to see lots, holds and reservations as they happen, accept reservations and record exchanges.',
        ], 'Open your project', url('/project-partner/join/'.$token)));
    }

    public function acceptInvite(string $token, User $user): DeveloperAccess
    {
        $access = DeveloperAccess::query()->where('token_hash', hash('sha256', $token))->first();
        abort_if($access === null || $access->invited_at === null || $access->invited_at->lt(now()->subDays(14)), 404);
        if (Str::lower($user->email) !== $access->email) {
            throw ValidationException::withMessages(['email' => "Sign in as {$access->email} to open this project."]);
        }
        $access->forceFill(['user_id' => $user->id, 'accepted_at' => now(), 'token_hash' => null])->save();

        return $access;
    }

    /** @return Collection<int, Project> */
    public function developerProjects(User $user): Collection
    {
        return Project::query()->whereIn('id', DeveloperAccess::query()->where('user_id', $user->id)->whereNotNull('accepted_at')->select('project_id'))->orderBy('name')->get();
    }

    public function isDeveloper(Project $project, User $user): bool
    {
        return DeveloperAccess::query()->where('project_id', $project->id)->where('user_id', $user->id)->whereNotNull('accepted_at')->exists();
    }

    private function tellDeciders(Project $project, NetworkNotice $notice): void
    {
        $developers = User::query()->whereIn('id', DeveloperAccess::query()->where('project_id', $project->id)->whereNotNull('accepted_at')->select('user_id'))->get();
        Notification::send($developers->isNotEmpty() ? $developers : $project->agency->principals(), $notice);
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 0);
    }
}
