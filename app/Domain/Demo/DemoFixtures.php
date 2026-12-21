<?php

namespace App\Domain\Demo;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Leads\Models\PipelineView;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Network\AgentSites;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\Templates\AgentTemplates;
use App\Domain\Site\Templates\WebsiteStarter;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Models\StorefrontPaymentAccount;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * What the shared demo agency needs for every test in the end-to-end guide to be runnable (Sprint 48.28,
 * Parul's round 3). Testers change the shared demo while testing (switching private selling off, say), and
 * the nightly reset can be paused, so this puts the essentials back on each deploy. It only adds or
 * switches on; it never deletes what testers made. Demo mode only (called from soldly:demo:accounts).
 */
final class DemoFixtures
{
    /** Full service for private sellers anywhere in Australia, so "Give it to an agent" always has an agency. */
    public const RADIUS_KM = 5000;

    public const TERMS = '1.8% + GST of the sale price, paid at settlement. No sale, no fee.';

    /**
     * @return list<string> what was put back, in plain words
     */
    public function ensure(Agency $agency): array
    {
        $done = [];
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();

        if (! $agency->private_selling_enabled) {
            $agency->forceFill(['private_selling_enabled' => true])->save();
            $done[] = 'private selling switched back on';
        }

        if ($storefront !== null) {
            $added = $this->packages($storefront);
            if ($added > 0) {
                $done[] = "{$added} private-selling packages put back";
            }
            $account = StorefrontPaymentAccount::query()->where('storefront_id', $storefront->id)->first();
            if ($account === null || ! $account->charges_enabled) {
                StorefrontPaymentAccount::query()->updateOrCreate(['storefront_id' => $storefront->id], [
                    'stripe_account_id' => $account !== null ? $account->stripe_account_id : 'acct_demo_northbank', 'status' => 'active', 'charges_enabled' => true,
                    'payouts_enabled' => true, 'details_submitted' => true, 'connected_at' => now(),
                ]);
                $done[] = 'demo payments account connected';
            }
            if ($storefront->team_saved_at === null) {
                $shown = $this->team($agency);
                if ($shown > 0) {
                    $done[] = "{$shown} agents shown under Our team";
                }
            }
        }

        // "live" was never a CRM status: the sync only runs for active, syncing or failing connections.
        $fixed = CrmConnection::query()->where('agency_id', $agency->id)->where('status', 'live')->update(['status' => 'active']);
        if ($fixed > 0) {
            $done[] = 'CRM connection set to active';
        }

        // The CRM's Undo is offered for 7 days after the first sync; the demo's sync is older (QA round 4, X-13).
        $undo = CrmConnection::query()->where('agency_id', $agency->id)->whereNotNull('first_sync_at')
            ->where(fn ($q) => $q->whereNull('undo_until')->orWhere('undo_until', '<', now()->addDay()))
            ->update(['undo_until' => now()->addDays(7)]);
        if ($undo > 0) {
            $done[] = 'CRM undo window opened for 7 days';
        }

        if ($this->marketplace($agency)) {
            $done[] = 'full service offered to private sellers';
        }

        // Sprint 50.11: a view the whole team shares, so saved views show on the board.
        if (PipelineView::query()->firstOrCreate(['agency_id' => $agency->id, 'user_id' => null, 'name' => 'Team overdue'], ['filters' => ['preset' => 'overdue']])->wasRecentlyCreated) {
            $done[] = 'a shared pipeline view added';
        }

        // Sprint 51.9: the demo agency's website uses a template, so its listing pages show the matched design.
        if ($storefront !== null && ! SitePage::query()->where('site', SiteBuilder::forStorefront($storefront))->where('slug', '')->whereNotNull('published')->exists()) {
            $principal = AgencyMembership::query()->where('agency_id', $agency->id)->where('role', AgencyRole::Principal->value)->with('user')->first()?->user;
            $template = str_contains(strtolower($agency->name), 'geelong') ? 'coastal' : 'classic';
            if ($principal !== null && app(WebsiteStarter::class)->start($storefront, $template, $principal) > 0) {
                $done[] = "website set up with the {$template} template";
            }
        }

        // Sprint 51.8: every agent has a real photo and their own website, each in a different agent template.
        $sites = $this->agentSites($agency);
        if ($sites > 0) {
            $done[] = "{$sites} agent websites set up with photos and templates";
        }

        return $done;
    }

    /** Demo headshots (free Unsplash photos kept with the app, public/images/agents), by first name. */
    private const HEADSHOTS = [
        'jess' => 'woman-blazer', 'sam' => 'man-blazer', 'olivia' => 'woman-smile', 'tom' => 'man-sweater',
        'ben' => 'man-suit-glasses', 'aisha' => 'woman-shirt', 'ryan' => 'man-glasses', 'emma' => 'woman-red',
    ];

    private const AREAS = ['Northbank', 'Seaview', 'Bayview', 'Hillcrest', 'Parkside'];

    /**
     * Gives each agent without a photo a demo headshot, and each agent without a published website one, in the
     * agent templates in turn (Curve, Split, Editorial, Dark, Minimal, Profile card). Leaves anything set by hand.
     */
    private function agentSites(Agency $agency): int
    {
        $members = $agency->members()->wherePivotIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])->orderBy('users.id')->get();
        $templates = array_column(AgentTemplates::rows(), 'key');
        $done = 0;
        foreach ($members as $i => $user) {
            $first = strtolower((string) strtok((string) $user->name, ' '));
            $profile = AgentProfile::query()->withoutGlobalScopes()->firstOrNew(['agency_id' => $agency->id, 'user_id' => $user->id]);
            if (! $profile->exists) {
                $profile->slug = Str::slug((string) $user->name).'-'.$user->id;
            }
            $file = public_path('images/agents/'.(self::HEADSHOTS[$first] ?? array_values(self::HEADSHOTS)[$i % count(self::HEADSHOTS)]).'.jpg');
            if ($profile->photo_path === null && is_file($file)) {
                $path = "agents/{$agency->id}/{$user->id}-demo.jpg";
                Storage::disk('public')->put($path, (string) file_get_contents($file));
                $profile->photo_path = $path;
            }
            $profile->title ??= $i === 0 ? 'Principal and licensed agent' : 'Sales agent';
            $profile->phone ??= sprintf('0412 %03d %03d', 300 + $user->id % 700, 100 + ($user->id * 37) % 900);
            $profile->save();

            $site = app(AgentSites::class)->ensure($agency->id, $user);
            $siteKey = SiteBuilder::forAgent($site);
            if (SitePage::query()->where('site', $siteKey)->where('slug', '')->whereNotNull('published')->exists()) {
                continue;
            }
            $site->forceFill([
                'areas' => $site->areas ?: array_slice(self::AREAS, $i % 3, 3),
                'bio' => $site->bio ?: "I have sold homes around {$agency->name} for years. I give honest advice, a clear plan and an update every week.",
                'published' => true,
            ])->save();
            app(AgentTemplates::class)->apply($site->fresh() ?? $site, $templates[$i % count($templates)], $user);
            $page = SitePage::query()->where('site', $siteKey)->where('slug', '')->firstOrFail();
            app(SiteBuilder::class)->publishAs($page, $user);
            $done++;
        }

        return $done;
    }

    /** Copies Soldly's own packages the storefront lacks, and switches its sale packages back on. */
    private function packages(Storefront $storefront): int
    {
        $have = SellerPackage::query()->where('storefront_id', $storefront->id)->pluck('slug')->all();
        $added = 0;
        foreach (SellerPackage::query()->whereNull('storefront_id')->orderBy('sort_order')->get() as $package) {
            if (in_array($package->slug, $have, true)) {
                continue;
            }
            $copy = $package->replicate();
            $copy->storefront_id = $storefront->id;
            $copy->save();
            $added++;
        }
        $active = SellerPackage::query()->where('storefront_id', $storefront->id)->where('is_addon', false)->where('audience', 'sale')->where('active', true)->exists();
        if (! $active) {
            $added += SellerPackage::query()->where('storefront_id', $storefront->id)->where('is_addon', false)->where('audience', 'sale')->update(['active' => true]);
        }

        return $added;
    }

    /** The principal and agents appear on the storefront's Our team page until the agency picks its own team. */
    private function team(Agency $agency): int
    {
        $ids = $agency->members()->wherePivotIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])->pluck('users.id')->all();

        return AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->whereIn('user_id', $ids)
            ->where('show_on_storefront', false)->update(['show_on_storefront' => true]);
    }

    private function marketplace(Agency $agency): bool
    {
        $changed = false;
        $base = $agency->offices()->orderByDesc('is_head_office')->value('suburb_id');
        $market = AgencyMarketplace::query()->where('agency_id', $agency->id)->first();
        if ($market === null) {
            AgencyMarketplace::query()->create(['agency_id' => $agency->id, 'base_suburb_id' => $base, 'radius_km' => self::RADIUS_KM, 'active' => true,
                'terms_accepted_at' => now(), 'full_service_terms' => self::TERMS]);
            $changed = true;
        } elseif (! $market->active || $market->terms_accepted_at === null || $market->full_service_terms === null
            || (int) $market->radius_km < self::RADIUS_KM || ($market->base_suburb_id === null && $base !== null)) {
            // A tester saving the marketplace settings can shrink the radius to a few km (QA round 4, X-05).
            $market->fill(['active' => true, 'radius_km' => self::RADIUS_KM])->forceFill([
                'terms_accepted_at' => $market->terms_accepted_at ?? now(), 'full_service_terms' => $market->full_service_terms ?? self::TERMS,
                'base_suburb_id' => $market->base_suburb_id ?? $base,
            ])->save();
            $changed = true;
        }
        // Only licence-checked agencies on a live plan are offered to sellers.
        if ($agency->licence_verified_at === null) {
            $agency->forceFill(['licence_verified_at' => now()])->save();
            $changed = true;
        }
        $subscription = AgencySubscription::query()->where('agency_id', $agency->id)->first();
        if ($subscription !== null && ! in_array($subscription->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
            $subscription->forceFill(['status' => SubscriptionStatus::Active])->save();
            $changed = true;
        }
        $service = AgencyService::query()->where('agency_id', $agency->id)->where('task_type', 'negotiate')->first();
        if ($service === null) {
            AgencyService::query()->create(['agency_id' => $agency->id, 'task_type' => 'negotiate', 'price_cents' => 49500, 'minutes' => 120, 'active' => true,
                'includes' => 'Reading the offers, talking to buyers and getting the contract signed.']);
            $changed = true;
        } elseif (! $service->active) {
            $service->forceFill(['active' => true])->save();
            $changed = true;
        }
        $agent = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('marketplace', true)->whereNotNull('licence_number')->exists();
        if (! $agent) {
            $profile = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->orderBy('id')->first();
            if ($profile !== null) {
                $profile->forceFill(['marketplace' => true, 'licence_number' => $profile->licence_number ?? 'DEMO-'.$profile->user_id])->save();
                $changed = true;
            }
        }

        return $changed;
    }
}
