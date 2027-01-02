<?php

use App\Domain\Ads\Ads;
use App\Domain\Agency\Move\AgencyMoves;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\AgentTools\HqControls;
use App\Domain\Billing\Partners\PartnerStatements;
use App\Domain\Booking\Bookings;
use App\Domain\Cells\Cell;
use App\Domain\Leads\AssistedLeadFees;
use App\Domain\Mailbox\Mailboxes;
use App\Domain\Newsletter\Engagement;
use App\Domain\Newsletter\MarketUpdates;
use App\Domain\Newsletter\Newsletters;
use App\Domain\Partners\PartnerCommissions;
use App\Domain\Partners\PartnerPayouts;
use App\Domain\Performance\WeeklyCoaching;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\PropertyCard\AgentCards;
use App\Domain\PropertyCard\CardReminders;
use App\Domain\Seller\Credits\PackageCredits;
use App\Domain\Sre\SreHealth;
use App\Domain\Syndication\Launches\PortalLaunches;
use App\Domain\Syndication\PortalHealth;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Outbox: safety sweep every minute (most events are delivered right after commit),
// and daily clean-up of fully delivered events past the retention window.
// Health (Sprint 22.3): proves the scheduler is running.
Schedule::call(function (): void {
    Cache::forever(HealthController::HEARTBEAT, now()->getTimestamp());
})->everyMinute()->name('health-heartbeat')->onOneServer();
Schedule::command('soldly:outbox:dispatch')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:outbox:prune')->dailyAt('03:15')->onOneServer();

// "Track my property": monthly estimates, sent in the morning Sydney time.
Schedule::command('soldly:tracks:send')->dailyAt('08:15')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();

// Abandoned-start recovery: one reminder a day after sign-up (opted-in sellers only).
Schedule::command('soldly:sellers:remind')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:sellers:buyers-waiting')->hourly()->withoutOverlapping()->onOneServer(); // Sprint 69.7
Schedule::command('soldly:sre:payments')->hourly()->withoutOverlapping()->onOneServer(); // Sprint 48.2
Schedule::command('soldly:leads:score')->dailyAt('04:40')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer(); // Sprint 47.3
Schedule::command('soldly:cells:sync --push')->hourly()->withoutOverlapping()->onOneServer()->when(fn () => Cell::tag() === null && config('cell.shared_key')); // Sprint 49.5: HQ settings to every cell
Schedule::command('soldly:cells:sync --figures')->dailyAt('00:40')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer(); // Sprint 49.5: figures for the platform-wide totals
Schedule::command('soldly:cells:directory-sync')->dailyAt('01:10')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer(); // Sprint 49.3: repair this cell's directory entries
Schedule::command('soldly:metrics:snapshot')->dailyAt('00:20')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer(); // Sprint 15A.1: yesterday's figures for Revenue and growth
Schedule::command('soldly:metrics:monthly-summary')->monthlyOn(1, '07:30')->timezone('Australia/Sydney')->onOneServer(); // Sprint 15A.3
Schedule::command('soldly:portal-prices:remind')->monthlyOn(1, '08:10')->timezone('Australia/Sydney')->onOneServer(); // Sprint 75.3
Schedule::call(function (): void {
    app(SreHealth::class)->alertIfFailing();
})->hourly()->name('sre-health')->onOneServer(); // Sprint 29.8
Schedule::command('soldly:appraisal-matches:tick')->everyFifteenMinutes()->withoutOverlapping()->onOneServer(); // Sprint 29.5
Schedule::call(function (): void {
    app(PackageCredits::class)->tick();
})->everyFifteenMinutes()->name('package-credits')->onOneServer(); // Sprint 30.3
Schedule::call(function (): void {
    app(AgencyBilling::class)->endSreFeeds();
})->dailyAt('02:35')->name('sre-feeds-ending')->onOneServer(); // Sprint 31.4
Schedule::call(function (): void {
    app(PortalLaunches::class)->billDue();
})->dailyAt('03:10')->name('portal-launches')->onOneServer(); // Sprint 31.1
Schedule::call(function (): void {
    app(AssistedLeadFees::class)->billDue();
})->dailyAt('03:20')->name('assisted-lead-fees')->onOneServer(); // Sprint 70.1: fees waiting for a card on file

