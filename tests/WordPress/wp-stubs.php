<?php

/*
| The few WordPress functions the SoldSolo Listings plugin's own logic uses, so its tests run in
| the main suite without a WordPress install (Sprint 13.4). Options and post meta live in arrays.
*/

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__.'/');
}

$GLOBALS['wp_stub_options'] = [];
$GLOBALS['wp_stub_meta'] = [];

if (! function_exists('get_option')) {
    function get_option(string $name, mixed $default = false): mixed
    {
        return $GLOBALS['wp_stub_options'][$name] ?? $default;
    }

    function update_option(string $name, mixed $value, mixed $autoload = null): bool
    {
        $GLOBALS['wp_stub_options'][$name] = $value;

        return true;
    }

    function get_post_meta(int $id, string $key, bool $single = false): mixed
    {
        return $GLOBALS['wp_stub_meta'][$id][$key] ?? '';
    }

    function esc_html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    function esc_attr(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    function esc_url(string $url): string
    {
        return preg_match('#^(https?:)?//|^/#', $url) ? htmlspecialchars($url, ENT_QUOTES, 'UTF-8') : '';
    }

    function sanitize_title(string $title): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
    }

    function wp_json_encode(mixed $data): string|false
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    function wp_strip_all_tags(string $text): string
    {
        return trim(strip_tags($text));
    }

    function wpautop(string $text): string
    {
        return '<p>'.str_replace("\n\n", '</p><p>', $text).'</p>';
    }

    function wp_enqueue_style(string $handle): void {}

    function admin_url(string $path = ''): string
    {
        return 'https://example.com.au/wp-admin/'.$path;
    }

    function wp_nonce_field(string $action, string $name, bool $referer = true, bool $echo = true): string
    {
        return '<input type="hidden" name="'.$name.'" value="nonce-'.$action.'">';
    }

    function wp_date(string $format, int $time): string
    {
        return date($format, $time);
    }
}
