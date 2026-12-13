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
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * VaultRE, now MRI Vault CRM (Sprint 14.1). REST v1.3 in Sydney. Every call carries SoldSolo's
 * integrator key (X-Api-Key) and the agency's own access token, whose scopes the agency chose.
 * Webhooks are signed with HMAC-SHA512 over "timestamp.body" using the integrator key.
 *
 * The key's allowance (10 a second, 10,000 a day) is shared by every agency, so VaultRE is
 * webhook-first: changes arrive as they happen, and SoldSolo only checks hourly as a safety net.
 * Field names follow VaultRE's published Swagger documents; they're checked against the live API
 * with a test agency before launch.
 */
class VaultReConnector implements CrmConnector
{
    private const PAGE = 100;

    public function key(): string
    {
        return 'vaultre';
    }

    public function label(): string
    {
        return 'VaultRE (MRI Vault CRM)';
    }

    public function available(): bool
    {
        return (string) config('crm.vaultre.api_key') !== '';
    }

    public function fields(): array
    {
        return [['key' => 'token', 'label' => 'Access token', 'help' => 'In VaultRE, open Integrations, find '.Brand::name().', tick what it may see and change, and copy the token it shows.', 'secret' => true]];
    }

    public function guide(): ?string
    {
        return null;
    }

    /** @return list<string> */
    public function types(): array
    {
        return ['contact', 'listing', 'note', 'task'];
    }

    public function pushesChanges(): bool
    {
        return true;
    }

    public function hourlyLimit(): int
    {
        return 400;
    }

    public function check(CrmConnection $connection): array
    {
        $account = $this->call($connection, 'GET', '/account');
        $scopes = $this->call($connection, 'GET', '/scopes');
        $granted = array_values(array_map('strval', (array) ($scopes['items'] ?? $scopes)));
        $needed = ['contacts' => 'contacts', 'properties' => 'properties'];
        $missing = [];
        foreach ($needed as $label => $word) {
            if (collect($granted)->filter(fn (string $s) => str_contains(strtolower($s), $word))->isEmpty()) {
                $missing[] = $label;
            }
        }

        return ['account' => (string) ($account['name'] ?? 'VaultRE account'), 'id' => isset($account['id']) ? (string) $account['id'] : null, 'scopes' => $granted, 'missing' => $missing];
    }

    public function users(CrmConnection $connection): array
    {
        $out = [];
        foreach ((array) ($this->call($connection, 'GET', '/account/users', ['pagesize' => 200])['items'] ?? []) as $u) {
            $out[] = ['id' => (string) $u['id'], 'name' => trim(($u['firstName'] ?? '').' '.($u['lastName'] ?? '')), 'email' => isset($u['email']) ? strtolower((string) $u['email']) : null];
        }

        return $out;
    }

    public function changes(CrmConnection $connection, string $type, ?string $since, int $page): array
    {
        $path = match ($type) {
            'contact' => '/contacts',
            'listing' => '/properties/residential/sale',
            'task' => '/tasks',
            default => null,
        };
        if ($path === null) {
            return ['records' => [], 'more' => false];
        }
        $query = ['page' => $page, 'pagesize' => self::PAGE] + ($since !== null ? ['modifiedSince' => $since] : []);
        $body = $this->call($connection, 'GET', $path, $query);
        $records = [];
        foreach ((array) ($body['items'] ?? []) as $item) {
            $records[] = match ($type) {
                'contact' => $this->contact((array) $item),
                'task' => $this->task((array) $item),
                default => $this->listing((array) $item),
            };
        }

        return ['records' => $records, 'more' => $page < (int) ($body['totalPages'] ?? 1)];
    }

    public function save(CrmConnection $connection, string $type, ?string $remoteId, array $values): string
    {
        [$path, $body] = match ($type) {
            'contact' => ['/contacts', $this->contactBody($values)],
            'listing' => ['/properties/residential/sale', $this->listingBody($values)],
            'task' => ['/tasks', array_filter(['title' => $values['title'] ?? null, 'dueDate' => $values['due_at'] ?? null, 'completed' => array_key_exists('done', $values) ? (bool) $values['done'] : null,
                'assignee' => isset($values['owner']) ? ['id' => (int) $values['owner']] : null,
                'contacts' => ($values['about_type'] ?? null) === 'contact' && isset($values['about']) ? [['id' => (int) $values['about']]] : null,
                'properties' => ($values['about_type'] ?? null) === 'listing' && isset($values['about']) ? [['id' => (int) $values['about']]] : null], fn ($v) => $v !== null)],
            'note' => [($values['about_type'] ?? 'contact') === 'listing' ? '/properties/'.$values['about'].'/notes' : '/contacts/'.$values['about'].'/notes', ['note' => (string) ($values['body'] ?? '')]],
            default => throw new CrmRejected('VaultRE doesn’t take this kind of record from '.Brand::name().'.'),
        };
        if ($type === 'note' || $remoteId === null) {
            $saved = $this->call($connection, 'POST', $path, $body);
        } else {
            $saved = $this->call($connection, 'PUT', $path.'/'.$remoteId, $body);
        }

        return (string) ($saved['id'] ?? $remoteId ?? '');
    }