// Agency subscriptions: trial reminders each morning, and pausing ended trials and overdue accounts.
Schedule::call(function (): void {
    app(Bookings::class)->remind();
})->everyFiveMinutes()->name('booking-reminders')->withoutOverlapping()->onOneServer(); // Sprint 33.3
Schedule::call(function (): void {
    app(FollowUpPlans::class)->run();
})->everyFiveMinutes()->name('follow-up-plans')->withoutOverlapping()->onOneServer(); // Sprint 33.4
Schedule::call(function (): void {
    app(FollowUpPlans::class)->scan();
})->hourly()->name('follow-up-plans-scan')->onOneServer(); // Sprint 33.4
Schedule::call(function (): void {
    app(Newsletters::class)->tick();
})->everyFiveMinutes()->name('newsletters')->withoutOverlapping()->onOneServer(); // Sprint 33.5
Schedule::call(function (): void {
    app(MarketUpdates::class)->monthly();
})->dailyAt('08:12')->timezone('Australia/Sydney')->name('market-updates')->onOneServer(); // Sprint 33.5
Schedule::call(function (): void {
    app(Engagement::class)->decay();
})->dailyAt('02:22')->name('engagement-decay')->onOneServer(); // Sprint 33.5
Schedule::call(function (): void {
    app(Mailboxes::class)->syncAll();
})->everyFiveMinutes()->name('mailbox-sync')->withoutOverlapping()->onOneServer(); // Sprint 33.6
Schedule::call(function (): void {
    app(WeeklyCoaching::class)->send();
})->weeklyOn(1, '07:41')->timezone('Australia/Sydney')->name('weekly-coach')->onOneServer(); // Sprint 33.7
Schedule::call(function (): void {
    app(Ads::class)->sync();
})->hourly()->name('ads-sync')->onOneServer(); // Sprint 33.8
Schedule::call(function (): void {
    app(Ads::class)->bill(now('Australia/Sydney')->subMonthNoOverflow()->format('Y-m'));
})->monthlyOn(1, '04:17')->timezone('Australia/Sydney')->name('ads-bill')->onOneServer(); // Sprint 33.8
Schedule::call(function (): void {
    app(HqControls::class)->enforce();
})->dailyAt('06:23')->timezone('Australia/Sydney')->name('sending-health')->onOneServer(); // Sprint 33.9
Schedule::call(function (): void {
    app(HqControls::class)->billNumbers(now('Australia/Sydney')->subMonthNoOverflow()->format('Y-m'));
})->monthlyOn(1, '04:27')->timezone('Australia/Sydney')->name('numbers-bill')->onOneServer(); // Sprint 33.9
Schedule::call(function (): void {
    app(AgencyMoves::class)->remind();
})->dailyAt('09:05')->timezone('Australia/Sydney')->name('agency-moves-remind')->onOneServer(); // Sprint 34.1
Schedule::command('soldly:trials:remind')->dailyAt('09:10')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:subscriptions:enforce')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:subscriptions:sync-agents')->dailyAt('02:40')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:reviews:remind')->hourly()->withoutOverlapping()->onOneServer();

// Portal processing reports and enquiries (Sprint 5.2).
Schedule::call(function (): void {
    app(PortalHealth::class)->resendStuck();
})->dailyAt('05:10')->name('portals-stuck')->onOneServer(); // Sprint 31.5
Schedule::command('soldly:portals:reports')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:portals:leads')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// Listings API housekeeping (Sprint 5.3).
Schedule::command('soldly:api:prune')->dailyAt('03:40')->onOneServer();
Schedule::command('soldly:webhooks:retry')->everyMinute()->withoutOverlapping()->onOneServer();

// socialrealestate.ai plans (Sprint 5.2b); SRE also tells us at once when a plan changes.
Schedule::command('soldly:sre:check')->dailyAt('04:20')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();

