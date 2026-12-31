<?php

namespace Tests\Feature\Marketing;

use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Domain\Marketing\Showcase\PackageIncludes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 47.0: package cards show what each package really includes, from its own settings. */
class PackageIncludesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_package_setting_is_described_so_cards_cannot_fall_behind(): void
    {
        $settings = (new SellerPackage)->getFillable();
        sort($settings);
        $described = array_keys(PackageIncludes::SETTINGS);
        sort($described);
        $this->assertSame($settings, $described, 'A package setting was added or removed: say in PackageIncludes::SETTINGS how it reaches the package cards.');
    }

    public function test_lines_come_from_the_package_settings_and_typed_repeats_are_dropped(): void
    {
        $package = new SellerPackage(['name' => 'Premium', 'price_cents' => 0, 'features' => ['20 AI photo enhancements, honestly labelled', 'Floor plan'], 'photo_enhancements' => 20, 'includes_phone_line' => true]);
        $this->assertSame(['20 AI photo enhancements, honestly labelled', 'Your own enquiry phone number, so yours stays private'], PackageIncludes::lines($package));
        $this->assertSame(['1 AI photo enhancement, honestly labelled'], PackageIncludes::lines(new SellerPackage(['photo_enhancements' => 1])));
        $this->assertSame([], PackageIncludes::lines(new SellerPackage(['photo_enhancements' => 0, 'includes_phone_line' => false])));
        $this->assertSame(['Floor plan'], PackageIncludes::withoutRepeats(['20 ai photo enhancements, honestly labelled ', 'Floor plan'], PackageIncludes::lines($package)));
        $this->assertSame(PackageIncludes::lines($package), $package->toPublicArray()['included']);
        // Sprint 71.5: the private number with the package's monthly limits.
        $this->assertSame(["A private number for buyers' calls and texts (60 minutes and 100 texts a month), so your mobile stays private"],
            PackageIncludes::lines(new SellerPackage(['photo_enhancements' => 0, 'includes_phone_line' => true, 'line_minutes_month' => 60, 'line_texts_month' => 100])));
    }

    public function test_every_package_tools_are_private_seller_items_only(): void
    {
        foreach (FeatureCatalogue::AREAS as $key => $area) {
            foreach ($area['groups'] as $group) {
                foreach ($group['items'] as $item) {
                    if (($item['every_package'] ?? false) === true) {
                        $this->assertSame('sellers', $key, "{$item['title']} is marked for every package but is not a private-seller item.");
                    }
                }
            }
        }
        $this->assertContains('Videos and social posts', array_column(FeatureCatalogue::everyPackage(), 'title'));
    }
}
