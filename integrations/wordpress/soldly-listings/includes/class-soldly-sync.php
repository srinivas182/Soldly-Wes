<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Keeps a WordPress page for every live SoldSolo listing (post type soldly_listing): webhooks
 * within seconds, and an hourly full check in case a webhook was missed.
 */
class Soldly_Sync
{
    public const TYPE = 'soldly_listing';

    public const LIVE = ['active', 'under_offer', 'sold', 'leased'];

    public static function boot(): void
    {
        add_action('init', [self::class, 'register']);
        add_action('rest_api_init', [self::class, 'routes']);
        add_action('soldly_hourly_sync', [self::class, 'sync_all']);
    }

    public static function register(): void
    {
        $base = (string) get_option('soldly_listings_base', 'listings');
        register_post_type(self::TYPE, [
            'label' => 'SoldSolo listings',
            'public' => true,
            'show_ui' => true,
            'show_in_menu' => true,
            'capability_type' => 'post',
            'capabilities' => ['create_posts' => 'do_not_allow'],
            'map_meta_cap' => true,
            'supports' => ['title', 'thumbnail'],
            'has_archive' => false,
            'rewrite' => ['slug' => $base !== '' ? $base : 'listings', 'with_front' => false],
            'show_in_rest' => false,
        ]);
    }

    public static function activate(): void
    {
        self::register();
        flush_rewrite_rules();
        if (! wp_next_scheduled('soldly_hourly_sync')) {
            wp_schedule_event(time() + 60, 'hourly', 'soldly_hourly_sync');
        }
    }

    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('soldly_hourly_sync');
        flush_rewrite_rules();
    }

    public static function routes(): void
    {
        register_rest_route('soldly/v1', '/webhook', [
            'methods' => 'POST',
            'callback' => [self::class, 'webhook'],
            'permission_callback' => '__return_true', // the signature is the check
        ]);
    }

    /**
     * A webhook from SoldSolo: check the signature, then fetch the listing and update its page.
     *
     * @param  WP_REST_Request  $request
     */
    public static function webhook($request): WP_REST_Response
    {
        $body = (string) $request->get_body();
        if (! Soldly_Client::verify((string) $request->get_header('soldly_signature'), $body, (string) get_option('soldly_webhook_secret', ''))) {
            return new WP_REST_Response(['ok' => false], 401);
        }
        $event = json_decode($body, true);
        $id = is_array($event) ? ($event['data']['listing']['id'] ?? null) : null;
        if (is_string($id)) {
            self::sync_one($id);
        }

        return new WP_REST_Response(['ok' => true], 200);
    }

    public static function sync_one(string $id): void
    {
        $response = Soldly_Client::request('GET', '/listings/'.rawurlencode($id));
        if ($response === null) {
            return;
        }
        $listing = is_array($response['body']) ? ($response['body']['data'] ?? null) : null;
        if (! is_array($listing)) {
            return;
        }
        self::save($listing);
    }

    /** Every listing, page by page; pages for listings that are gone are taken down. */
    public static function sync_all(): int
    {
        $seen = [];
        $cursor = null;
        do {
            $response = Soldly_Client::request('GET', '/listings?limit=100'.($cursor !== null ? '&cursor='.rawurlencode($cursor) : ''));
            if ($response === null || $response['status'] !== 200 || ! is_array($response['body'])) {
                return count($seen);
            }
            foreach ((array) ($response['body']['data'] ?? []) as $listing) {
                if (is_array($listing)) {
                    self::save($listing);
                    $seen[] = (string) $listing['id'];
                }
            }
            $cursor = $response['body']['next_cursor'] ?? null;
        } while (is_string($cursor) && $cursor !== '');

        foreach (get_posts(['post_type' => self::TYPE, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids']) as $post_id) {
            if (! in_array((string) get_post_meta((int) $post_id, '_soldly_id', true), $seen, true)) {
                wp_update_post(['ID' => (int) $post_id, 'post_status' => 'draft']);
            }
        }
        update_option('soldly_last_sync', time());

        return count($seen);
    }

    /**
     * The post for a listing, as WordPress wants it.
     *
     * @param  array<string, mixed>  $listing
     * @return array<string, mixed>
     */
    public static function post_args(array $listing): array
    {
        $address = is_array($listing['address'] ?? null) ? (string) ($listing['address']['display'] ?? '') : '';
        $live = in_array($listing['status'] ?? '', self::LIVE, true);

        return [
            'post_type' => self::TYPE,
            'post_title' => $address !== '' ? $address : (string) ($listing['headline'] ?? $listing['id']),
            'post_name' => sanitize_title($address.' '.$listing['id']),
            'post_status' => $live ? 'publish' : 'draft',
            'post_content' => '',
            'post_excerpt' => (string) ($listing['headline'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $listing
     */
    public static function save(array $listing): int
    {
        $existing = get_posts(['post_type' => self::TYPE, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_soldly_id', 'meta_value' => (string) $listing['id']]);
        $args = self::post_args($listing);
        if ($existing !== []) {
            $args['ID'] = (int) $existing[0];
            $post_id = (int) wp_update_post($args);
        } else {
            $post_id = (int) wp_insert_post($args);
        }
        if ($post_id > 0) {
            update_post_meta($post_id, '_soldly_id', (string) $listing['id']);
            update_post_meta($post_id, '_soldly_data', wp_slash(wp_json_encode($listing)));
        }

        return $post_id;
    }

    /**
     * The listing stored with a post.
     *
     * @return array<string, mixed>|null
     */
    public static function data(int $post_id): ?array
    {
        $data = json_decode((string) get_post_meta($post_id, '_soldly_data', true), true);

        return is_array($data) ? $data : null;
    }
}
