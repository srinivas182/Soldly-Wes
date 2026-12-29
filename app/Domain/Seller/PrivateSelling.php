<?php

namespace App\Domain\Seller;

use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;

/**
 * Whether Soldly sells to home owners directly (owner, 29 Dec 2026: private selling is fully with Soldly). While it
 * is closed, the private seller pages, tab and choice stay hidden and no new seller orders are taken.
 *
 * HQ opens and closes it from the Private selling desk (Sprint 69.5); until HQ chooses, the server setting
 * (SOLDLY_HQ_PRIVATE_SALES) decides.
 */
class PrivateSelling
{
    public const SETTING = 'private_selling.open';

    public function __construct(private readonly Settings $settings) {}

    public function open(): bool
    {
        $set = $this->settings->get(self::SETTING);

        return is_bool($set) ? $set : (bool) config('soldly.hq_private_sales');
    }

    public function set(bool $open, User $by): void
    {
        $this->settings->set(self::SETTING, $open);
        app(AuditLogger::class)->log($open ? 'private_selling.opened' : 'private_selling.closed', null, [], ['open' => $open], $by);
    }

    /** What an agency or solo agent is told about private-sale packages (Sprint 69.4). */
    public static function agencyNote(): string
    {
        return 'Private selling is now run by '.Brand::name().'. Agencies and solo agents don’t sell private-sale packages, so we never compete with you. When a home owner who sells privately asks for help, verified agencies nearby are told. The first to accept and pay the lead fee gets the seller to itself, and the fee comes back if the seller can’t be reached.';
    }
}
