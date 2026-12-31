<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Billing\Gst;
use App\Domain\Marketing\PackageServices;
use App\Domain\Marketing\Showcase\PackageIncludes;
use App\Domain\Seller\SuccessFees\SuccessFees;
use App\Domain\Shared\Audit\Auditable;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A package a private seller can buy from SoldSolo, shown on the public pricing section.
 * Checkout is added in Sprint 2.
 *
 * @property int $id
 * @property bool $includes_phone_line
 * @property int $line_minutes_month the private number's monthly minutes (Sprint 71.5)
 * @property int $line_texts_month the private number's monthly texts
 * @property string $slug
 * @property string $name
 * @property string $summary
 * @property int|null $storefront_id
 * @property-read Storefront|null $storefront
 * @property int $price_cents before GST on Soldly's own packages (Sprint 38.6); agencies' packages as the agency sets them
 * @property bool $is_addon an extra bought on top of a package
 * @property string $billing_note
 * @property list<string> $features
 * @property bool $highlighted
 * @property int $sort_order
 * @property bool $active
 * @property int $photo_enhancements enhanced photos included per listing (Sprint 44.1)
 * @property bool $includes_sre SRE FlexSale is included (Soldly's packages, Sprint 30.3)
 * @property string $audience 'sale' or 'rental' (private landlords, Sprint 30.8)
 * @property list<string>|null $channels where it is published: website, rea, domain, sre (Sprint 30.2)
 * @property string $service_level diy, assisted or full: who does the work (Sprint 15C.2)
 * @property list<string>|null $agent_jobs the jobs an agent-assisted package includes (Sprint 15C.2)
 * @property string|null $success_fee_kind fixed or percent: a fee when the home sells (Sprint 15C.4)
 * @property int|null $success_fee_cents
 * @property float|null $success_fee_percent
 * @property int|null $success_fee_cap_cents
 */
class SellerPackage extends Model
{
    use Auditable;

    protected $fillable = ['storefront_id', 'slug', 'name', 'summary', 'price_cents', 'is_addon', 'billing_note', 'features', 'highlighted', 'sort_order', 'active', 'includes_phone_line', 'channels', 'includes_sre', 'audience', 'photo_enhancements', 'service_level', 'agent_jobs', 'success_fee_kind', 'success_fee_cents', 'success_fee_percent', 'success_fee_cap_cents', 'line_minutes_month', 'line_texts_month'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'agent_jobs' => 'array',
            'success_fee_cents' => 'integer',
            'success_fee_percent' => 'float',
            'success_fee_cap_cents' => 'integer',
            'includes_phone_line' => 'boolean',
            'line_minutes_month' => 'integer',
            'line_texts_month' => 'integer',
            'features' => 'array',
            'highlighted' => 'boolean',
            'is_addon' => 'boolean',
            'sort_order' => 'integer',
            'active' => 'boolean',
            'channels' => 'array',
            'includes_sre' => 'boolean',
        ];
    }

    /**
     * @param  Builder<SellerPackage>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * @param  Builder<SellerPackage>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('price_cents');
    }

    /**
     * @param  Builder<SellerPackage>  $query
     */
    public function scopePackages(Builder $query): void
    {
        $query->where('is_addon', false)->where('audience', 'sale');
    }

    /**
     * Packages for private landlords renting out their home (Sprint 30.8).
     *
     * @param  Builder<SellerPackage>  $query
     */
    public function scopeForLandlords(Builder $query): void
    {
        $query->where('is_addon', false)->where('audience', 'rental');
    }

    public function forRental(): bool
    {
        return $this->audience === 'rental';
    }

    /**
     * @param  Builder<SellerPackage>  $query
     */
    public function scopeAddons(Builder $query): void
    {
        $query->where('is_addon', true);
    }

    /**
     * The agency storefront that sells it; null for Soldly's own packages.
     *
     * @return BelongsTo<Storefront, $this>
     */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /** Soldly's own packages are priced before GST, and GST is added when the seller pays (Sprint 38.6). */
    public function addsGst(): bool
    {
        return $this->storefront_id === null && Gst::charged();
    }

    /** What the seller pays: the price, plus GST on Soldly's own packages. */
    public function chargeCents(): int
    {
        return $this->addsGst() ? Gst::add($this->price_cents) : $this->price_cents;
    }

    /**
     * Shape sent to public pages.
     *
     * @return array{slug: string, name: string, summary: string, price_cents: int, is_addon: bool, billing_note: string, features: list<string>, highlighted: bool, channels: list<string>, includes_sre: bool, audience: string, plus_gst: bool, charge_cents: int}
     */
    public function toPublicArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'summary' => $this->summary,
            'price_cents' => $this->price_cents,
            'is_addon' => $this->is_addon,
            'billing_note' => $this->billing_note,
            'features' => $this->features,
            'highlighted' => $this->highlighted,
            'channels' => $this->channels ?? [],
            'includes_sre' => $this->includes_sre,
            'audience' => $this->audience ?? 'sale',
            'service_level' => $this->service_level ?? 'assisted', // Sprint 15C.2
            'agent_jobs' => PackageServices::jobs($this),
            // Sprint 15C.4: the fee when the home sells, in words, and the numbers for the agency's form.
            'success_fee' => SuccessFees::describe($this),
            'success_fee_kind' => $this->success_fee_kind,
            'success_fee_cents' => $this->success_fee_cents,
            'success_fee_percent' => $this->success_fee_percent,
            'success_fee_cap_cents' => $this->success_fee_cap_cents,
            'plus_gst' => $this->addsGst(), // Sprint 38.6: shown as "$X + GST"
            'charge_cents' => $this->chargeCents(), // what the seller pays
            // Lines written from the package's own settings (Sprint 47.0), shown above the typed ones.
            'included' => PackageIncludes::lines($this),
        ];
    }
}
