<?php

namespace App\Domain\Crm\Connectors;

use InvalidArgumentException;

/** The four CRMs, in the order they're built (decision 2). Tests swap in fakes. */
class CrmConnectors
{
    public const KEYS = ['vaultre', 'rex', 'agentbox', 'eagle'];

    /** @var array<string, CrmConnector> */
    private array $fakes = [];

    /** @var array<string, CrmConnector> one per CRM, so paging state lasts through a sync */
    private array $instances = [];

    public function for(string $crm): CrmConnector
    {
        if (isset($this->fakes[$crm])) {
            return $this->fakes[$crm];
        }

        return $this->instances[$crm] ??= match ($crm) {
            'vaultre' => app(VaultReConnector::class),
            'rex' => app(RexConnector::class),
            'agentbox' => app(AgentBoxConnector::class),
            'eagle' => app(EagleConnector::class),
            default => throw new InvalidArgumentException("Unknown CRM {$crm}."),
        };
    }

    /** @return list<CrmConnector> */
    public function all(): array
    {
        $out = [];
        foreach (self::KEYS as $key) {
            try {
                $out[] = $this->for($key);
            } catch (InvalidArgumentException) {
                // not built yet
            }
        }

        return $out;
    }

    public function fake(string $crm, CrmConnector $connector): void
    {
        $this->fakes[$crm] = $connector;
    }
}
