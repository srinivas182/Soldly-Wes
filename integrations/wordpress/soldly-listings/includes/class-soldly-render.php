<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * What visitors see: each listing's page, shortcodes and blocks for grids, sold results, the
 * team, and enquiry and booking forms that go straight to the agency's SoldSolo inbox. Search
 * engines get listing structured data and one main address per listing.
 */
class Soldly_Render
{
    public const SHORTCODES = ['soldly_listings', 'soldly_sold', 'soldly_listing', 'soldly_enquiry', 'soldly_booking', 'soldly_team'];

    public static function boot(): void
    {
        foreach (self::SHORTCODES as $tag) {
            add_shortcode($tag, [self::class, $tag]);
        }
        add_filter('the_content', [self::class, 'content']);
        add_action('wp_head', [self::class, 'head'], 1);
        add_filter('get_canonical_url', [self::class, 'canonical_filter'], 10, 2);
        add_action('admin_post_nopriv_soldly_enquiry', [self::class, 'handle_enquiry']);
        add_action('admin_post_soldly_enquiry', [self::class, 'handle_enquiry']);
        add_action('admin_post_nopriv_soldly_booking', [self::class, 'handle_booking']);
        add_action('admin_post_soldly_booking', [self::class, 'handle_booking']);
        add_action('init', [self::class, 'blocks']);
        add_action('wp_enqueue_scripts', fn () => wp_register_style('soldly-listings', plugins_url('blocks/soldly.css', SOLDLY_LISTINGS_FILE), [], SOLDLY_LISTINGS_VERSION));
    }

    /** Server-rendered blocks: the same output as the shortcodes, insertable in the editor. */
    public static function blocks(): void
    {
        wp_register_script('soldly-blocks', plugins_url('blocks/editor.js', SOLDLY_LISTINGS_FILE), ['wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor'], SOLDLY_LISTINGS_VERSION, true);
        foreach (['listings', 'sold', 'team', 'enquiry'] as $name) {
            register_block_type('soldly/'.$name, ['editor_script' => 'soldly-blocks', 'render_callback' => fn ($attrs) => (string) call_user_func([self::class, 'soldly_'.$name], is_array($attrs) ? $attrs : [])]);
        }
    }

    /**
     * @param  array<string, mixed>|string  $atts
     */
    public static function soldly_listings($atts = []): string
    {
        $atts = shortcode_atts(['type' => 'sale', 'limit' => '24'], is_array($atts) ? $atts : []);
        $cards = [];
        foreach (self::posts() as $post_id => $listing) {
            if (count($cards) >= (int) $atts['limit']) {
                break;
            }
            $rental = ($listing['listing_type'] ?? 'sale') === 'rental';
            if (! in_array($listing['status'] ?? '', ['active', 'under_offer'], true) || $rental !== ($atts['type'] === 'rent')) {
                continue;
            }
            $cards[] = self::card($post_id, $listing);
        }

        return self::grid($cards, 'No homes for '.($atts['type'] === 'rent' ? 'rent' : 'sale').' right now.');
    }

    /**
     * @param  array<string, mixed>|string  $atts
     */
    public static function soldly_sold($atts = []): string
    {
        $atts = shortcode_atts(['limit' => '12'], is_array($atts) ? $atts : []);
        $cards = [];
        foreach (self::posts() as $post_id => $listing) {
            if (count($cards) < (int) $atts['limit'] && in_array($listing['status'] ?? '', ['sold', 'leased'], true)) {
                $cards[] = self::card($post_id, $listing);
            }
        }

        return self::grid($cards, 'No recent sales to show yet.');
    }

    /**
     * One listing: the current listing page, or [soldly_listing id="…"].
     *
     * @param  array<string, mixed>|string  $atts
     */
    public static function soldly_listing($atts = []): string
    {
        $atts = shortcode_atts(['id' => ''], is_array($atts) ? $atts : []);
        $post_id = $atts['id'] !== '' ? self::post_for((string) $atts['id']) : (int) get_the_ID();
        $listing = $post_id > 0 ? Soldly_Sync::data($post_id) : null;

        return $listing !== null ? self::listing_html($listing) : '';
    }

    /**
     * @param  array<string, mixed>|string  $atts
     */
    public static function soldly_enquiry($atts = []): string
    {
        $atts = shortcode_atts(['id' => ''], is_array($atts) ? $atts : []);
        $id = $atts['id'] !== '' ? (string) $atts['id'] : (string) get_post_meta((int) get_the_ID(), '_soldly_id', true);

        return $id !== '' ? self::enquiry_form($id) : '';
    }

