<?php

namespace App\Domain\Listing\Review;

enum ReviewStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case ChangesRequested = 'changes_requested';
    case Withdrawn = 'withdrawn';

    /** What the seller sees. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for approval',
            self::Approved => 'Approved',
            self::ChangesRequested => 'Changes needed',
            self::Withdrawn => 'Withdrawn',
        };
    }
}
