<?php

namespace Tests\Feature\Seller;

use App\Domain\Billing\Gst;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 38.6: Soldly's own one-off prices are before GST; agencies' prices are as they set them. */
class OneOffsPlusGstTest extends TestCase
{
    use RefreshDatabase;

    public function test_soldlys_packages_add_gst_and_agencies_packages_do_not(): void
    {
        config(['soldly.legal.gst_registered' => true]);
        $house = new SellerPackage(['price_cents' => 129500]);
        $house->storefront_id = null;
        $agency = new SellerPackage(['price_cents' => 129500]);
        $agency->storefront_id = 7;

        $this->assertTrue($house->addsGst());
        $this->assertSame(142450, $house->chargeCents());
        $this->assertTrue($house->toPublicArray()['plus_gst']);
        $this->assertFalse($agency->addsGst());
        $this->assertSame(129500, $agency->chargeCents());
        $this->assertFalse($agency->toPublicArray()['plus_gst']);

        app(Settings::class)->set(Gst::SETTING, 0);
        $this->assertFalse($house->addsGst());
        $this->assertSame(129500, $house->chargeCents());
    }
}
