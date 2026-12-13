<?php

namespace App\Domain\Copilot;

use App\Support\Brand;

/**
 * The copilot's guard rails (Sprint 14.5):
 * - questions about contracts, cooling-off, tax or finance get the state's compliance guidance and
 *   a pointer to a conveyancer or adviser, never the model's own advice;
 * - dollar figures must come from the records the copilot was given. Any other figure is replaced
 *   with a prompt to check the record, so a model can't invent or "round" a price (underquoting).
 */
final class Guard
{
    private const ADVICE = '/\b(cooling[- ]off|contract of sale|section 32|vendor statement|form 6|stamp duty|capital gains|cgt|tax(es)?|deposit bond|loan|mortgage|pre-?approval|interest rate|legal(ly)?|lawyer|conveyanc\w*|settlement adjustments?|is it legal|can (they|i|we) (sue|cancel|withdraw))\b/i';

    public static function needsAdviser(string $question): bool
    {
        return preg_match(self::ADVICE, $question) === 1;
    }

    public static function adviserAnswer(): string
    {
        return 'That’s a question for a conveyancer, solicitor or financial adviser, so I won’t answer it myself. '
            .'The rules for the listing’s state are on its Legal page in '.Brand::name().' (cooling-off, disclosure documents and deposits), and the buyer’s or seller’s conveyancer can advise on their situation.';
    }

    /**
     * Replaces dollar figures that aren't in the records with a prompt to check.
     *
     * @param  list<int|float>  $allowed  amounts (dollars) present in the records given
     * @return array{0: string, 1: int} the text, and how many figures were replaced
     */
    public static function figures(string $text, array $allowed): array
    {
        $ok = array_map(fn ($n) => (int) round((float) $n), $allowed);
        $replaced = 0;
        $out = (string) preg_replace_callback('/\$\s?(\d[\d,]*(?:\.\d+)?)\s?(k|m|million)?/i', function (array $m) use ($ok, &$replaced): string {
            $n = (float) str_replace(',', '', $m[1]);
            $n *= match (strtolower($m[2] ?? '')) {
                'k' => 1000, 'm', 'million' => 1_000_000, default => 1,
            };
            if (in_array((int) round($n), $ok, true)) {
                return $m[0];
            }
            $replaced++;

            return '[check the figure in '.Brand::name().']';
        }, $text);

        return [$out, $replaced];
    }
}
