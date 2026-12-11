<?php

namespace Tests\WordPress;

use PHPUnit\Framework\TestCase;
use Soldly_Client;
use Soldly_Render;
use Soldly_Sync;

/**
 * The WordPress plugin's own logic (Sprint 13.4), run against small WordPress stand-ins: the key,
 * webhook signatures, how listings become pages, structured data, the main address and escaping.
 */
class SoldlyPluginTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__.'/wp-stubs.php';
        $dir = dirname(__DIR__, 2).'/integrations/wordpress/soldly-listings/includes/';
        require_once $dir.'class-soldly-client.php';
        require_once $dir.'class-soldly-sync.php';
        require_once $dir.'class-soldly-render.php';
    }

    /**
     * @return array<string, mixed>
     */
    private function listing(array $over = []): array
    {
        return [
            'id' => '01jabc', 'status' => 'active', 'url' => 'https://harbour.stores.soldsolo.com.au/property/manly-nsw-2095-01jabc', 'listing_type' => 'sale',
            'headline' => 'Sunny <b>home</b>', 'description' => "Timber floors.\n\nNorth deck.", 'listed_at' => '2027-01-10T00:00:00+11:00',
            'price' => ['display' => '$1,500,000', 'from' => 1500000],
            'address' => ['display' => '12 Harbour St, Manly NSW 2095', 'street_shown' => true, 'street_number' => '12', 'street_name' => 'Harbour St', 'suburb' => 'Manly', 'state' => 'NSW', 'postcode' => '2095'],
            'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1,
            'photos' => [['url' => 'https://cdn.soldly.test/p1.jpg', 'alt' => 'Front']],
            'inspections' => [['id' => '9', 'starts_at' => '2027-02-01T10:00:00+11:00', 'cancelled' => false, 'places_left' => 3]],
            ...$over,
        ];
    }

    public function test_the_key_is_one_string_with_the_client_id_and_secret(): void
    {
        $id = 'cl_'.str_repeat('a', 24);
        $secret = 'sk_'.str_repeat('B', 48);
        $this->assertSame([$id, $secret], Soldly_Client::parse_key("  wp_{$id}.{$secret} "));
        $this->assertNull(Soldly_Client::parse_key("{$id}.{$secret}"));
        $this->assertNull(Soldly_Client::parse_key('wp_nonsense'));
    }

    public function test_webhooks_are_accepted_only_with_a_fresh_valid_signature(): void
    {
        $body = '{"type":"listing.sold"}';
        $t = 1_800_000_000;
        $header = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, 'whsec_x');
        $this->assertTrue(Soldly_Client::verify($header, $body, 'whsec_x', $t + 10));
        $this->assertFalse(Soldly_Client::verify($header, $body.' ', 'whsec_x', $t + 10));
        $this->assertFalse(Soldly_Client::verify($header, $body, 'whsec_y', $t + 10));
        $this->assertFalse(Soldly_Client::verify($header, $body, 'whsec_x', $t + 600), 'older than five minutes');
        $this->assertFalse(Soldly_Client::verify($header, $body, '', $t));
    }

    public function test_listings_become_pages_and_gone_ones_are_taken_down(): void
    {
        $args = Soldly_Sync::post_args($this->listing());
        $this->assertSame('soldly_listing', $args['post_type']);
        $this->assertSame('12 Harbour St, Manly NSW 2095', $args['post_title']);
        $this->assertSame('publish', $args['post_status']);
        $this->assertSame('12-harbour-st-manly-nsw-2095-01jabc', $args['post_name']);
        $this->assertSame('draft', Soldly_Sync::post_args($this->listing(['status' => 'withdrawn']))['post_status']);
        $this->assertSame('publish', Soldly_Sync::post_args($this->listing(['status' => 'sold']))['post_status']);
    }

    public function test_listing_pages_escape_everything_and_carry_structured_data(): void
    {
        $html = Soldly_Render::listing_html($this->listing());
        $this->assertStringContainsString('Sunny &lt;b&gt;home&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>home</b>', $html);
        $this->assertStringContainsString('3 bed · 2 bath · 1 car', $html);
        $this->assertStringContainsString('<h3>Inspections</h3>', $html);

        $schema = Soldly_Render::schema($this->listing(), 'https://harbour.com.au/listings/x');
        $this->assertSame('RealEstateListing', $schema['@type']);
        $this->assertSame(1500000, $schema['offers']['price']);
        $this->assertSame('12 Harbour St', $schema['address']['streetAddress']);
        $hidden = Soldly_Render::schema($this->listing(['address' => ['display' => 'Manly NSW 2095', 'street_shown' => false, 'street_number' => null, 'suburb' => 'Manly']]), 'u');
        $this->assertArrayNotHasKey('streetAddress', array_filter($hidden['address']));
    }

    public function test_each_listing_has_one_main_address(): void
    {
        $here = 'https://harbour.com.au/listings/12-harbour-st';
        $this->assertSame($this->listing()['url'], Soldly_Render::canonical($this->listing(), $here, 'storefront'));
        $this->assertSame($here, Soldly_Render::canonical($this->listing(), $here, 'website'));
        $this->assertSame($here, Soldly_Render::canonical($this->listing(['url' => null]), $here, 'storefront'));
    }

    public function test_forms_post_to_wordpress_with_a_nonce_and_a_honeypot(): void
    {
        $form = Soldly_Render::enquiry_form('01jabc');
        $this->assertStringContainsString('name="action" value="soldly_enquiry"', $form);
        $this->assertStringContainsString('nonce-soldly_enquiry', $form);
        $this->assertStringContainsString('name="website"', $form);
        $this->assertStringContainsString('value="01jabc"', $form);
        $booking = Soldly_Render::booking_form('9', '2027-02-01T10:00:00+11:00');
        $this->assertStringContainsString('name="inspection_id" value="9"', $booking);
    }
}