    public function count(CrmConnection $connection, string $type): int
    {
        $path = $type === 'listing' ? '/properties/residential/sale' : '/contacts';

        return (int) ($this->call($connection, 'GET', $path, ['page' => 1, 'pagesize' => 1])['totalItems'] ?? 0);
    }

    public function webhook(CrmConnection $connection, Request $request): ?array
    {
        $header = (string) $request->header('X-VaultRE-Signature', '');
        if (preg_match('/t=(\d+),sha512=([a-f0-9]+)/i', $header, $m) !== 1) {
            return null;
        }
        $expected = hash_hmac('sha512', $m[1].'.'.$request->getContent(), (string) config('crm.vaultre.api_key'));
        if (! hash_equals($expected, strtolower($m[2])) || abs(now()->getTimestampMs() - (int) $m[1]) > 300_000) {
            return null;
        }
        $event = (string) $request->input('event', '');
        $deleted = str_ends_with($event, '.delete');
        $records = [];
        foreach ((array) $request->input('itemBodies', []) as $item) {
            $data = json_decode((string) ($item['data'] ?? ''), true);
            $model = strtolower((string) ($item['dataModel'] ?? ''));
            if (! is_array($data) || ! isset($data['id'])) {
                continue;
            }
            if ($model === 'contact') {
                $records[] = $deleted ? new CrmRecord('contact', (string) $data['id'], [], now(), true) : $this->contact($data);
            } elseif (str_contains($model, 'property') || str_contains($model, 'sale')) {
                $records[] = $deleted ? new CrmRecord('listing', (string) $data['id'], [], now(), true) : $this->listing($data);
            }
        }

        return $records;
    }

    /** @param  array<string, mixed>  $t */
    private function task(array $t): CrmRecord
    {
        [$aboutType, $about] = isset($t['contacts'][0]['id']) ? ['contact', (string) $t['contacts'][0]['id']] : (isset($t['properties'][0]['id']) ? ['listing', (string) $t['properties'][0]['id']] : [null, null]);

        return new CrmRecord('task', (string) $t['id'], [
            'title' => $t['title'] ?? null, 'due_at' => $t['dueDate'] ?? null, 'done' => (bool) ($t['completed'] ?? false),
            'owner' => isset($t['assignee']['id']) ? (string) $t['assignee']['id'] : null, 'about_type' => $aboutType, 'about' => $about,
        ], isset($t['modified']) ? Carbon::parse((string) $t['modified']) : null);
    }

