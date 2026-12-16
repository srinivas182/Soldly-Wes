<?php

namespace App\Domain\Cells;

/**
 * This installation's cell, and the cell carried by ids that leave it (Sprint 49.2).
 *
 * Ids that come back to the platform from outside (Stripe objects, reply emails, API credentials, phone
 * callbacks) carry the cell that issued them, so the router (49.3) can send them to the right cell without
 * a lookup. The home cell issues untagged ids; anything untagged belongs to the home cell.
 */
final class Cell
{
    private const NUMBER = '[1-9][0-9]{0,3}';

    /** The number set in CELL_ID, or null in the home cell (which tags nothing). */
    public static function tag(): ?string
    {
        $id = trim((string) config('cell.id'));

        return preg_match('/^'.self::NUMBER.'$/', $id) === 1 && $id !== self::home() ? $id : null;
    }

    /** This cell's number, home cell included. */
    public static function id(): string
    {
        return self::tag() ?? self::home();
    }

    public static function home(): string
    {
        return (string) config('cell.home', '1');
    }

    /** A prefix for issued ids: "c2_" in cell 2, nothing in the home cell. */
    public static function prefix(string $separator = '_'): string
    {
        return ($tag = self::tag()) !== null ? "c{$tag}{$separator}" : '';
    }

    /** Added to reply email addresses: "+c2" in cell 2, nothing in the home cell. */
    public static function emailSuffix(): string
    {
        return ($tag = self::tag()) !== null ? "+c{$tag}" : '';
    }

    /**
     * Adds the cell to a Stripe metadata array (and to the metadata Stripe copies onto the payment or
     * subscription a checkout creates), so webhooks about the object can be routed.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function tagStripe(string $path, array $params): array
    {
        if (($tag = self::tag()) === null) {
            return $params;
        }
        if (isset($params['metadata']) && is_array($params['metadata'])) {
            $params['metadata']['cell'] = $tag;
        }
        foreach (['subscription_data', 'payment_intent_data'] as $key) {
            if (isset($params[$key]['metadata']) && is_array($params[$key]['metadata'])) {
                $params[$key]['metadata']['cell'] = $tag;
            }
        }
        if (preg_replace('#^(v1/)#', '', trim($path, '/')) === 'checkout/sessions') {
            $params['metadata'] = array_merge(is_array($params['metadata'] ?? null) ? $params['metadata'] : [], ['cell' => $tag]);
            $key = ($params['mode'] ?? 'payment') === 'subscription' ? 'subscription_data' : (($params['mode'] ?? 'payment') === 'payment' ? 'payment_intent_data' : null);
            if ($key !== null) {
                $data = is_array($params[$key] ?? null) ? $params[$key] : [];
                $data['metadata'] = array_merge(is_array($data['metadata'] ?? null) ? $data['metadata'] : [], ['cell' => $tag]);
                $params[$key] = $data;
            }
        }

        return $params;
    }

    /** Adds the cell to a callback URL given to an outside service (Twilio). */
    public static function tagUrl(string $url): string
    {
        if (($tag = self::tag()) === null) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'cell='.$tag;
    }

    /**
     * The cell an id from outside belongs to: the home cell when it carries none.
     *
     * Understands API client ids and secrets (cl_c2_..., sk_c2_...), API tokens (c2....), reply email
     * local parts (c-token+c2) and Stripe metadata (['cell' => '2']).
     *
     * @param  string|array<string, mixed>|null  $ref
     */
    public static function of(string|array|null $ref): string
    {
        if (is_array($ref)) {
            $cell = is_scalar($ref['cell'] ?? null) ? (string) $ref['cell'] : '';

            return preg_match('/^'.self::NUMBER.'$/', $cell) === 1 ? $cell : self::home();
        }
        $ref = (string) $ref;
        $patterns = [
            '/^(?:cl|sk)_c('.self::NUMBER.')_/',  // API client id or secret
            '/^c('.self::NUMBER.')\./',             // API access token
            '/\+c('.self::NUMBER.')(?:@|$)/',       // reply email address
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $ref, $m) === 1) {
                return $m[1];
            }
        }

        return self::home();
    }
}