    /**
     * @param  array<string, mixed>|string  $atts
     */
    public static function soldly_booking($atts = []): string
    {
        $listing = Soldly_Sync::data((int) get_the_ID());
        $out = '';
        foreach ((array) ($listing['inspections'] ?? []) as $i) {
            if (is_array($i) && ! ($i['cancelled'] ?? false) && ($i['places_left'] ?? 1) !== 0) {
                $out .= self::booking_form((string) $i['id'], (string) $i['starts_at']);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>|string  $atts
     */
    public static function soldly_team($atts = []): string
    {
        $agents = get_transient('soldly_team');
        if (! is_array($agents)) {
            $response = Soldly_Client::request('GET', '/agents');
            $agents = $response !== null && $response['status'] === 200 && is_array($response['body']) ? (array) ($response['body']['data'] ?? []) : [];
            set_transient('soldly_team', $agents, HOUR_IN_SECONDS);
        }
        $out = '<ul class="soldly-team">';
        foreach ($agents as $a) {
            if (! is_array($a)) {
                continue;
            }
            $out .= '<li>'.(! empty($a['photo_url']) ? '<img src="'.esc_url((string) $a['photo_url']).'" alt="" loading="lazy">' : '')
                .'<strong>'.esc_html((string) $a['name']).'</strong><br>'.esc_html((string) ($a['title'] ?? ''))
                .(! empty($a['phone']) ? '<br><a href="tel:'.esc_attr(preg_replace('/[^0-9+]/', '', (string) $a['phone'])).'">'.esc_html((string) $a['phone']).'</a>' : '').'</li>';
        }

        return $out.'</ul>';
    }

    /** Listing pages show the listing, its inspections and the enquiry form. */
    public static function content(string $content): string
    {
        if (get_post_type() !== Soldly_Sync::TYPE || ! in_the_loop() || ! is_main_query()) {
            return $content;
        }
        $listing = Soldly_Sync::data((int) get_the_ID());
        if ($listing === null) {
            return $content;
        }
        $open = in_array($listing['status'] ?? '', ['active', 'under_offer'], true);

        return self::listing_html($listing).($open ? self::soldly_booking().self::enquiry_form((string) $listing['id']) : '');
    }

    /**
     * @param  array<string, mixed>  $listing
     */
    public static function listing_html(array $listing): string
    {
        wp_enqueue_style('soldly-listings');
        $photos = '';
        foreach (array_slice((array) ($listing['photos'] ?? []), 0, 36) as $i => $p) {
            if (is_array($p)) {
                $photos .= '<img src="'.esc_url((string) $p['url']).'" alt="'.esc_attr((string) ($p['alt'] ?? '')).'"'.($i > 0 ? ' loading="lazy"' : '').'>';
            }
        }
        $price = is_array($listing['price'] ?? null) ? (string) ($listing['price']['display'] ?? '') : '';
        $times = '';
        foreach ((array) ($listing['inspections'] ?? []) as $i) {
            if (is_array($i) && ! ($i['cancelled'] ?? false)) {
                $times .= '<li>'.esc_html(self::when((string) $i['starts_at'])).'</li>';
            }
        }

        return '<div class="soldly-listing">'
            .($photos !== '' ? '<div class="soldly-photos">'.$photos.'</div>' : '')
            .'<p class="soldly-price">'.esc_html($price).'</p>'
            .'<p class="soldly-facts">'.esc_html(self::facts($listing)).'</p>'
            .(! empty($listing['headline']) ? '<h2>'.esc_html((string) $listing['headline']).'</h2>' : '')
            .wpautop(esc_html((string) ($listing['description'] ?? '')))
            .($times !== '' ? '<h3>Inspections</h3><ul>'.$times.'</ul>' : '')
            .'</div>';
    }

    /**
     * Listing structured data, as buyers see the listing.
     *
     * @param  array<string, mixed>  $listing
     * @return array<string, mixed>
     */
    public static function schema(array $listing, string $url): array
    {
        $address = is_array($listing['address'] ?? null) ? $listing['address'] : [];
        $price = is_array($listing['price'] ?? null) ? $listing['price'] : [];

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'RealEstateListing',
            'name' => (string) ($listing['headline'] ?? $address['display'] ?? ''),
            'url' => $url,
            'datePosted' => $listing['listed_at'] ?? null,
            'image' => array_values(array_map(fn ($p) => is_array($p) ? $p['url'] : null, (array) ($listing['photos'] ?? []))),
            'description' => wp_strip_all_tags((string) ($listing['description'] ?? '')),
            'offers' => ($price['from'] ?? null) !== null ? ['@type' => 'Offer', 'price' => $price['from'], 'priceCurrency' => 'AUD'] : null,
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => ($address['street_shown'] ?? false) ? trim(($address['street_number'] ?? '').' '.($address['street_name'] ?? '')) : null,
                'addressLocality' => $address['suburb'] ?? null, 'addressRegion' => $address['state'] ?? null, 'postalCode' => $address['postcode'] ?? null, 'addressCountry' => 'AU'],
        ], fn ($v) => $v !== null && $v !== []);
    }

