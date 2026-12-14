<?php

namespace App\Domain\Agency\Move\Assist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Assisted moves (Sprint 34.5). The principal asks Soldly to do it and gives the team access for 7
 * days (renewable, ended with one button). A Soldly staff member then works in the agency's back
 * office as themselves, named "Soldly support", with a banner on every page, and can only do the
 * move steps: imports, team invites, matching agents and the checks. Going live, billing, ads,
 * newsletters, texts and exporting contacts stay with the principal. Everything they do is in the
 * audit log, shown on the move page, and emailed to the principal when access ends.
 */
class SupportAccess
{
    public const DAYS = 7;

    public const SESSION_KEY = 'support_grant_id';

    public const SCOPE = [
        'contacts' => 'Bring in our contacts and notes',
        'listings' => 'Bring in our listings and sold history',
        'team' => 'Invite our team',
        'agents' => 'Match our agents to their listings and contacts',
        'checks' => 'Check everything before we go live',
    ];

    /**
     * The only pages and actions a support session can use. Everything else answers "Only the
     * principal can do that".
     */
    public const ALLOWED_ROUTES = [
        'agency.home', 'agency.setup', 'agency.team', 'agency.team.invite', 'agency.team.revoke', 'agency.contacts.index',
        'agency.move', 'agency.move.save', 'agency.move.checklist',
        'agency.move.import', 'agency.move.import.upload', 'agency.move.import.columns', 'agency.move.import.confirm', 'agency.move.import.kind',
        'agency.move.import.dates', 'agency.move.import.agent', 'agency.move.import.start', 'agency.move.import.undo', 'agency.move.import.discard', 'agency.move.import.left-out',
        'agency.contact-imports.store', 'agency.contact-imports.columns', 'agency.contact-imports.run', 'agency.contact-imports.undo', 'agency.contact-imports.cancel',
        'agency.import.index', 'agency.import.store', 'agency.import.run', 'agency.import.undo', 'agency.import.cancel',
        'support.leave', 'logout',
    ];

    /** What the agency sees for each kind of action, e.g. "Soldly support (Jade) imported your files". */
    private const DONE = [
        'move_import.previewed' => 'read your files', 'move_import.started' => 'started bringing your data in', 'move_import.done' => 'brought your data in',
        'move_import.undone' => 'undid an import', 'contact_import.previewed' => 'checked a contacts file', 'contact_import.done' => 'imported contacts',
        'contact_import.undone' => 'undid a contacts import', 'listing_import.previewed' => 'checked a listings file', 'listing_import.started' => 'imported listings',
        'listing_import.undone' => 'undid a listings import', 'team.invited' => 'invited a team member', 'team.invitation_revoked' => 'cancelled a team invitation', 'move.started' => 'started the move', 'move.updated' => 'updated the move details', 'move.checklist' => 'ticked a switch-over step',
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly Settings $settings) {}

    /** @param  list<string>  $scope */
    public function request(Agency $agency, User $principal, string $notes, array $scope): SupportGrant
    {
        if ($this->open($agency) !== null) {
            throw ValidationException::withMessages(['notes' => (Brand::name().' already has access. You can end it or give more time below.')]);
        }
        $scope = array_values(array_intersect(array_keys(self::SCOPE), $scope));
        if ($scope === []) {
            throw ValidationException::withMessages(['scope' => 'Choose what you would like us to do.']);
        }
        $grant = SupportGrant::query()->create([
            'agency_id' => $agency->id, 'requested_by' => $principal->id, 'notes' => mb_substr(trim($notes), 0, 2000), 'scope' => $scope, 'status' => 'active',
            'access_until' => now()->addDays(self::DAYS), 'price_cents' => max(0, (int) $this->settings->get('moves.assisted_price_cents', 0)),
        ]);
        $this->audit->log('support.access_granted', $grant, [], ['until' => $grant->access_until->toIso8601String(), 'scope' => $scope], $principal);

        return $grant;
    }

    public function open(Agency $agency): ?SupportGrant
    {
        return SupportGrant::query()->where('agency_id', $agency->id)->where('status', 'active')->where('access_until', '>', now())->latest('id')->first();
    }

