<?php

namespace App\Domain\Buyer\Matching;

/** A listing's score against one saved search (0 to 100), with the reasons in plain words. */
final class MatchResult
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(public readonly int $score, public readonly array $reasons) {}

    /** "Strong match", "Good match" or "Partial match", for buyers and demand counts. */
    public function strength(): string
    {
        return $this->score >= 70 ? 'strong' : ($this->score >= 50 ? 'good' : 'partial');
    }
}