    /**
     * The listing's main address (Sprint 13 decision 7): the SoldSolo page unless the agency made
     * its website the main site.
     *
     * @param  array<string, mixed>  $listing
     */
    public static function canonical(array $listing, string $here, string $main_site): string
    {
        return $main_site === 'website' || empty($listing['url']) ? $here : (string) $listing['url'];
    }

    public static function head(): void
    {
        if (! is_singular(Soldly_Sync::TYPE)) {
            return;
        }
        $listing = Soldly_Sync::data((int) get_the_ID());
        if ($listing === null) {
            return;
        }
        echo '<script type="application/ld+json">'.wp_json_encode(self::schema($listing, (string) get_permalink())).'</script>'."\n";
    }

    /**
     * @param  string  $url
     * @param  WP_Post  $post
     */
    public static function canonical_filter($url, $post): string
    {
        if (! isset($post->post_type) || $post->post_type !== Soldly_Sync::TYPE) {
            return (string) $url;
        }
        $listing = Soldly_Sync::data((int) $post->ID);

        return $listing !== null ? self::canonical($listing, (string) $url, (string) get_option('soldly_main_site', 'storefront')) : (string) $url;
    }

    public static function handle_enquiry(): void
    {
        $back = wp_get_referer() ?: home_url('/');
        if (! wp_verify_nonce((string) ($_POST['_soldly'] ?? ''), 'soldly_enquiry') || ! empty($_POST['website'])) {
            wp_safe_redirect(add_query_arg('soldly', 'error', $back));
            exit;
        }
        $body = [
            'listing_id' => sanitize_text_field(wp_unslash((string) ($_POST['listing_id'] ?? ''))),
            'name' => sanitize_text_field(wp_unslash((string) ($_POST['name'] ?? ''))),
            'email' => sanitize_email(wp_unslash((string) ($_POST['email'] ?? ''))),
            'phone' => sanitize_text_field(wp_unslash((string) ($_POST['phone'] ?? ''))) ?: null,
            'message' => sanitize_textarea_field(wp_unslash((string) ($_POST['message'] ?? ''))) ?: null,
        ];
        $response = Soldly_Client::request('POST', '/enquiries', $body);
        wp_safe_redirect(add_query_arg('soldly', $response !== null && $response['status'] === 201 ? 'sent' : 'error', $back).'#soldly-form');
        exit;
    }

    public static function handle_booking(): void
    {
        $back = wp_get_referer() ?: home_url('/');
        if (! wp_verify_nonce((string) ($_POST['_soldly'] ?? ''), 'soldly_booking') || ! empty($_POST['website'])) {
            wp_safe_redirect(add_query_arg('soldly', 'error', $back));
            exit;
        }
        $id = (int) ($_POST['inspection_id'] ?? 0);
        $response = Soldly_Client::request('POST', '/inspections/'.$id.'/bookings', [
            'name' => sanitize_text_field(wp_unslash((string) ($_POST['name'] ?? ''))),
            'email' => sanitize_email(wp_unslash((string) ($_POST['email'] ?? ''))),
            'people' => max(1, min(6, (int) ($_POST['people'] ?? 1))),
        ]);
        wp_safe_redirect(add_query_arg('soldly', $response !== null && $response['status'] === 201 ? 'booked' : 'full', $back).'#soldly-form');
        exit;
    }

