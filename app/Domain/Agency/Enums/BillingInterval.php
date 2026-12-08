<?php

namespace App\Domain\Agency\Enums;

enum BillingInterval: string
{
    case Month = 'month';
    case Year = 'year';

    public function label(): string
    {
        return $this === self::Month ? 'Monthly' : 'Yearly';
    }
}
