<?php

namespace App\Domain\Storefront\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Ai\Bot\TenantBot;
use App\Domain\Brand\BrandKits;
use App\Domain\Brand\Fonts;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Network\Models\Network;
use App\Domain\Sale\Results\SaleResults;
use App\Domain\Shared\Audit\Auditable;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\SiteLooks;
use App\Domain\Storefront\Branding\Colours;
use App\Domain\Storefront\Enums\StorefrontStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A public private-sale site: SoldSolo's own (the house storefront) or an agency's.
 *
 * @property Carbon|null $team_saved_at when the agency last chose its own Our team (Sprint 48.28)
 * @property int $id
 * @property int|null $agency_id
 * @property bool $is_house
 * @property bool $show_on_main_site
 * @property string $brochure_layout
 * @property string|null $hero_path
 * @property string|null $about
 * @property array{address?: string|null, phone?: string|null, email?: string|null, hours?: string|null}|null $contact
 * @property array<string, string>|null $social_links
 * @property string $name
 * @property string $slug
 * @property string|null $domain
 * @property string|null $tagline
 * @property string|null $logo_path
 * @property string $primary_color
 * @property StorefrontStatus $status
 * @property string $refund_policy until_approved | none | any_time
 * @property string $main_site storefront or website: each listing's main address (Sprint 13.4)
 * @property string|null $website_listing_url the agency's own listing address, with {id}
 * @property-read Agency|null $agency
 * @property-read StorefrontPaymentAccount|null $paymentAccount
 */
class Storefront extends Model
{
    use Auditable;

    protected $fillable = ['agency_id', 'is_house', 'name', 'slug', 'domain', 'tagline', 'logo_path', 'primary_color', 'status', 'show_on_main_site', 'refund_policy', 'brochure_layout', 'hero_path', 'about', 'contact', 'social_links', 'team_saved_at'];

    protected $attributes = [
        'is_house' => false,
        'brochure_layout' => 'classic',
        'primary_color' => '#1F5C4A',
        'status' => 'active',
        'show_on_main_site' => true,
        'refund_policy' => 'until_approved',
    ];