// Inbox: remind people about buyers waiting past the response target (Sprint 6.1).
Schedule::command('soldly:inbox:nudge')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:inbox:retention')->dailyAt('03:50')->onOneServer();

// SMS and WhatsApp beyond each agency's allowance go on the next invoice (Sprint 6.2).
Schedule::command('soldly:messaging:bill')->monthlyOn(1, '02:10')->timezone('Australia/Sydney')->onOneServer();

// Inspection reminders and same-day follow-up (Sprint 6.3).
Schedule::command('soldly:inspections:run')->everyTenMinutes()->withoutOverlapping()->onOneServer();

// Sprint 7: offers expire and best-and-final rounds close.
Schedule::command('soldly:offers:expire')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:esign:remind')->dailyAt('10:05')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:sales:remind')->dailyAt('08:40')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:vault:retention')->weeklyOn(0, '03:40')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();

// Buyer alerts (Sprint 9.2): digests for daily and weekly searches, and the yearly "still looking?".
Schedule::command('soldly:alerts:digest daily')->dailyAt('07:25')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:alerts:digest weekly')->weeklyOn(6, '07:35')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:alerts:hygiene')->dailyAt('11:15')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:briefs:expire')->dailyAt('03:25')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:help:run')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:help:snapshot')->dailyAt('02:20')->timezone('Australia/Sydney')->onOneServer();
Schedule::command('soldly:help:statements')->monthlyOn(1, '06:40')->timezone('Australia/Sydney')->onOneServer();
Schedule::command('soldly:sellers:weekly-report')->weeklyOn(1, '07:40')->timezone('Australia/Sydney')->onOneServer();
Schedule::command('soldly:leads:run')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:appraisals:remind')->hourly()->onOneServer();
Schedule::command('soldly:authorities:run')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:feeds:run')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:feeds:run --rates')->dailyAt('17:10')->timezone('Australia/Sydney')->onOneServer();
// Juwai's US-dollar prices follow the new rate (Sprint 13.5).
Schedule::command('soldly:juwai:refresh')->dailyAt('17:40')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:api:v1-notice')->monthlyOn(1, '09:00')->onOneServer();
Schedule::command('soldly:campaigns:run')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:domains:check')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:vendors:weekly-report')->weeklyOn(1, '07:50')->timezone('Australia/Sydney')->onOneServer();

