<?php

namespace App\Domain\Storefront\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Audit\Auditable;
use App\Domain\Storefront\Enums\StorefrontStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * A public private-sale site: Soldly's own (the house storefront) or an agency's.
 *
 * @property int $id
 * @property int|null $agency_id
 * @property bool $is_house
 * @property string $brochure_layout
 * @property string $name
 * @property string $slug
 * @property string|null $domain
 * @property string|null $tagline
 * @property string|null $logo_path
 * @property string $primary_color
 * @property StorefrontStatus $status
 * @property string $refund_policy until_approved | none | any_time
 * @property-read Agency|null $agency
 * @property-read StorefrontPaymentAccount|null $paymentAccount
 */
class Storefront extends Model
{
    use Auditable;

    protected $fillable = ['agency_id', 'is_house', 'name', 'slug', 'domain', 'tagline', 'logo_path', 'primary_color', 'status', 'refund_policy', 'brochure_layout'];

    protected $attributes = [
        'is_house' => false,
        'brochure_layout' => 'classic',
        'primary_color' => '#1F5C4A',
        'status' => 'active',
        'refund_policy' => 'until_approved',
    ];

    protected function casts(): array
    {
        return [
            'is_house' => 'boolean',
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
     * Seller packages sold on this storefront. The house storefront sells Soldly's packages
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

    /**
     * Brand details shared with every storefront page.
     *
     * @return array{id: int, name: string, tagline: string|null, logo_url: string|null, primary_color: string, is_house: bool, agency_name: string|null}
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'tagline' => $this->tagline,
            'logo_url' => $this->logoUrl(),
            'primary_color' => $this->primary_color,
            'is_house' => $this->is_house,
            'agency_name' => $this->agency?->name,
        ];
    }
}
