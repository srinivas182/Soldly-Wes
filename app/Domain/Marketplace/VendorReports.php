<?php

namespace App\Domain\Marketplace;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Authorities\Models\ListingAuthority;
use App\Domain\Brand\BrandKits;
use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\SoloPlans;
use App\Domain\Marketplace\Models\SellerReport;
use App\Domain\Marketplace\Models\VendorReportSetting;
use App\Domain\Marketplace\Notifications\VendorWeeklyReport;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Automatic vendor reports for agency listings (Sprint 11.5): the weekly seller report's figures,
 * in the agency's name, with the agent's own note, sent every Monday (or fortnightly) unless the
 * agent holds it; and the vendor's live page. Pro and Network plans (decision 5).
 */
class VendorReports
{
    public const PLANS = ['pro', 'network', ...SoloPlans::WITH_VENDOR_REPORTS];

    public function __construct(private readonly SellerReports $reports, private readonly AuditLogger $audit, private readonly Outbox $outbox) {}

    public function included(Agency $agency): bool
    {
        $sub = $agency->subscription()->with('plan')->first();

        return $sub !== null && in_array($sub->plan->slug ?? '', self::PLANS, true)
            && in_array($sub->status, [SubscriptionStatus::Active, SubscriptionStatus::Trialing, SubscriptionStatus::PastDue], true);
    }

    public function settings(Listing $listing): VendorReportSetting
    {
        $s = VendorReportSetting::query()->firstOrCreate(['listing_id' => $listing->id], ['frequency' => 'weekly']);
        if ($s->recipients === null) {
            $s->forceFill(['recipients' => $this->defaultRecipients($listing)])->save();
        }

        return $s;
    }

    /**
     * The vendors: every owner on the signed authority, or the listing's vendor contact.
     *
     * @return list<array{name: string, email: string}>
     */
    public function defaultRecipients(Listing $listing): array
    {
        $authority = ListingAuthority::query()->where('listing_id', $listing->id)->where('status', 'signed')->latest('id')->first();
        if ($authority !== null) {
            return array_values(array_map(fn (array $o) => ['name' => $o['name'], 'email' => $o['email']], array_filter($authority->owners, fn (array $o) => $o['email'] !== '')));
        }
        $contactId = ListingOfferSettings::query()->where('listing_id', $listing->id)->value('vendor_contact_id');
        $contact = $contactId !== null ? Contact::query()->withoutGlobalScopes()->whereKey((int) $contactId)->first() : null;

        return $contact !== null && $contact->email !== null ? [['name' => $contact->displayName(), 'email' => $contact->email]] : [];
    }

    /** The vendor's private page link (shared with the offers link from Sprint 7). */
    public function vendorToken(Listing $listing): string
    {
        $settings = ListingOfferSettings::query()->firstOrCreate(['listing_id' => $listing->id]);
        if ($settings->vendor_token === null) {
            $settings->forceFill(['vendor_token' => Str::random(40)])->save();
        }

        return (string) $settings->vendor_token;
    }

    /** Every Monday: last week's report to the vendors of each live agency listing whose plan includes it. */
    public function sendWeekly(?Carbon $now = null): int
    {
        $now ??= now('Australia/Sydney');
        $week = $now->copy()->startOfWeek()->subWeek();
        $sent = 0;
        Listing::acrossAgencies()->whereNotNull('agency_id')->whereNull('seller_id')->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])
            ->with(['agency', 'leadAgent'])->each(function (Listing $listing) use ($week, &$sent): void {
                if ($listing->agency === null || ! $this->included($listing->agency)) {
                    return;
                }
                $s = $this->settings($listing);
                if ($s->frequency === 'off' || ($s->held_until !== null && $s->held_until->gte($week->copy()->addDays(7)->startOfDay()))
                    || ($s->frequency === 'fortnightly' && $s->last_sent_at !== null && $s->last_sent_at->isAfter(now()->subDays(13)))) {
                    return;
                }
                if (SellerReport::query()->where('listing_id', $listing->id)->whereDate('week_starting', $week->toDateString())->whereNotNull('sent_at')->exists()) {
                    return;
                }
                if ($this->send($listing, $week, null) !== null) {
                    $sent++;
                }
            });

        return $sent;
    }

    /** Builds and sends one report (the weekly run, or "send now"). Returns null when there is nobody to send to. */
    public function send(Listing $listing, Carbon $weekStarting, ?User $by): ?SellerReport
    {
        $s = $this->settings($listing);
        $to = array_values(array_filter($s->recipients ?? [], fn (array $r) => filter_var($r['email'], FILTER_VALIDATE_EMAIL) !== false));
        if ($to === []) {
            if ($by !== null) {
                throw ValidationException::withMessages(['recipients' => 'Add the vendors\' email addresses first.']);
            }

            return null;
        }
        $report = $this->reports->build($listing, $weekStarting);
        $report->forceFill(['agent_note' => $s->note, 'sent_at' => now(), 'sent_to' => array_column($to, 'email')])->save();
        $url = url('/vendor/'.$this->vendorToken($listing));
        foreach ($to as $r) {
            Notification::route('mail', $r['email'])->notify(new VendorWeeklyReport($listing, $report, $r['name'], $url));
        }
        $s->forceFill(['last_sent_at' => now(), 'note' => null, 'note_written_at' => null, 'held_until' => null])->save();
        $this->audit->log('vendor_report.sent', $listing, [], ['to' => count($to), 'week' => $weekStarting->toDateString()], $by);
        $this->outbox->record('vendor_report', $report->id, 'vendor_report.sent', ['listing_id' => $listing->id], $listing->agency_id);

        return $report;
    }

    /** An AI draft of the agent's note, from the figures only. Never sent unless the agent saves it. */
    public function draftNote(Listing $listing): string
    {
        $report = $this->reports->build($listing, SellerReports::lastSevenDays(), keep: false);
        $f = $report->figures;
        $facts = "Property: {$listing->displayAddress()}. Days on market: ".($listing->listed_at !== null ? (int) $listing->listed_at->diffInDays(now()) : 0).
            '. Views on '.Brand::name().": {$f['soldly_views']}. Portal views: ".(collect($f['portals'])->map(fn ($p) => "{$p['portal']} {$p['views']}")->implode(', ') ?: 'not available').
            '. Enquiries: '.($f['soldly_enquiries'] + $f['portal_enquiries']).". Inspections: {$f['inspections']} with {$f['attendees']} people. New offers: {$f['offers']}. Matched buyers: {$f['buyers']}.";
        try {
            $text = app(AiClient::class)->complete((string) config('ai.models.writer'),
                trim('You draft a short weekly note from an Australian real estate agent to the owners of a property for sale. Plain, warm, factual Australian English, 3 to 5 sentences. Use only the facts given. No promises about price or timing, no exclamation marks, no sign-off. '.app(BrandKits::class)->forListing($listing)->voice()),
                [['type' => 'text', 'text' => $facts]], 300)->text;
        } catch (Throwable) {
            throw ValidationException::withMessages(['note' => 'The draft isn\'t available right now. Write your note yourself.']);
        }

        return trim($text);
    }
}