// Agencies' own CRMs (Sprint 14): changes in, first syncs carried on, failure emails.
Schedule::command('soldly:crm:sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
// Agents' own calendars (Sprint 14.4).
Schedule::command('soldly:calendar:sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
// The copilot (Sprint 14.5): the 7am brief, and old prompts and answers cleared after 30 days.
Schedule::command('soldly:copilot --brief')->dailyAt('07:00')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:copilot')->dailyAt('03:20')->timezone('Australia/Sydney')->onOneServer();
// The demo site (Sprint 14.6): rebuilt every night at 3am so prospects always start fresh.
// It can be paused while the team tests on the demo site (Sprint 27.2).
if (config('soldly.demo.enabled') && config('soldly.demo.nightly_reset') && config('soldly.demo.world')) { // no demo world (52.5): no rebuild
    Schedule::command('soldly:demo:reset --force')->dailyAt('03:00')->timezone('Australia/Sydney')->onOneServer();
}
// The price and speed coach (Sprint 16.1): Monday's check runs before the 7:40 seller report, which includes it.
Schedule::command('soldly:coach')->weeklyOn(1, '07:15')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:coach --alerts')->dailyAt('09:05')->timezone('Australia/Sydney')->onOneServer();
// AI phone lines (Sprint 16.2): closed listings' lines say "sold", and numbers go back after 30 days.
Schedule::command('soldly:phone-lines:tidy')->dailyAt('04:10')->timezone('Australia/Sydney')->onOneServer();

// Listing reels (Sprint 16.4): remade within the hour when photos, price or words change.
Schedule::command('soldly:reels')->hourlyAt(25)->withoutOverlapping()->onOneServer();

// Verified reviews (Sprint 17.2): sellers and buyers are asked the day after settlement.
Schedule::command('soldly:reviews:ask')->dailyAt('10:20')->timezone('Australia/Sydney')->onOneServer();

// Rental applications (Sprint 17.3): documents are deleted 90 days after a decision.
Schedule::command('soldly:rentals:purge')->dailyAt('03:40')->timezone('Australia/Sydney')->onOneServer();

// Scam protection (Sprint 17.5): the same home listed by different sellers or agencies goes to the trust team.
Schedule::command('soldly:trust:duplicates')->hourlyAt(40)->withoutOverlapping()->onOneServer();

// Agent networks (Sprint 18.1): licence reminders at 60, 30 and 7 days, and pausing expired licences.
Schedule::command('soldly:network:licences')->dailyAt('07:15')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:agent-sites:domains')->everyTenMinutes()->withoutOverlapping()->onOneServer(); // Sprint 18.2
// Agent networks (Sprint 18.3): referrals not answered in 48 hours go back to the network; payout runs daily at 06:10 when due.
Schedule::command('soldly:network:referrals')->hourlyAt(35)->withoutOverlapping()->onOneServer();
Schedule::command('soldly:network:referrals --payouts')->dailyAt('06:10')->withoutOverlapping()->onOneServer();
Schedule::command('soldly:projects:holds')->everyFiveMinutes()->withoutOverlapping()->onOneServer(); // Sprint 18.4

// Assisted moves (Sprint 34.5): access ends when its time is up.
Schedule::command('soldly:support:expire')->hourly()->onOneServer();

// AI credits (Sprint 35.2): credits past their 12 months expire.
Schedule::command('soldly:credits:expire')->dailyAt('02:10')->onOneServer();

// Tailored MCS cards (Sprint 35.4): monthly research, weekly milestones.
Schedule::command('soldly:mcs:research')->monthlyOn(1, '03:20')->onOneServer();
Schedule::command('soldly:mcs:research --milestones')->weeklyOn(1, '03:40')->onOneServer();

// MCS results (Sprint 35.5): A/B decisions daily, HQ summary on Monday mornings.
Schedule::command('soldly:mcs:results')->dailyAt('05:13')->timezone('Australia/Sydney')->onOneServer();
Schedule::command('soldly:mcs:results --email')->weeklyOn(1, '07:52')->timezone('Australia/Sydney')->onOneServer();

// Partner revenue statement (Sprint 35.8): last month's, worked out and emailed on the 2nd.
Schedule::call(function (): void {
    app(PartnerStatements::class)->monthly();
})->monthlyOn(2, '06:37')->timezone('Australia/Sydney')->name('partner-statement')->onOneServer();

// Website bot chats without consent go after 90 days (Sprint 39.2).
Schedule::command('soldly:bots:prune')->dailyAt('03:40')->timezone('Australia/Sydney')->onOneServer();

// Referral commission past its holding period joins partners' wallets (Sprint 40.2).
Schedule::call(function (): void {
    app(PartnerCommissions::class)->release();
})->name('partners-release')->dailyAt('02:10')->timezone('Australia/Sydney')->onOneServer();

// Referral payouts on HQ's payout day (Sprint 40.3).
Schedule::call(function (): void {
    app(PartnerPayouts::class)->due();
})->name('partners-payouts')->dailyAt('06:20')->timezone('Australia/Sydney')->onOneServer();
Schedule::command('soldly:academy:videos')->everyTwoMinutes()->withoutOverlapping()->onOneServer(); // Academy presenter videos (Sprint 42.4)
Schedule::command('soldly:coach:send')->everyFifteenMinutes()->withoutOverlapping()->onOneServer(); // daily coach (Sprint 42.6)
Schedule::call(function (): void {
    app(CardReminders::class)->send();
    app(AgentCards::class)->prune(); // Sprint 72.8: no answer in 60 days
})->name('property-card-reminders')->dailyAt('09:12')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer(); // Property Card: yearly check and warranties (Sprint 72.7)
Schedule::command('soldly:recognition:prepare')->dailyAt('06:10')->timezone('Australia/Sydney')->withoutOverlapping()->onOneServer(); // 15-day recognition (Sprint 42.7)
