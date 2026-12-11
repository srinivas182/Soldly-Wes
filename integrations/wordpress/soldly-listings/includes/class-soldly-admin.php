<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Settings, SoldSolo Listings: paste the key, choose where listings live, connect. Connecting
 * registers this site's webhook address with SoldSolo and brings in every listing.
 */
class Soldly_Admin
{
    public static function boot(): void
    {
        add_action('admin_menu', fn () => add_options_page('SoldSolo Listings', 'SoldSolo Listings', 'manage_options', 'soldly-listings', [self::class, 'page']));
        add_action('admin_post_soldly_connect', [self::class, 'connect']);
    }

    public static function page(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }
        $connected = (string) get_option('soldly_webhook_secret', '') !== '';
        $last = (int) get_option('soldly_last_sync', 0);
        $notice = (string) ($_GET['soldly'] ?? '');
        echo '<div class="wrap"><h1>SoldSolo Listings</h1>';
        if ($notice !== '') {
            echo '<div class="notice '.($notice === 'connected' ? 'notice-success' : 'notice-error').'"><p>'.esc_html(match ($notice) {
                'connected' => 'Connected. Your listings are on your site and will stay up to date.',
                'badkey' => 'That key doesn’t look right. Copy it again from SoldSolo’s Your website page.',
                default => 'SoldSolo didn’t answer. Check the key and try again.',
            }).'</p></div>';
        }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">'
            .'<input type="hidden" name="action" value="soldly_connect">'.wp_nonce_field('soldly_connect', '_soldly', true, false)
            .'<table class="form-table"><tr><th><label for="soldly_key">WordPress key</label></th><td>'
            .'<input id="soldly_key" name="soldly_key" class="regular-text" autocomplete="off" placeholder="'.($connected ? 'Saved. Paste a new one to change it.' : 'wp_cl_…').'">'
            .'<p class="description">Make it on SoldSolo: Storefront, Your website, Make a WordPress key.</p></td></tr>'
            .'<tr><th><label for="soldly_listings_base">Listings address</label></th><td>'.esc_html(home_url('/')).'<input id="soldly_listings_base" name="soldly_listings_base" value="'.esc_attr((string) get_option('soldly_listings_base', 'listings')).'"> /…</td></tr>'
            .'</table><p><button class="button button-primary" type="submit">'.($connected ? 'Save and sync now' : 'Connect').'</button></p></form>';
        echo '<p>'.($last > 0 ? esc_html('Last full sync: '.wp_date('j M Y, g:ia', $last).'.') : 'Not synced yet.').'</p>';
        echo '<h2>Showing listings</h2><p>Each listing has its own page. Add these anywhere with a block or shortcode: '
            .'<code>[soldly_listings]</code>, <code>[soldly_listings type="rent"]</code>, <code>[soldly_sold]</code>, <code>[soldly_team]</code>, <code>[soldly_listing id="…"]</code>, <code>[soldly_enquiry id="…"]</code>.</p></div>';
    }

    public static function connect(): void
    {
        if (! current_user_can('manage_options') || ! wp_verify_nonce((string) ($_POST['_soldly'] ?? ''), 'soldly_connect')) {
            wp_die('Not allowed.');
        }
        $back = admin_url('options-general.php?page=soldly-listings');
        $base = sanitize_title(wp_unslash((string) ($_POST['soldly_listings_base'] ?? 'listings')));
        update_option('soldly_listings_base', $base !== '' ? $base : 'listings');
        $key = trim(wp_unslash((string) ($_POST['soldly_key'] ?? '')));
        if ($key !== '') {
            if (Soldly_Client::parse_key($key) === null) {
                wp_safe_redirect(add_query_arg('soldly', 'badkey', $back));
                exit;
            }
            update_option('soldly_key', $key, false);
            delete_transient('soldly_token');
        }
        $hook = Soldly_Client::request('POST', '/webhooks', ['url' => rest_url('soldly/v1/webhook'), 'events' => ['listing.published', 'listing.updated', 'listing.price_changed', 'listing.under_offer', 'listing.sold', 'listing.withdrawn', 'inspection.scheduled', 'inspection.cancelled', 'inspection.updated']]);
        if ($hook === null || $hook['status'] !== 201 || ! is_array($hook['body'])) {
            wp_safe_redirect(add_query_arg('soldly', 'failed', $back));
            exit;
        }
        update_option('soldly_webhook_secret', (string) ($hook['body']['data']['secret'] ?? ''), false);
        $site = Soldly_Client::request('GET', '/site');
        update_option('soldly_main_site', is_array($site['body'] ?? null) ? (string) ($site['body']['data']['main_site'] ?? 'storefront') : 'storefront');
        Soldly_Sync::register();
        flush_rewrite_rules();
        Soldly_Sync::sync_all();
        wp_safe_redirect(add_query_arg('soldly', 'connected', $back));
        exit;
    }
}
