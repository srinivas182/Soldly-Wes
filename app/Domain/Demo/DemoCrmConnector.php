<?php

namespace App\Domain\Demo;

use App\Domain\Crm\Connectors\FakeCrmConnector;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Demo\Models\DemoMessage;
use Illuminate\Support\Str;

/**
 * A sandbox CRM for the demo site (Sprint 14.6): accepts every change and shows it in
 * "Messages sent", so the CRM pages can be tried without a real VaultRE, Rex, AgentBox or Eagle.
 */
class DemoCrmConnector extends FakeCrmConnector
{
    private const NAMES = ['vaultre' => 'VaultRE', 'rex' => 'Rex', 'agentbox' => 'AgentBox', 'eagle' => 'MRI Eagle'];

    public function __construct(private readonly string $demoKey)
    {
        parent::__construct($demoKey);
    }

    public function label(): string
    {
        return (self::NAMES[$this->demoKey] ?? 'CRM').' (demo sandbox)';
    }

    public function save(CrmConnection $connection, string $type, ?string $remoteId, array $values): string
    {
        $id = parent::save($connection, $type, $remoteId ?? 'demo-'.Str::lower(Str::random(6)), $values);
        DemoMessage::query()->create(['kind' => 'crm', 'to' => $this->label(), 'subject' => ($remoteId === null ? 'New ' : 'Updated ').$type.' in '.$this->label(),
            'body' => implode("\n", array_map(fn ($k, $v) => $k.': '.(is_scalar($v) ? (string) $v : (string) json_encode($v)), array_keys($values), $values)), 'payload' => Demo::redact($values)]);

        return $id;
    }
}