    public static function enquiry_form(string $listing_id): string
    {
        $notice = match ((string) ($_GET['soldly'] ?? '')) {
            'sent' => 'Thanks. Your enquiry has gone to the agent, who will be in touch soon.',
            'booked' => 'Booked. We’ve emailed you the details and a calendar invitation.',
            'full' => 'That inspection can’t be booked now. Please send an enquiry instead.',
            'error' => 'That didn’t send. Please check your details and try again.',
            default => '',
        };

        return '<form id="soldly-form" class="soldly-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">'
            .($notice !== '' ? '<p role="status">'.esc_html($notice).'</p>' : '')
            .'<h3>Ask the agent</h3>'
            .'<input type="hidden" name="action" value="soldly_enquiry"><input type="hidden" name="listing_id" value="'.esc_attr($listing_id).'">'
            .wp_nonce_field('soldly_enquiry', '_soldly', true, false)
            .'<p><label>Name<br><input name="name" required autocomplete="name"></label></p>'
            .'<p><label>Email<br><input type="email" name="email" required autocomplete="email"></label></p>'
            .'<p><label>Phone (optional)<br><input type="tel" name="phone" autocomplete="tel"></label></p>'
            .'<p><label>Message<br><textarea name="message" rows="3"></textarea></label></p>'
            .'<input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">'
            .'<p><button type="submit">Send</button></p></form>';
    }

    public static function booking_form(string $inspection_id, string $starts_at): string
    {
        return '<form class="soldly-form soldly-booking" method="post" action="'.esc_url(admin_url('admin-post.php')).'">'
            .'<h4>Book '.esc_html(self::when($starts_at)).'</h4>'
            .'<input type="hidden" name="action" value="soldly_booking"><input type="hidden" name="inspection_id" value="'.esc_attr($inspection_id).'">'
            .wp_nonce_field('soldly_booking', '_soldly', true, false)
            .'<p><label>Name<br><input name="name" required autocomplete="name"></label></p>'
            .'<p><label>Email<br><input type="email" name="email" required autocomplete="email"></label></p>'
            .'<p><label>People<br><select name="people"><option>1</option><option>2</option><option>3</option><option>4</option></select></label></p>'
            .'<input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">'
            .'<p><button type="submit">Book my place</button></p></form>';
    }

    /**
     * @param  array<string, mixed>  $listing
     */
    public static function facts(array $listing): string
    {
        $parts = [];
        foreach (['bedrooms' => 'bed', 'bathrooms' => 'bath', 'car_spaces' => 'car'] as $key => $label) {
            if (! empty($listing[$key])) {
                $parts[] = (int) $listing[$key].' '.$label;
            }
        }

        return implode(' · ', $parts);
    }

    private static function when(string $iso): string
    {
        $time = strtotime($iso);

        return $time !== false ? wp_date('D j M, g:ia', $time) : $iso;
    }

    /**
     * @param  array<string, mixed>  $listing
     */
    private static function card(int $post_id, array $listing): string
    {
        $photo = is_array($listing['photos'][0] ?? null) ? $listing['photos'][0] : null;
        $price = is_array($listing['price'] ?? null) ? (string) ($listing['price']['display'] ?? '') : '';

        return '<li class="soldly-card"><a href="'.esc_url((string) get_permalink($post_id)).'">'
            .($photo !== null ? '<img src="'.esc_url((string) $photo['url']).'" alt="'.esc_attr((string) ($photo['alt'] ?? '')).'" loading="lazy">' : '')
            .'<span class="soldly-price">'.esc_html($price).'</span><span>'.esc_html((string) get_the_title($post_id)).'</span>'
            .'<span class="soldly-facts">'.esc_html(self::facts($listing)).'</span></a></li>';
    }

    /**
     * @param  list<string>  $cards
     */
    private static function grid(array $cards, string $empty): string
    {
        wp_enqueue_style('soldly-listings');

        return $cards === [] ? '<p>'.esc_html($empty).'</p>' : '<ul class="soldly-grid">'.implode('', $cards).'</ul>';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function posts(): array
    {
        $out = [];
        foreach (get_posts(['post_type' => Soldly_Sync::TYPE, 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids']) as $id) {
            $data = Soldly_Sync::data((int) $id);
            if ($data !== null) {
                $out[(int) $id] = $data;
            }
        }

        return $out;
    }

    private static function post_for(string $soldly_id): int
    {
        $ids = get_posts(['post_type' => Soldly_Sync::TYPE, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_soldly_id', 'meta_value' => $soldly_id]);

        return $ids !== [] ? (int) $ids[0] : 0;
    }
}
