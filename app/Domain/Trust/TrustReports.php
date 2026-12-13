<?php

namespace App\Domain\Trust;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Enums\StorefrontStatus;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Trust\Models\TrustReport;
use App\Domain\Trust\Notifications\TrustWarning;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reports and the trust queue (Sprint 17.6). Anyone can report a listing, a message or an agency
 * or agent profile; possible duplicate listings arrive here too (17.5). SoldSolo's trust team sees
 * the evidence and dismisses, warns, suspends or removes, and every decision is audit-logged.
 */
class TrustReports
{
    public const REASONS = [
        'scam' => 'It looks like a scam',
        'fake' => 'The home or person isn\'t real',
        'wrong' => 'The details are wrong',
        'offensive' => 'Offensive or abusive',
        'harassment' => 'Harassment or unwanted contact',
        'other' => 'Something else',
    ];

    public const ACTIONS = ['dismiss', 'warn', 'suspend', 'remove'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** A report from a person. Limited per reporter per day, so the button can't be used to harass. */
    public function report(string $kind, string $subjectType, int $subjectId, ?int $listingId, string $reason, ?string $details, ?User $reporter, ?string $email, string $ip): TrustReport
    {
        if (! array_key_exists($reason, self::REASONS)) {
            throw ValidationException::withMessages(['reason' => 'Choose what\'s wrong.']);
        }
        $key = 'trust-reports:'.($reporter->id ?? sha1(Str::lower((string) $email).'|'.$ip)).':'.now()->toDateString();
        if ((int) Cache::get($key, 0) >= (int) config('trust.reports_per_day', 10)) {
            throw ValidationException::withMessages(['reason' => 'You\'ve sent a lot of reports today. Please try again tomorrow, or contact us.']);
        }
        Cache::put($key, (int) Cache::get($key, 0) + 1, now()->endOfDay());

        $report = TrustReport::query()->create([
            'kind' => $kind, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'listing_id' => $listingId, 'reporter_user_id' => $reporter?->id,
            'reporter_email' => $reporter->email ?? ($email !== null ? Str::lower(trim($email)) : null), 'reason' => $reason,
            'details' => filled($details) ? Str::limit(trim(strip_tags((string) $details)), 2000, '') : null,
            'evidence' => $this->evidence($subjectType, $subjectId),
        ]);
        $this->audit->log('trust.reported', $listingId !== null ? Listing::acrossAgencies()->find($listingId) : null, [], ['report' => $report->id, 'kind' => $kind, 'reason' => $reason], $reporter);

        return $report;
    }

    /**
     * What the trust team sees about the subject, captured when it's reported (it may change later).
     *
     * @return array<string, mixed>
     */
    public function evidence(string $type, int $id): array
    {
        return match ($type) {
            'listing' => ($l = Listing::acrossAgencies()->find($id)) === null ? [] : [
                'address' => $l->displayAddress(), 'status' => $l->status->value, 'headline' => $l->headline, 'price' => $l->price_display,
                'by' => $l->agency_id !== null ? (Agency::query()->find($l->agency_id)->name ?? 'agency') : 'private seller '.$l->seller?->email,
                'reports' => TrustReport::query()->where('subject_type', 'listing')->where('subject_id', $id)->count() + 1,
            ],
            'message' => ($m = Message::query()->with('conversation.contact')->find($id)) === null ? [] : [
                'body' => Str::limit($m->body, 1500), 'channel' => $m->channel, 'at' => $m->created_at->toIso8601String(),
                'from' => $m->conversation?->contact?->displayName(), 'from_email' => $m->conversation?->contact?->email,
                'risk' => app(TrustSignals::class)->riskFor($m->conversation?->contact),
            ],
            'agent' => ($u = User::query()->find($id)) === null ? [] : [
                'name' => $u->name, 'email' => $u->email,
                'licence' => AgentProfile::query()->withoutGlobalScopes()->where('user_id', $u->id)->value('licence_number'),
                'reports' => TrustReport::query()->where('subject_type', 'agent')->where('subject_id', $id)->count() + 1,
            ],
            'agency' => ($a = Agency::query()->find($id)) === null ? [] : [
                'name' => $a->name, 'licence' => $a->licence_number, 'abn' => $a->abn,
                'reports' => TrustReport::query()->where('subject_type', 'agency')->where('subject_id', $id)->count() + 1,
            ],
            default => [],
        };
    }

    /** The trust team's decision. */
    public function decide(TrustReport $report, string $action, ?string $note, User $by, ?int $targetListingId = null): void
    {
        abort_unless(in_array($action, self::ACTIONS, true) && $report->status === 'open', 422);
        if ($action !== 'dismiss' && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Say what you found, for the record and the warning.']);
        }
        $type = $report->subject_type;
        $id = $report->subject_id;
        if ($report->kind === 'duplicate_listing' && $action !== 'dismiss') {
            $ids = array_map('intval', (array) ($report->evidence['listing_ids'] ?? []));
            abort_unless($targetListingId !== null && in_array($targetListingId, $ids, true), 422, 'Choose which listing to act on.');
            $id = $targetListingId;
        }
        if ($action !== 'dismiss') {
            match ($type) {
                'listing' => $this->onListing($id, $action, (string) $note),
                'message' => $this->onMessage($id, $action, (string) $note),
                'agent' => $this->onAgent($id, $action, (string) $note),
                'agency' => $this->onAgency($id, $action, (string) $note),
                default => null,
            };
        }
        $report->forceFill(['status' => $action === 'dismiss' ? 'dismissed' : 'actioned', 'action' => match ($action) {
            'warn' => 'warned', 'suspend' => 'suspended', 'remove' => 'removed', default => null
        },
            'decision_note' => filled($note) ? Str::limit(trim((string) $note), 2000, '') : null, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        // Other open reports about the same thing are closed with it.
        TrustReport::query()->whereKeyNot($report->id)->where('status', 'open')->where('subject_type', $type)->where('subject_id', $id)
            ->update(['status' => $report->status, 'action' => $report->action, 'decision_note' => 'Decided with report '.$report->id, 'decided_by' => $by->id, 'decided_at' => now()]);
        $this->audit->log('trust.'.$action, $report->listing, [], ['report' => $report->id, 'subject' => "{$type}:{$id}", 'note' => $report->decision_note], $by);
    }

    private function onListing(int $id, string $action, string $note): void
    {
        $listing = Listing::acrossAgencies()->find($id);
        if ($listing === null) {
            return;
        }
        if (in_array($action, ['suspend', 'remove'], true) && $listing->status->canMoveTo(ListingStatus::Withdrawn)) {
            $listing->moveTo(ListingStatus::Withdrawn); // off SoldSolo and the portals
        }
        if ($action === 'remove' && $listing->status->canMoveTo(ListingStatus::Archived)) {
            $listing->moveTo(ListingStatus::Archived);
        }
        $to = app(ListingEnquiries::class)->recipients($listing);
        if ($to->isNotEmpty()) {
            Notification::send($to, new TrustWarning($action, 'your listing at '.$listing->displayAddress(), $note));
        }
    }

    private function onMessage(int $id, string $action, string $note): void
    {
        $message = Message::query()->with('conversation.contact')->find($id);
        if ($message === null) {
            return;
        }
        if (in_array($action, ['suspend', 'remove'], true) && $message->conversation !== null) {
            $message->conversation->forceFill(['status' => 'spam'])->save();
        }
        if ($action === 'remove') {
            $message->forceFill(['meta' => [...($message->meta ?? []), 'hidden' => true]])->save();
        }
        $email = $message->conversation?->contact?->email;
        if ($email !== null) {
            Notification::route('mail', $email)->notify(new TrustWarning($action, 'a message you sent through '.Brand::name(), $note));
        }
    }

    private function onAgent(int $userId, string $action, string $note): void
    {
        if (in_array($action, ['suspend', 'remove'], true)) {
            AgentProfile::query()->withoutGlobalScopes()->where('user_id', $userId)->update(['show_on_storefront' => false]);
        }
        User::query()->find($userId)?->notify(new TrustWarning($action, 'your agent profile', $note));
    }

    private function onAgency(int $agencyId, string $action, string $note): void
    {
        $agency = Agency::query()->find($agencyId);
        if ($agency === null) {
            return;
        }
        if (in_array($action, ['suspend', 'remove'], true)) {
            Storefront::query()->where('agency_id', $agencyId)->update(['status' => StorefrontStatus::Paused->value]);
        }
        Notification::send($agency->principals(), new TrustWarning($action, 'your agency\'s storefront', $note));
    }
}
