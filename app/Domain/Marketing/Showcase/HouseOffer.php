<?php

namespace App\Domain\Marketing\Showcase;

use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** SoldSolo's own private-seller offer (SoldSolo Homes): its address and packages, as set in the admin area. */
class HouseOffer
{
    public function house(): ?Storefront
    {
        return Storefront::query()->where('is_house', true)->first();
    }

    public function url(): string
    {
        return rtrim($this->house()?->url() ?? (string) config('app.url'), '/');
    }

    /** @return Collection<int, SellerPackage> */
    public function packageModels(): Collection
    {
        $house = $this->house();

        return SellerPackage::query()->active()->packages()->ordered()
            ->where(fn (Builder $q) => $house !== null ? $q->whereNull('storefront_id')->orWhere('storefront_id', $house->id) : $q->whereNull('storefront_id'))
            ->get();
    }

    /** @return list<array<string, mixed>> */
    public function packages(): array
    {
        return array_values($this->packageModels()->map->toPublicArray()->all());
    }

    /** The cheapest paid package in whole dollars, or null. */
    public function cheapest(): ?int
    {
        $cents = $this->packageModels()->where('price_cents', '>', 0)->min('price_cents');

        return is_numeric($cents) ? intdiv((int) $cents, 100) : null;
    }
}
