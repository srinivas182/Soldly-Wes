<?php

namespace App\Domain\Agency\Onboarding;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Notifications\NewAgencySignedUp;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\PackageTemplates;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Creates an agency from the "Start free trial" form: the agency (pending until its licence is
 * verified), the person signing up as principal, its branded storefront and a card-free trial.
 */
class AgencySignUp
{
    /** Sub-domains that must never be given to an agency storefront. */
    /** Sub-domains an agency can't take: storefronts may sit directly under the platform domain (Sprint 18.8). */
    private const RESERVED = ['www', 'app', 'admin', 'api', 'mail', 'help', 'support', 'stores', 'soldly', 'static', 'cdn', 'status',
        'homes', 'developers', 'edge', 'agents', 'network', 'blog', 'docs', 'demo', 'staging', 'test', 'dev', 'portal', 'login',
        'account', 'billing', 'assets', 'media', 'files', 'images', 'webmail', 'smtp', 'imap', 'ftp', 'ns1', 'ns2', 'mx', 'email'];

    public function __construct(private readonly AgencyBilling $billing, private readonly PackageTemplates $templates, private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, phone?: string|null, abn: string, legal_name?: string|null, gst_registered?: bool, licence_number: string, licence_state: string}  $details
     */
    public function handle(User $user, array $details, AgencyPlan $plan, BillingInterval $interval, ?AbnDetails $abn): Agency
    {
        $agency = DB::transaction(function () use ($user, $details, $plan, $interval, $abn): Agency {
            $digits = (string) AbnLookup::normalise($details['abn']);
            $slug = $this->slug($details['name']);

            $agency = Agency::query()->create([
                'name' => $details['name'],
                'slug' => $slug,
                'legal_name' => $abn !== null && $abn->entityName !== '' ? $abn->entityName : ($details['legal_name'] ?? null),
                'abn' => AbnLookup::format($digits),
                'gst_registered' => $abn !== null ? $abn->gstRegistered : (bool) ($details['gst_registered'] ?? false),
                'abn_verified_at' => $abn?->active === true ? now() : null,
                'licence_number' => strtoupper(trim($details['licence_number'])),
                'licence_state' => $details['licence_state'],
                'email' => $user->email,
                'phone' => $details['phone'] ?? null,
                'status' => AgencyStatus::Pending,
            ]);

            $agency->memberships()->create([
                'user_id' => $user->id,
                'role' => AgencyRole::Principal,
                'status' => MembershipStatus::Active,
                'joined_at' => now(),
            ]);

            $storefront = Storefront::query()->create([
                'agency_id' => $agency->id,
                'name' => $agency->name,
                'slug' => $slug,
            ]);
            $this->templates->copyTo($storefront);

            $this->billing->startTrial($agency, $plan, $interval);
            $this->audit->log('agency.signed_up', $agency, [], ['plan' => $plan->slug, 'interval' => $interval->value], $user);

            return $agency;
        });

        Notification::route('mail', (string) config('soldly.contact.enquiries_email'))->notify(new NewAgencySignedUp($agency));

        return $agency;
    }

    /** A sub-domain-safe slug, unique across agencies and storefronts. */
    private function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 40, '') ?: 'agency';
        if (in_array($base, [...self::RESERVED, ...$this->ownLabels()], true)) {
            $base .= '-agency';
        }

        $slug = $base;
        $n = 2;
        while (Agency::withTrashed()->where('slug', $slug)->exists() || Storefront::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    /**
     * First labels of SoldSolo's own hosts that sit under the storefront base domain, e.g. "homes"
     * when the house storefront is homes.soldsolo.com.au and storefronts are <slug>.soldsolo.com.au.
     *
     * @return list<string>
     */
    private function ownLabels(): array
    {
        $base = Str::lower((string) config('soldly.domains.storefront_base'));
        $labels = [];
        foreach (['house', 'developers', 'edge_host', 'platform'] as $key) {
            $host = Str::lower((string) config('soldly.domains.'.$key));
            if ($base !== '' && Str::endsWith($host, '.'.$base)) {
                $labels[] = Str::before(Str::beforeLast($host, '.'.$base), '.');
            }
        }

        return $labels;
    }
}
