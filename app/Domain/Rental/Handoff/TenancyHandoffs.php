<?php

namespace App\Domain\Rental\Handoff;

use App\Domain\Rental\Models\RentalApplication;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Hands an approved tenancy to the agency's property management software (Sprint 17.4), so the
 * tenancy is managed where the agency already works. A tenancy summary (CSV) is always available
 * for any other system.
 */
class TenancyHandoffs
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, TenancyProvider> */
    public function providers(): array
    {
        $out = [];
        foreach (array_keys((array) config('tenancy.providers')) as $key) {
            $out[(string) $key] = app()->bound("tenancy.provider.{$key}") ? app("tenancy.provider.{$key}") : new HttpTenancyProvider((string) $key);
        }

        return $out;
    }

    /** @return list<array{key: string, name: string, available: bool}> */
    public function options(): array
    {
        return array_values(array_map(fn (TenancyProvider $p) => ['key' => $p->key(), 'name' => $p->name(), 'available' => $p->available()], $this->providers()));
    }

    public function send(RentalApplication $application, string $provider, User $by): TenancyHandoff
    {
        $p = $this->providers()[$provider] ?? null;
        abort_if($p === null, 404);
        abort_unless($application->status === 'approved' && $application->agency_id !== null, 422);
        $handoff = TenancyHandoff::query()->firstOrNew(['rental_application_id' => $application->id, 'provider' => $provider]);
        if ($handoff->exists && $handoff->status === 'sent') {
            return $handoff;
        }
        $handoff->fill(['agency_id' => $application->agency_id, 'requested_by' => $by->id, 'status' => 'queued'])->save();
        try {
            $id = $p->send($this->payload($application));
            $handoff->fill(['status' => 'sent', 'remote_id' => Str::limit($id, 120, ''), 'error' => null, 'sent_at' => now()])->save();
        } catch (RuntimeException $e) {
            $handoff->fill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500, '')])->save();
        }
        $this->audit->log('rental.handoff_'.$handoff->status, $application->listing, [], ['application' => $application->id, 'provider' => $provider], $by);

        return $handoff;
    }

    /**
     * What every provider gets: the property, the tenant(s) and the agreed terms.
     *
     * @return array{property: array<string, mixed>, tenant: array<string, mixed>, tenancy: array<string, mixed>}
     */
    public function payload(RentalApplication $application): array
    {
        $l = $application->listing;
        $s = $application->snapshot;
        $start = $application->move_in_on;

        return [
            'property' => [
                'reference' => $l?->public_id, 'unit' => $l?->unit_number, 'street_number' => $l?->street_number, 'street' => $l?->street_name,
                'suburb' => $l?->suburb_name, 'state' => $l?->state, 'postcode' => $l?->postcode,
            ],
            'tenant' => [
                'name' => $s['name'] ?? null, 'email' => $s['email'] ?? null, 'mobile' => $s['mobile'] ?? null,
                'occupants' => array_values(array_map(fn ($a) => is_array($a) ? ($a['name'] ?? null) : null, (array) ($s['adults'] ?? []))),
                'children' => (int) ($s['children'] ?? 0),
                'pets' => array_values(array_map(fn ($p) => is_array($p) ? trim(($p['type'] ?? '').' '.($p['details'] ?? '')) : null, (array) ($s['pets'] ?? []))),
                'id_verified' => $application->id_verified,
            ],
            'tenancy' => [
                'start_date' => $start?->toDateString(),
                'end_date' => $start !== null && $application->lease_months !== null ? $start->copy()->addMonths($application->lease_months)->subDay()->toDateString() : null,
                'rent_amount' => $application->rent_per_week, 'rent_period' => 'weekly', 'bond' => $l?->bond,
                'source' => Brand::name(), 'source_reference' => 'rental-application-'.$application->id,
            ],
        ];
    }

    /** The tenancy summary as CSV, for any other system. */
    public function csv(RentalApplication $application): string
    {
        $p = $this->payload($application);
        $rows = [['Field', 'Value']];
        foreach (['property' => 'Property', 'tenant' => 'Tenant', 'tenancy' => 'Tenancy'] as $group => $label) {
            foreach ($p[$group] as $k => $v) {
                $rows[] = [$label.' '.str_replace('_', ' ', (string) $k), is_array($v) ? implode('; ', array_filter($v)) : (is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v)];
            }
        }
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new RuntimeException('Could not make the summary.');
        }
        foreach ($rows as $row) {
            // Neutralise spreadsheet formulas in what renters typed.
            fputcsv($out, array_map(fn (string $c) => preg_match('/^[=+\-@]/', $c) === 1 ? "'".$c : $c, $row), ',', '"', '');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }
}
