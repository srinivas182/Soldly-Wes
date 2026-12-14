<?php

namespace App\Domain\Identity;

/**
 * The back-office areas a person can work in.
 */
enum Area: string
{
    case Admin = 'admin';
    case Agency = 'agency';
    case Agent = 'agent';
    case Seller = 'seller';
    case Buyer = 'buyer';
    case Designer = 'designer';
    case Partner = 'partner';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Platform admin',
            self::Agency => 'Agency',
            self::Agent => 'Agent',
            self::Seller => 'My sale',
            self::Buyer => 'My home search',
            self::Designer => 'Template designer',
            self::Partner => 'Referral partner',
        };
    }

    public function path(): string
    {
        return '/'.$this->value;
    }
}