    protected function casts(): array
    {
        return ['team_saved_at' => 'datetime',
            'is_house' => 'boolean',
            'show_on_main_site' => 'boolean',
            'contact' => 'array',
            'social_links' => 'array',
            'status' => StorefrontStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * Seller packages sold on this storefront. The house storefront sells SoldSolo's packages
     * (stored without a storefront); agencies' own packages arrive in Sprint 2.
     *
     * @return Builder<SellerPackage>
     */
    public function sellerPackages(): Builder
    {
        return SellerPackage::query()->when(
            $this->is_house,
            fn (Builder $q) => $q->whereNull('storefront_id'),
            fn (Builder $q) => $q->where('storefront_id', $this->id),
        );
    }

    /**
     * Whether sellers can buy private-selling packages here: only on Soldly's own storefront. Since Sprint 69.4
     * (owner, 29 Dec 2026) private selling is run by Soldly alone, so agencies and solo agents never compete with it.
     */
    public function offersPrivateSelling(): bool
    {
        return $this->is_house;
    }

    /**
     * @return HasOne<StorefrontPaymentAccount, $this>
     */
    public function paymentAccount(): HasOne
    {
        return $this->hasOne(StorefrontPaymentAccount::class);
    }

    /**
     * @return HasMany<SellerPackage, $this>
     */
    public function ownPackages(): HasMany
    {
        return $this->hasMany(SellerPackage::class);
    }

    /**
     * @param  Builder<Storefront>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', StorefrontStatus::Active);
    }

    public function isActive(): bool
    {
        return $this->status === StorefrontStatus::Active;
    }

    /** The host name people use for this storefront. */
    public function host(): string
    {
        if ($this->domain !== null && $this->domain !== '') {
            return $this->domain;
        }

        $houseDomain = config('soldly.domains.house');
        if ($this->is_house && is_string($houseDomain) && $houseDomain !== '') {
            return $houseDomain;
        }

        return $this->slug.'.'.config('soldly.domains.storefront_base');
    }

    public function url(string $path = '/'): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.$this->host().'/'.ltrim($path, '/');
    }

    /** Plain words for sellers, shown at checkout and on receipts. */
    public function refundPolicyText(): string
    {
        return match ($this->refund_policy) {
            'none' => 'Packages are not refundable once paid.',
            'any_time' => 'Ask for a refund at any time before your home sells.',
            default => 'Full refund if you change your mind before your listing is approved.',
        };
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path !== null ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function heroUrl(): ?string
    {
        return $this->hero_path !== null ? Storage::disk('public')->url($this->hero_path) : null;
    }

    /** @return array{name: string}|null the website bot, when the agency has it on */
    private function botInfo(): ?array
    {
        if ($this->agency_id === null) {
            return null;
        }
        $s = app(TenantBot::class)->settings($this->agency_id);

        return $s['enabled'] ? ['name' => $s['name']] : null;
    }

    /** The design of the published home page (Sprint 51.4), so every page of the site looks the same. */
    public function look(): ?string
    {
        $look = SitePage::query()->where('site', SiteBuilder::forStorefront($this))->where('slug', '')->first()?->published['look'] ?? null;

        return $look !== null && isset(SiteLooks::LOOKS[$look]) ? $look : null;
    }

    /**
     * Brand details shared with every storefront page.
     *
     * @return array{id: int, name: string, tagline: string|null, logo_url: string|null, primary_color: string, accent_color: string, is_house: bool, agency_name: string|null, licence: string|null, contact: array<string, string|null>, social_links: array<string, string>, has_team: bool, has_about: bool, has_results: bool, bot: array{name: string}|null, look: string|null}
     */
    public function toPublicArray(): array
    {
        $agency = $this->agency;
        $brand = $agency !== null ? app(BrandKits::class)->resolve($agency) : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'tagline' => $this->tagline,
            'logo_url' => $this->logoUrl(),
            'primary_color' => $this->primary_color,
            'is_house' => $this->is_house,
            'agency_name' => $agency?->name,
            'accent_color' => Colours::accessible($this->primary_color),
            'licence' => $agency?->licence_number !== null ? 'Licence '.$agency->licence_number.($agency->licence_state !== null ? ' ('.$agency->licence_state.')' : '') : null,
            'contact' => array_filter([
                'address' => $this->contact['address'] ?? null,
                'phone' => $this->contact['phone'] ?? $agency?->phone,
                'email' => $this->contact['email'] ?? $agency?->email,
                'hours' => $this->contact['hours'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'social_links' => $this->social_links ?? [],
            'bot' => $this->botInfo(), // the agency's website bot (Sprint 39.3)
            'has_team' => $agency !== null && AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('show_on_storefront', true)->exists(),
            'has_about' => $this->about !== null && $this->about !== '',
            'has_network' => $agency !== null && Network::query()->where('agency_id', $agency->id)->where('enabled', true)->exists(), // Sprint 18.3
            'has_network_join' => $agency !== null && Network::query()->where('agency_id', $agency->id)->where('enabled', true)->where('join_open', true)->exists(), // Sprint 18.1
            'has_results' => (fn (array $r) => $r['ready'] || $r['reviews'] > 0)(app(SaleResults::class)->for($this->is_house ? null : $this->agency_id)), // Sprint 17.2
            'fonts' => $brand !== null ? ['heading' => $brand->headingFont, 'body' => $brand->bodyFont, 'heading_css' => Fonts::LIST[$brand->headingFont]['css'], 'body_css' => Fonts::LIST[$brand->bodyFont]['css']] : null,
            'secondary_color' => $brand?->secondary,
            'look' => $this->look(), // Sprint 51.4: listing pages follow the website's design
        ];
    }
}
