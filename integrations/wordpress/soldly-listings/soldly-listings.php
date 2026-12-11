<?php

/**
 * Plugin Name:       SoldSolo Listings
 * Plugin URI:        https://developers.soldsolo.com.au/docs/start
 * Description:       Your SoldSolo listings as real pages on your WordPress site, kept up to date within seconds, with enquiry and inspection booking forms that go straight to your SoldSolo inbox.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            SoldSolo
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       soldly-listings
 */
if (! defined('ABSPATH')) {
    exit;
}

define('SOLDLY_LISTINGS_VERSION', '1.0.0');
define('SOLDLY_LISTINGS_FILE', __FILE__);

require_once __DIR__.'/includes/class-soldly-client.php';
require_once __DIR__.'/includes/class-soldly-sync.php';
require_once __DIR__.'/includes/class-soldly-render.php';
require_once __DIR__.'/includes/class-soldly-admin.php';

Soldly_Sync::boot();
Soldly_Render::boot();
Soldly_Admin::boot();

register_activation_hook(__FILE__, ['Soldly_Sync', 'activate']);
register_deactivation_hook(__FILE__, ['Soldly_Sync', 'deactivate']);
