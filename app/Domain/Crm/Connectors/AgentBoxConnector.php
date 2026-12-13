<?php

namespace App\Domain\Crm\Connectors;

use App\Domain\Contact\Phone;
use App\Domain\Crm\CrmRecord;
use App\Domain\Crm\Models\CrmConnection;
use App\Support\Brand;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * AgentBox, now Reapit Sales (Sprint 14.2). REST at api.agentboxcrm.com.au (`version=2`), with an
 * API key, client ID and office ID that Reapit support issues to each office after approving
 * SoldSolo's integrator application. AgentBox has no webhooks for integrators, so SoldSolo asks for
 * changes every 5 minutes. Field names follow the formats other integrators publish; they're checked
 * against the live API with a test office before launch.
 */
class AgentBoxConnector implements CrmConnector
{
    private const PAGE = 100;

    private const PATHS = ['contact' => 'contacts', 'listing' => 'listings', 'note' => 'notes'];

    public function key(): string
    {
        return 'agentbox';
    }

    public function label(): string
    {
        return 'AgentBox (Reapit Sales)';
    }

    public function available(): bool
    {
        return (bool) config('crm.agentbox.enabled', false);
    }

    public function fields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'Client ID', 'help' => 'Reapit support sends this for your office.', 'secret' => false],
            ['key' => 'api_key', 'label' => 'API key', 'help' => 'Kept encrypted and never shown again.', 'secret' => true],
            ['key' => 'office_id', 'label' => 'Office ID', 'help' => 'One per office; connect each office separately.', 'secret' => false],
        ];
    }

    public function guide(): ?string
    {
        return "To: support@reapit.com.au\nSubject: API access for ".Brand::name()."\n\nHi Reapit Sales support,\n\nPlease issue API credentials for our office so ".Brand::name()." can sync with our CRM. We'd like contacts, listings and notes, read and write.\n\nAgency: [your agency name]\nOffice: [office name and suburb]\nIntegrator: ".Brand::name()." (Mayura Consultancy Services)\n\nPlease send the API Key, Client ID and Office ID.\n\nThanks,\n[your name]";
    }

    /** @return list<string> */
    public function types(): array
    {
        return ['contact', 'listing', 'note'];
    }

    public function pushesChanges(): bool
    {
        return false;
    }

    public function hourlyLimit(): int
    {
        return 1000;
    }

    public function check(CrmConnection $connection): array
    {
        $office = (array) ($this->call($connection, 'GET', 'offices/'.$connection->credential('office_id'))['office'] ?? []);

        return ['account' => (string) ($office['name'] ?? 'AgentBox office'), 'id' => $connection->credential('office_id'), 'scopes' => ['contacts', 'listings'], 'missing' => []];
    }

    public function users(CrmConnection $connection): array
    {
        $out = [];
        foreach ((array) ($this->call($connection, 'GET', 'staff', ['limit' => 200, 'filter[officeId]' => $connection->credential('office_id')])['staffMembers'] ?? []) as $s) {
            $s = (array) $s;
            $out[] = ['id' => (string) ($s['id'] ?? ''), 'name' => trim(($s['firstName'] ?? '').' '.($s['lastName'] ?? '')), 'email' => isset($s['email']) ? strtolower((string) $s['email']) : null];
        }

        return $out;
    }

    public function changes(CrmConnection $connection, string $type, ?string $since, int $page): array
    {
        $path = self::PATHS[$type] ?? null;
        if ($path === null || $type === 'note') {
            return ['records' => [], 'more' => false];
        }
        $query = ['page' => $page, 'limit' => self::PAGE, 'filter[officeId]' => $connection->credential('office_id')]
            + ($since !== null ? ['filter[modifiedAfter]' => Carbon::parse($since)->timezone('Australia/Sydney')->format('Y-m-d H:i:s')] : []);
        $body = $this->call($connection, 'GET', $path, $query);
        $rows = (array) ($body[$type === 'contact' ? 'contacts' : 'listings'] ?? []);

        return ['records' => array_values(array_map(fn ($row) => $this->record($type, (array) $row), $rows)), 'more' => $page < (int) ($body['last'] ?? 1)];
    }

    public function save(CrmConnection $connection, string $type, ?string $remoteId, array $values): string
    {
        $path = self::PATHS[$type] ?? throw new CrmRejected('AgentBox doesn’t take this kind of record from '.Brand::name().'.');
        if ($type === 'note') {
            $about = ($values['about_type'] ?? 'contact') === 'listing' ? 'listing' : 'contact';
            $body = ['note' => ['body' => (string) ($values['body'] ?? ''), 'type' => 'Note', 'attached'.ucfirst($about) => ['id' => $values['about'] ?? null]]];
        } else {
            $key = $type === 'contact' ? 'contact' : 'listing';
            $body = [$key => $type === 'contact' ? $this->contactData($values) : $this->listingData($values)];
        }
        $saved = $remoteId === null || $type === 'note'
            ? $this->call($connection, 'POST', $path, [], $body)
            : $this->call($connection, 'PUT', $path.'/'.$remoteId, [], $body);
        $record = (array) ($saved[$type] ?? $saved);

        return (string) ($record['id'] ?? $remoteId ?? '');
    }

    public function count(CrmConnection $connection, string $type): int
    {
        return (int) ($this->call($connection, 'GET', self::PATHS[$type] ?? 'contacts', ['limit' => 1, 'filter[officeId]' => $connection->credential('office_id')])['items'] ?? 0);
    }

    public function webhook(CrmConnection $connection, Request $request): ?array
    {
        return null; // AgentBox doesn't send webhooks to integrators
    }

    /** @param  array<string, mixed>  $row */
    private function record(string $type, array $row): CrmRecord
    {
        $updated = isset($row['lastModified']) ? Carbon::parse((string) $row['lastModified'], 'Australia/Sydney') : null;
        if ($type === 'contact') {
            return new CrmRecord('contact', (string) $row['id'], [
                'name' => trim(($row['firstName'] ?? '').' '.($row['lastName'] ?? '')) ?: null,
                'email' => isset($row['email']) && $row['email'] !== '' ? strtolower((string) $row['email']) : null,
                'mobile' => Phone::normalise(is_string($row['mobile'] ?? null) ? $row['mobile'] : null),
                'kind' => in_array('Vendor', (array) ($row['contactClasses'] ?? []), true) ? 'vendor' : 'buyer',
                'opted_out' => (bool) ($row['unsubscribed'] ?? false),
                'owner' => isset($row['ownerStaffMember']['id']) ? (string) $row['ownerStaffMember']['id'] : null,
            ], $updated);
        }
        $a = (array) ($row['property']['address'] ?? []);

        return new CrmRecord('listing', (string) $row['id'], [
            'listing_type' => strtolower((string) ($row['type'] ?? 'sale')) === 'lease' ? 'rental' : 'sale',
            'property_type' => strtolower((string) ($row['property']['type'] ?? 'house')),
            'unit_number' => $a['unitNum'] ?? null, 'street_number' => $a['streetNum'] ?? null, 'street_name' => $a['streetName'] ?? null,
            'suburb_name' => $a['suburb'] ?? null, 'state' => isset($a['state']) ? strtoupper((string) $a['state']) : null, 'postcode' => $a['postcode'] ?? null,
            'headline' => $row['mainHeadline'] ?? null, 'description' => $row['mainDescription'] ?? null,
            'price_min' => isset($row['searchPrice']) ? (int) $row['searchPrice'] : null, 'price_display' => $row['displayPrice'] ?? null,
            'bedrooms' => isset($row['property']['bedrooms']) ? (int) $row['property']['bedrooms'] : null, 'bathrooms' => isset($row['property']['bathrooms']) ? (int) $row['property']['bathrooms'] : null,
            'car_spaces' => isset($row['property']['totalParking']) ? (int) $row['property']['totalParking'] : null,
            'land_area' => isset($row['property']['landArea']['value']) ? (float) $row['property']['landArea']['value'] : null,
            'status' => match (strtolower((string) ($row['status'] ?? ''))) {
                'available' => 'active', 'under offer', 'conditional' => 'under_offer', 'sold', 'settled' => 'sold', 'withdrawn' => 'withdrawn', 'off market' => 'off_market', default => 'draft',
            },
            'owner' => isset($row['listingAgents'][0]['id']) ? (string) $row['listingAgents'][0]['id'] : null,
        ], $updated);
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    private function contactData(array $v): array
    {
        $name = trim((string) ($v['name'] ?? ''));
        $split = strrpos($name, ' ');

        return array_filter([
            'firstName' => array_key_exists('name', $v) ? ($split !== false ? substr($name, 0, $split) : $name) : null,
            'lastName' => array_key_exists('name', $v) ? ($split !== false ? substr($name, $split + 1) : '') : null,
            'email' => $v['email'] ?? null,
            'mobile' => $v['mobile'] ?? null,
            'unsubscribed' => array_key_exists('opted_out', $v) ? (bool) $v['opted_out'] : null,
            'ownerStaffMember' => isset($v['owner']) ? ['id' => $v['owner']] : null,
        ], fn ($x) => $x !== null);
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    private function listingData(array $v): array
    {
        return array_filter([
            'mainHeadline' => $v['headline'] ?? null,
            'mainDescription' => $v['description'] ?? null,
            'searchPrice' => $v['price_min'] ?? null,
            'displayPrice' => $v['price_display'] ?? null,
            'property' => array_filter(['bedrooms' => $v['bedrooms'] ?? null, 'bathrooms' => $v['bathrooms'] ?? null, 'totalParking' => $v['car_spaces'] ?? null,
                'address' => array_key_exists('street_name', $v) ? array_filter(['unitNum' => $v['unit_number'] ?? null, 'streetNum' => $v['street_number'] ?? null, 'streetName' => $v['street_name'] ?? null,
                    'suburb' => $v['suburb_name'] ?? null, 'state' => $v['state'] ?? null, 'postcode' => $v['postcode'] ?? null]) : null]) ?: null,
            'status' => isset($v['status']) ? (['active' => 'Available', 'under_offer' => 'Under Offer', 'sold' => 'Sold', 'withdrawn' => 'Withdrawn', 'off_market' => 'Off Market'][$v['status']] ?? null) : null,
            'listingAgents' => isset($v['owner']) ? [['id' => $v['owner']]] : null,
        ], fn ($x) => $x !== null);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws CrmUnavailable|CrmRejected
     */
    private function call(CrmConnection $connection, string $method, string $path, array $query = [], array $body = []): array
    {
        try {
            $request = Http::withHeaders(['X-Client-ID' => $connection->credential('client_id'), 'X-API-Key' => $connection->credential('api_key')])->acceptJson()->timeout(20);
            $url = rtrim((string) config('crm.agentbox.url'), '/').'/'.$path.'?'.http_build_query(['version' => 2] + $query);
            /** @var Response $response */
            $response = $method === 'GET' ? $request->get($url) : $request->send($method, $url, ['json' => $body]);
        } catch (Throwable $e) {
            throw new CrmUnavailable('Couldn’t reach AgentBox: '.mb_substr($e->getMessage(), 0, 150));
        }
        if ($response->status() === 429 || $response->serverError()) {
            throw new CrmUnavailable('AgentBox is busy; trying again shortly.');
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw new CrmRejected('AgentBox didn’t accept the API key and client ID. Check them with Reapit support.');
        }
        if ($response->clientError()) {
            $message = (string) ($response->json('response.errors.0.detail') ?? $response->json('error') ?? 'check the details in '.Brand::name());
            throw new CrmRejected('AgentBox refused it: '.mb_substr($message, 0, 200));
        }

        return (array) ($response->json('response') ?? $response->json() ?? []);
    }
}
