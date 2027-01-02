<?php

namespace App\Domain\PropertyCard;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "What is it worth today?" for an appliance on the Property Card (Sprint 76.2, minutes of 2 Jan 2027). From its photo,
 * its condition and the year it was bought (and the label's brand and model, and the price paid when the owner gave them),
 * the AI estimates today's second-hand value in Australian dollars, as a range with its reasons. It is always an estimate
 * the owner can change: never more than the price paid, rounded, and dated.
 */
final class ApplianceValuer
{
    public const CONDITIONS = ['Like new', 'Good', 'Fair', 'Worn', 'Not working'];

    private const RULES = <<<'TXT'
You estimate what a household appliance or fixture is worth today in Australia, second hand, in Australian dollars, for the
owner's private record of their home. Use what you can see in the photo (type, size, finish, visible wear), the brand and
model when given, the owner's stated condition and the year it was bought. Typical useful lives in Australia help: for
example dishwashers, washing machines and ovens about 10 to 12 years, fridges about 12 to 15, air conditioners about 12 to
15, hot water systems about 10 to 12. Give a realistic range a buyer of a used one might pay, not the replacement cost.
If you cannot tell what it is, say so in the reason and give a wide range. Never more than the price paid when it is given.

Reply with JSON only: {"low": number, "high": number, "reason": "at most 40 words: what it is, its age and condition, and why this range"}
TXT;

    public function __construct(private readonly AiClient $ai, private readonly CardFiles $files) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /**
     * Estimates and saves the value. A new photo, if given, is kept with the appliance.
     *
     * @throws ValidationException
     */
    public function estimate(PropertyCard $card, PropertyCardThing $thing, string $condition, ?string $photo = null): PropertyCardThing
    {
        if (! $this->ai->available()) {
            throw ValidationException::withMessages(['value' => 'Estimating a value isn\'t available right now. You can type what you think it is worth in the price box.']);
        }
        if ($photo !== null) {
            try {
                $file = $this->files->storePhoto($card, $photo, 'appliance');
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['photo' => $e->getMessage()]);
            }
            $thing->forceFill(['photo_file_id' => $file->id]);
        }
        $imageId = $thing->photo_file_id ?? $thing->pin_file_id;
        $content = [];
        if ($imageId !== null && ($image = $card->files()->whereKey($imageId)->first()) !== null) {
            $content[] = ['type' => 'image', 'media_type' => 'image/jpeg', 'data' => base64_encode($this->files->read($image, 'large'))];
        }
        $paid = is_numeric($thing->price) ? (float) $thing->price : null;
        $facts = array_filter([
            'what' => $thing->name, 'brand' => $thing->brand, 'model' => $thing->model, 'power' => $thing->power,
            'bought' => $thing->bought_on?->format('F Y'), 'years_old' => $thing->bought_on !== null ? round($thing->bought_on->diffInMonths(now()) / 12, 1) : null,
            'price_paid_aud' => $paid, 'condition' => $condition, 'today' => now()->format('F Y'),
        ], fn ($v) => $v !== null && $v !== '');
        $content[] = ['type' => 'text', 'text' => ($content === [] ? "No photo.\n" : '')."Appliance (JSON):\n".json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];

        try {
            $json = $this->ai->complete((string) config('ai.models.checker'), self::RULES, $content, 400)->json();
        } catch (AiException $e) {
            throw ValidationException::withMessages(['value' => $e->getMessage()]);
        }
        if (! is_numeric($json['low'] ?? null) || ! is_numeric($json['high'] ?? null)) {
            throw ValidationException::withMessages(['value' => 'The AI could not estimate a value. Please try again, or add a photo of it.']);
        }
        [$low, $high] = [max(0.0, (float) $json['low']), max(0.0, (float) $json['high'])];
        if ($high < $low) {
            [$low, $high] = [$high, $low];
        }
        if ($paid !== null && $paid > 0) { // never worth more than it cost
            $high = min($high, $paid);
            $low = min($low, $high);
        }
        $round = fn (float $v): int => $v >= 100 ? (int) (round($v / 10) * 10) : (int) round($v);
        [$low, $high] = [$round($low), $round($high)];
        if ($paid !== null && $paid > 0 && $high > $paid) { // rounding never lifts it above the price paid
            $high = (int) floor($paid);
            $low = min($low, $high);
        }

        $thing->forceFill([
            'condition' => $condition,
            'value_low' => (string) $low,
            'value_high' => (string) $high,
            'value_reason' => Str::limit(Str::squish(strip_tags((string) ($json['reason'] ?? ''))), 300, ''),
            'valued_at' => now(),
        ])->save();

        return $thing;
    }
}
