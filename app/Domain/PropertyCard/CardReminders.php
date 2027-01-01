<?php

namespace App\Domain\PropertyCard;

use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Domain\PropertyCard\Notifications\PropertyCardCheck;
use App\Domain\PropertyCard\Notifications\WarrantyEnding;

/** Once a year, and 30 days before a warranty ends (Sprint 72.7). Each is sent once. */
class CardReminders
{
    /** @return array{checks: int, warranties: int} */
    public function send(): array
    {
        if (! PropertyCards::on()) {
            return ['checks' => 0, 'warranties' => 0];
        }
        $checks = 0;
        $yearAgo = now()->subYear();
        $cards = PropertyCard::query()->with('owner')->where('updated_at', '<=', $yearAgo)
            ->where(fn ($q) => $q->whereNull('check_told_at')->orWhere('check_told_at', '<=', $yearAgo))->limit(500)->get();
        foreach ($cards as $card) {
            if ($card->owner === null) {
                continue;
            }
            $ending = array_values(PropertyCardThing::query()->where('property_card_id', $card->id)
                ->whereBetween('warranty_until', [now()->toDateString(), now()->addDays(60)->toDateString()])->orderBy('warranty_until')->get()->all());
            $card->owner->notify(new PropertyCardCheck($card, $ending));
            $card->timestamps = false;
            $card->forceFill(['check_told_at' => now()])->save();
            $checks++;
        }

        $warranties = 0;
        $things = PropertyCardThing::query()->with('card.owner')->whereNull('warranty_told_at')
            ->whereBetween('warranty_until', [now()->toDateString(), now()->addDays(30)->toDateString()])->limit(1000)->get();
        foreach ($things as $thing) {
            $card = $thing->card;
            if ($card === null || $card->owner === null) {
                continue;
            }
            $card->owner->notify(new WarrantyEnding($card, $thing));
            $thing->timestamps = false;
            $thing->forceFill(['warranty_told_at' => now()])->save();
            $warranties++;
        }

        return ['checks' => $checks, 'warranties' => $warranties];
    }
}