    public function renew(SupportGrant $grant, User $principal): void
    {
        if ($grant->status !== 'active') {
            throw ValidationException::withMessages(['grant' => 'This access has ended. Ask again to give new access.']);
        }
        $grant->forceFill(['access_until' => $grant->access_until->copy()->max(now())->addDays(self::DAYS), 'renewals' => $grant->renewals + 1, 'more_time_requested_at' => null])->save();
        $this->audit->log('support.access_renewed', $grant, [], ['until' => $grant->access_until->toIso8601String()], $principal);
    }

    /** Ended by the principal, or by the clock. The summary goes to the principals either way. */
    public function end(SupportGrant $grant, ?User $by, string $status = 'ended'): void
    {
        if ($grant->status !== 'active') {
            return;
        }
        $grant->forceFill(['status' => $status, 'ended_at' => now(), 'ended_by' => $by?->id])->save();
        $this->audit->log($status === 'expired' ? 'support.access_expired' : 'support.access_ended', $grant, [], [], $by);
        $agency = $grant->agency;
        if ($agency !== null && $grant->summary_sent_at === null) {
            Notification::send($agency->principals(), new SupportAccessEnded($grant, $this->activity($grant)));
            $grant->forceFill(['summary_sent_at' => now()])->save();
        }
    }

    /** Hourly: access past its end date ends. */
    public function expire(): int
    {
        $n = 0;
        foreach (SupportGrant::query()->where('status', 'active')->where('access_until', '<=', now())->get() as $grant) {
            $this->end($grant, null, 'expired');
            $n++;
        }

        return $n;
    }

    public function assign(SupportGrant $grant, User $staff): void
    {
        $grant->forceFill(['assigned_to' => $staff->id])->save();
    }

    /** "Request more time": the principal is asked, and decides. */
    public function askForMoreTime(SupportGrant $grant, User $staff): void
    {
        if (! $grant->isOpen()) {
            throw ValidationException::withMessages(['grant' => 'This access has ended.']);
        }
        $grant->forceFill(['more_time_requested_at' => now()])->save();
        $agency = $grant->agency;
        if ($agency !== null) {
            Notification::send($agency->principals(), new SupportMoreTimeRequested($grant, $staff->name));
        }
        $this->audit->log('support.more_time_requested', $grant, [], [], $staff);
    }

    /** A staff member starts working in the agency's back office. */
    public function enter(SupportGrant $grant, User $staff, Session $session): void
    {
        if (! $staff->isPlatformStaff() || ! $grant->isOpen()) {
            throw ValidationException::withMessages(['grant' => 'This agency\'s access has ended.']);
        }
        if ($grant->assigned_to === null) {
            $this->assign($grant, $staff);
        }
        $session->put(self::SESSION_KEY, $grant->id);
        $this->audit->log('support.session_started', $grant, [], [], $staff);
    }

    public function leave(Session $session, User $staff): void
    {
        $id = $session->pull(self::SESSION_KEY);
        if (is_numeric($id) && ($grant = SupportGrant::query()->find((int) $id)) !== null) {
            $this->audit->log('support.session_ended', $grant, [], [], $staff);
        }
    }

    /** The grant a staff member is working under right now, if it is still open. */
    public function current(User $user, Session $session): ?SupportGrant
    {
        $id = $session->get(self::SESSION_KEY);
        if (! is_numeric($id) || ! $user->isPlatformStaff()) {
            return null;
        }
        $grant = SupportGrant::query()->with('agency')->find((int) $id);
        if ($grant === null || ! $grant->isOpen()) {
            $session->forget(self::SESSION_KEY);

            return null;
        }

        return $grant;
    }

    /**
     * What Soldly's team did under this access, in plain words, newest first.
     *
     * @return list<array{at: string, who: string, did: string}>
     */
    public function activity(SupportGrant $grant): array
    {
        $staff = AuditLog::query()->with('user:id,name,platform_role')->where('agency_id', $grant->agency_id)
            ->where('created_at', '>=', $grant->created_at)->when($grant->ended_at !== null, fn ($q) => $q->where('created_at', '<=', $grant->ended_at))
            ->whereHas('user', fn ($q) => $q->whereNotNull('platform_role'))->whereNotIn('event', ['support.session_started', 'support.session_ended', 'support.more_time_requested'])
            ->latest('id')->limit(200)->get();

        return array_values($staff->map(fn (AuditLog $log): array => [
            'at' => $log->created_at->toIso8601String(),
            'who' => (Brand::name().' support (').strtok((string) $log->user?->name, ' ').')',
            'did' => self::DONE[$log->event] ?? str_replace(['.', '_'], ' ', $log->event),
        ])->all());
    }
}
