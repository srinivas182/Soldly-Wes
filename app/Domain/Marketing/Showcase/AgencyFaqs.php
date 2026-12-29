<?php

namespace App\Domain\Marketing\Showcase;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Partners\PartnerSettings;

/**
 * The agency questions from config/content.php with today's numbers filled in (Sprint 65.1): the Starter
 * per-agent price, the agency fee, a solo agent's total, the trial length and the referral rate all come from
 * Admin, so the answers never go out of date. A question whose number can't be worked out is left out.
 */
class AgencyFaqs
{
    public function __construct(private readonly PartnerSettings $partners) {}

    /** @return list<array{question: string, answer: string}> */
    public function all(): array
    {
        $values = $this->values();
        $out = [];
        foreach ((array) config('content.faqs.agency', []) as $faq) {
            $answer = (string) ($faq['answer'] ?? '');
            $missing = false;
            $answer = (string) preg_replace_callback('/:([a-z_]+)/', function (array $m) use ($values, &$missing) {
                if (! array_key_exists($m[1], $values)) {
                    return $m[0];
                }
                if ($values[$m[1]] === null) {
                    $missing = true;
                }

                return (string) $values[$m[1]];
            }, $answer);
            if (! $missing) {
                $out[] = ['question' => (string) ($faq['question'] ?? ''), 'answer' => $answer];
            }
        }

        return $out;
    }

    /** @return array<string, string|null> */
    private function values(): array
    {
        $plans = AgencyPlan::query()->forAgencies()->active()->ordered()->get()->reject(fn (AgencyPlan $p) => $p->price_on_application);
        $starter = $plans->firstWhere('slug', 'starter') ?? $plans->first();
        $perAgent = $starter !== null && (int) $starter->extra_agent_monthly_cents > 0;
        $trial = $plans->min('trial_days');

        return [
            'agent_from' => $perAgent ? self::money((int) $starter->extra_agent_monthly_cents) : null,
            'agency_fee' => $perAgent ? self::money((int) $starter->monthly_price_cents) : null,
            'solo_total' => $perAgent ? self::money((int) $starter->monthly_price_cents + (int) $starter->extra_agent_monthly_cents) : null,
            // Sprint 69.4: the cheapest plan for an agent trading on their own.
            'solo_from' => ($solo = AgencyPlan::query()->forSolo()->purchasable()->min('monthly_price_cents')) !== null ? self::money((int) $solo) : null,
            'trial_days' => is_numeric($trial) ? (string) (int) $trial : '14',
            'referral_rate' => self::number($this->partners->all()['rates']['agency']),
        ];
    }

    private static function money(int $cents): string
    {
        return '$'.($cents % 100 === 0 ? number_format($cents / 100) : number_format($cents / 100, 2));
    }

    private static function number(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