    /** @param  array<string, mixed>  $c */
    private function contact(array $c): CrmRecord
    {
        $mobile = null;
        foreach ((array) ($c['phoneNumbers'] ?? []) as $p) {
            if (in_array(strtoupper((string) ($p['typeCode'] ?? '')), ['M', 'MOBILE'], true) || $mobile === null) {
                $mobile = Phone::normalise((string) ($p['number'] ?? ''));
            }
        }
        $types = array_map(fn ($t) => strtolower((string) (is_array($t) ? ($t['name'] ?? '') : $t)), (array) ($c['categories'] ?? []));

        return new CrmRecord('contact', (string) $c['id'], [
            'name' => trim(($c['firstName'] ?? '').' '.($c['lastName'] ?? '')) ?: null,
            'email' => isset($c['emails'][0]) ? strtolower((string) $c['emails'][0]) : null,
            'mobile' => $mobile,
            'kind' => in_array('vendor', $types, true) ? 'vendor' : 'buyer',
            'opted_out' => (bool) ($c['doNotContact'] ?? false),
            'owner' => isset($c['contactStaff'][0]['id']) ? (string) $c['contactStaff'][0]['id'] : null,
        ], isset($c['modified']) ? Carbon::parse((string) $c['modified']) : null);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function contactBody(array $values): array
    {
        $name = trim((string) ($values['name'] ?? ''));
        $first = str_contains($name, ' ') ? substr($name, 0, (int) strrpos($name, ' ')) : $name;
        $last = str_contains($name, ' ') ? substr($name, (int) strrpos($name, ' ') + 1) : '';

        return array_filter([
            'firstName' => array_key_exists('name', $values) ? $first : null,
            'lastName' => array_key_exists('name', $values) ? $last : null,
            'emails' => array_key_exists('email', $values) ? array_filter([$values['email']]) : null,
            'phoneNumbers' => array_key_exists('mobile', $values) ? ($values['mobile'] !== null ? [['number' => $values['mobile'], 'typeCode' => 'M']] : []) : null,
            'doNotContact' => array_key_exists('opted_out', $values) ? (bool) $values['opted_out'] : null,
            'contactStaff' => isset($values['owner']) ? [['id' => (int) $values['owner']]] : null,
        ], fn ($v) => $v !== null);
    }

    /** @param  array<string, mixed>  $p */
    private function listing(array $p): CrmRecord
    {
        $a = (array) ($p['address'] ?? []);
        $status = strtolower((string) (is_array($p['status'] ?? null) ? ($p['status']['name'] ?? '') : ($p['status'] ?? '')));

        return new CrmRecord('listing', (string) $p['id'], [
            'listing_type' => 'sale',
            'property_type' => strtolower((string) (is_array($p['type'] ?? null) ? ($p['type']['name'] ?? 'house') : ($p['type'] ?? 'house'))),
            'unit_number' => $a['unitNumber'] ?? null,
            'street_number' => $a['streetNumber'] ?? null,
            'street_name' => $a['street'] ?? null,
            'suburb_name' => $a['suburb']['name'] ?? null,
            'state' => isset($a['suburb']['state']['abbreviation']) ? strtoupper((string) $a['suburb']['state']['abbreviation']) : null,
            'postcode' => $a['suburb']['postcode'] ?? null,
            'headline' => $p['heading'] ?? null,
            'description' => $p['description'] ?? null,
            'price_min' => isset($p['searchPrice']) ? (int) $p['searchPrice'] : null,
            'price_display' => $p['displayPrice'] ?? null,
            'bedrooms' => isset($p['bed']) ? (int) $p['bed'] : null,
            'bathrooms' => isset($p['bath']) ? (int) $p['bath'] : null,
            'car_spaces' => (isset($p['garages']) || isset($p['carports'])) ? (int) ($p['garages'] ?? 0) + (int) ($p['carports'] ?? 0) : null,
            'land_area' => isset($p['landArea']['value']) ? (float) $p['landArea']['value'] : null,
            'status' => match (true) {
                str_contains($status, 'conditional'), str_contains($status, 'offer') => 'under_offer',
                str_contains($status, 'sold'), str_contains($status, 'settled') => 'sold',
                str_contains($status, 'withdrawn') => 'withdrawn',
                str_contains($status, 'listing'), str_contains($status, 'available') => 'active',
                default => 'draft',
            },
            'owner' => isset($p['contactStaff'][0]['id']) ? (string) $p['contactStaff'][0]['id'] : null,
        ], isset($p['modified']) ? Carbon::parse((string) $p['modified']) : null);
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    private function listingBody(array $v): array
    {
        return array_filter([
            'heading' => $v['headline'] ?? null,
            'description' => $v['description'] ?? null,
            'searchPrice' => $v['price_min'] ?? null,
            'displayPrice' => $v['price_display'] ?? null,
            'bed' => $v['bedrooms'] ?? null,
            'bath' => $v['bathrooms'] ?? null,
            'address' => array_key_exists('street_name', $v) ? array_filter(['unitNumber' => $v['unit_number'] ?? null, 'streetNumber' => $v['street_number'] ?? null, 'street' => $v['street_name'] ?? null,
                'suburb' => ['name' => $v['suburb_name'] ?? null, 'postcode' => $v['postcode'] ?? null, 'state' => ['abbreviation' => $v['state'] ?? null]]]) : null,
            'status' => isset($v['status']) ? ['active' => 'listing', 'under_offer' => 'conditional', 'sold' => 'sold', 'withdrawn' => 'withdrawn'][$v['status']] ?? 'appraisal' : null,
            'contactStaff' => isset($v['owner']) ? [['id' => (int) $v['owner']]] : null,
        ], fn ($x) => $x !== null);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws CrmUnavailable|CrmRejected
     */
    private function call(CrmConnection $connection, string $method, string $path, array $data = []): array
    {
        $key = 'crm:vaultre:daily';
        if (RateLimiter::tooManyAttempts($key, (int) config('crm.vaultre.daily_limit', 10000))) {
            throw new CrmUnavailable(Brand::name().' has used today’s VaultRE allowance. Syncing carries on after 10 am Sydney time.');
        }
        RateLimiter::hit($key, 86400);
        try {
            $request = Http::withHeaders(['X-Api-Key' => (string) config('crm.vaultre.api_key')])->withToken($connection->credential('token'))->acceptJson()->timeout(20);
            /** @var Response $response */
            $response = $method === 'GET' ? $request->get($this->url($path), $data) : $request->send($method, $this->url($path), ['json' => $data]);
        } catch (Throwable $e) {
            throw new CrmUnavailable('Couldn’t reach VaultRE: '.mb_substr($e->getMessage(), 0, 150));
        }
        if ($response->status() === 429 || $response->serverError()) {
            throw new CrmUnavailable('VaultRE is busy; trying again shortly.');
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw new CrmRejected('VaultRE didn’t accept the access token. In VaultRE, open Integrations › '.Brand::name().', make a new token and paste it here.');
        }
        if ($response->status() === 404) {
            throw new CrmRejected('VaultRE couldn’t find that record. It may have been deleted there.');
        }
        if ($response->clientError()) {
            $message = (string) ($response->json('message') ?? $response->json('msg') ?? 'check the details in '.Brand::name());
            throw new CrmRejected('VaultRE refused it: '.mb_substr($message, 0, 200));
        }

        return (array) ($response->json() ?? []);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('crm.vaultre.url'), '/').$path;
    }
}
