<?php

namespace App\Domain\Billing\Invoices;

use App\Domain\Agency\Models\Agency;

/**
 * Who issues an invoice: the agency for its storefront's sales, otherwise SoldSolo's operating
 * company. Tax invoices need the issuer's name and ABN (ATO).
 */
final readonly class Issuer
{
    public function __construct(
        public string $key,
        public string $name,
        public ?string $abn,
        public bool $gstRegistered,
        public ?string $email,
        public ?int $agencyId = null,
    ) {}

    public static function for(?Agency $agency): self
    {
        if ($agency !== null) {
            return new self(
                key: 'agency:'.$agency->id,
                name: $agency->legal_name ?: $agency->name,
                abn: $agency->abn,
                gstRegistered: (bool) $agency->getAttribute('gst_registered'),
                email: $agency->email,
                agencyId: $agency->id,
            );
        }

        $abn = config('soldly.legal.abn');

        return new self(
            key: 'soldly',
            name: (string) config('soldly.legal.entity_name'),
            abn: is_string($abn) && $abn !== '' ? $abn : null,
            gstRegistered: (bool) config('soldly.legal.gst_registered'),
            email: (string) config('soldly.contact.support_email'),
        );
    }

    /** Prefix for invoice numbers, so each issuer has its own sequence. */
    public function prefix(): string
    {
        return $this->agencyId !== null ? 'A'.$this->agencyId.'-' : 'SOL-';
    }
}
