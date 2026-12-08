<?php

namespace App\Domain\Valuation;

enum Confidence: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return ucfirst($this->value).' confidence';
    }
}
