<?php

namespace App\Domain\PropertyCard\Jobs;

use App\Domain\PropertyCard\CardToSre;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sprint 72.9: the card and up to 60 photos to SRE, in the background; the owner's page waits for it. */
class SendCardToSre implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong, SerializesModels;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public readonly string $cardId)
    {
        $this->runLong();
    }

    public function handle(CardToSre $sre): void
    {
        $card = PropertyCard::query()->find($this->cardId);
        if ($card === null || $card->owner_id === null || $card->sre_status !== 'sending') {
            return;
        }
        $sre->send($card);
    }

    public function failed(): void
    {
        PropertyCard::query()->whereKey($this->cardId)->where('sre_status', 'sending')->update(['sre_status' => 'failed', 'sre_problem' => 'closed']);
    }
}
