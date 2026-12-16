<?php

namespace App\Domain\Marketing;

/**
 * Sprint 15C.5: three ready-made packages, one per service level, for an agency to copy and change.
 * They start hidden so nothing reaches sellers until the agency has checked the price.
 */
final class PackageStarters
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'diy' => [
                'name' => 'List it yourself', 'summary' => 'We list and market your home; you show buyers through and talk to them.',
                'price_cents' => 99500, 'billing_note' => 'Until sold', 'features' => ['Your listing written and checked by us', 'Signboard'],
                'channels' => ['sre', 'website', 'rea', 'domain'], 'service_level' => 'diy', 'agent_jobs' => null,
            ],
            'assisted' => [
                'name' => 'Helping hand', 'summary' => 'You stay in charge; your agent does the parts that matter most.',
                'price_cents' => 249500, 'billing_note' => 'Until sold', 'features' => ['Signboard'],
                'channels' => ['sre', 'website', 'rea', 'domain'], 'service_level' => 'assisted',
                'agent_jobs' => ['appraisal', 'photos', 'copy', 'open_homes', 'negotiate'],
            ],
            'full' => [
                'name' => 'Full service', 'summary' => 'Your agent sells it for you, from the appraisal to settlement.',
                'price_cents' => 395000, 'billing_note' => 'Until sold', 'features' => ['Signboard'],
                'channels' => ['sre', 'website', 'rea', 'domain'], 'service_level' => 'full', 'agent_jobs' => null,
                'success_fee_kind' => 'percent', 'success_fee_percent' => 1.0,
            ],
        ];
    }
}
