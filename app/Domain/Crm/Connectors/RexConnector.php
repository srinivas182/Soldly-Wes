<?php

namespace App\Domain\Crm\Connectors;

use App\Domain\Contact\Phone;
use App\Domain\Crm\CrmRecord;
use App\Domain\Crm\Models\CrmConnection;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Rex (Sprint 14.2). Rex's API is a set of services and methods (`/v1/rex/{service}/{method}`)
 * called with a session token from `authentication/login`, signed in as a Rex user the agency
 * creates for SoldSolo. Rex allows 3,600 calls an hour per agency.
 *
 * Rex's webhooks are added for the agency when it connects: Rex calls this connection's own
 * address with a private key in it, naming the record that changed, and SoldSolo reads that record.
 * The Rex API is a paid add-on for agencies (Custom Integrations), which the connect screen says.
 */
class RexConnector implements CrmConnector
{
    private const PAGE = 100;

    private const SERVICES = ['contact' => 'contacts', 'listing' => 'listings', 'deal' => 'appraisals', 'note' => 'notes', 'task' => 'reminders'];

    public function key(): string
    {
        return 'rex';
    }

    public function label(): string
    {
        return 'Rex';
    }

    public function available(): bool
    {
        return (bool) config('crm.rex.enabled', false);
    }

    public function fields(): array
    {
        return [
            ['key' => 'email', 'label' => 'Rex sign-in email', 'help' => 'Create a Rex user called “'.Brand::name().'” with access to contacts, listings and appraisals, and enter its sign-in here.', 'secret' => false],
            ['key' => 'password', 'label' => 'Rex password', 'help' => 'Kept encrypted and never shown again. Change it in Rex at any time; '.Brand::name().' asks you to enter the new one.', 'secret' => true],
        ];
    }

    public function guide(): ?string
    {
        return null;
    }

    /** @return list<string> */
    public function types(): array
    {
        return ['contact', 'listing', 'deal', 'note', 'task'];
    }

    public function pushesChanges(): bool
    {
        return true;
    }

    public function hourlyLimit(): int
    {
        return 3600;
    }

    public function check(CrmConnection $connection): array
    {
        $this->login($connection);
        $account = (array) ($this->call($connection, 'user-profile', 'get-all-accounts')[0] ?? []);
        $this->webhooks($connection);

        return ['account' => (string) ($account['name'] ?? 'Rex account'), 'id' => isset($account['account_id']) ? (string) $account['account_id'] : null, 'scopes' => ['contacts', 'listings', 'appraisals'], 'missing' => []];
    }

    public function users(CrmConnection $connection): array
    {
        $out = [];
        foreach ((array) ($this->call($connection, 'account-users', 'search', ['limit' => 200])['rows'] ?? []) as $u) {
            $u = (array) $u;
            $out[] = ['id' => (string) ($u['_id'] ?? $u['id'] ?? ''), 'name' => (string) ($u['name'] ?? trim(($u['first_name'] ?? '').' '.($u['last_name'] ?? ''))), 'email' => isset($u['email']) ? strtolower((string) $u['email']) : null];
        }

        return $out;
    }

    public function changes(CrmConnection $connection, string $type, ?string $since, int $page): array
    {
        $service = self::SERVICES[$type] ?? null;
        if ($service === null || $type === 'note') {
            return ['records' => [], 'more' => false];
        }
        $criteria = $since !== null ? [['name' => 'system_modtime', 'type' => '>', 'value' => Carbon::parse($since)->getTimestamp()]] : [];
        $result = $this->call($connection, $service, 'search', ['criteria' => $criteria, 'limit' => self::PAGE, 'offset' => ($page - 1) * self::PAGE, 'order_by' => ['system_modtime' => 'asc']]);
        $records = array_map(fn ($row) => $this->record($type, (array) $row), (array) ($result['rows'] ?? []));

        return ['records' => array_values($records), 'more' => $page * self::PAGE < (int) ($result['total'] ?? 0)];
    }

    public function save(CrmConnection $connection, string $type, ?string $remoteId, array $values): string
    {
        $service = self::SERVICES[$type] ?? throw new CrmRejected('Rex doesn’t take this kind of record from '.Brand::name().'.');
        $data = match ($type) {
            'contact' => $this->contactData($values),
            'listing' => $this->listingData($values),
            'task' => array_filter(['details' => $values['title'] ?? null, 'remind_date' => isset($values['due_at']) ? Carbon::parse((string) $values['due_at'])->timezone('Australia/Sydney')->toDateString() : null,
                'completed' => array_key_exists('done', $values) ? (bool) $values['done'] : null, 'assignee_id' => $values['owner'] ?? null,
                'related' => isset($values['about']) ? [($values['about_type'] ?? 'contact') === 'listing' ? 'listing_id' : (($values['about_type'] ?? '') === 'deal' ? 'appraisal_id' : 'contact_id') => $values['about']] : null], fn ($v) => $v !== null),
            'deal' => array_filter(['contact_id' => $values['contact'] ?? null, 'property_address' => $values['address'] ?? null, 'appraisal_status' => $values['stage'] ?? null,
                'price_estimate' => $values['expected_price'] ?? null, 'agent_id' => $values['owner'] ?? null], fn ($v) => $v !== null),
            default => ['note' => (string) ($values['body'] ?? ''), 'related' => [($values['about_type'] ?? 'contact') === 'listing' ? 'listing_id' : (($values['about_type'] ?? '') === 'deal' ? 'appraisal_id' : 'contact_id') => $values['about'] ?? null]],
        };
        $result = $remoteId === null || $type === 'note'
            ? $this->call($connection, $service, 'create', ['data' => $data, 'return_id' => true])
            : $this->call($connection, $service, 'update', ['data' => ['_id' => $remoteId] + $data]);

        return (string) (is_scalar($result) ? $result : ($result['_id'] ?? $remoteId ?? ''));
    }

    public function count(CrmConnection $connection, string $type): int
    {
        return (int) ($this->call($connection, self::SERVICES[$type] ?? 'contacts', 'search', ['criteria' => [], 'limit' => 1])['total'] ?? 0);
    }

    public function webhook(CrmConnection $connection, Request $request): ?array
    {
        if (! hash_equals((string) $connection->webhook_secret, (string) $request->query('key', ''))) {
            return null;
        }
        $type = array_search(Str::before((string) $request->input('service', $request->input('event', '')), '.'), self::SERVICES, true);
        $id = (string) ($request->input('record_id') ?? $request->input('id') ?? $request->input('_id') ?? '');
        if ($type === false || $id === '' || $type === 'note') {
            return [];
        }
        if (str_contains((string) $request->input('event', ''), 'delete')) {
            return [new CrmRecord($type, $id, [], now(), true)];
        }
        $row = $this->call($connection, self::SERVICES[$type], 'read', ['id' => $id]);

        return [$this->record($type, (array) $row)];
    }

    /** Adds Rex webhooks for contacts, listings and appraisals, pointing at this connection's address. */
    private function webhooks(CrmConnection $connection): void
    {
        $connection->webhook_secret ??= Str::random(40);
        $url = url("/crm/webhooks/rex/{$connection->uuid}").'?key='.$connection->webhook_secret;
        foreach (['contacts', 'listings', 'appraisals'] as $service) {
            try {
                $this->call($connection, 'webhooks', 'create', ['data' => ['url' => $url, 'service' => $service, 'events' => ['create', 'update', 'delete']]]);
            } catch (CrmRejected) {
                // Without webhooks SoldSolo checks every 5 minutes instead.
            }
        }
    }

    /** @param  array<string, mixed>  $row */
    private function record(string $type, array $row): CrmRecord
    {
        $id = (string) ($row['_id'] ?? $row['id'] ?? '');
        $updated = isset($row['system_modtime']) ? Carbon::createFromTimestamp((int) $row['system_modtime']) : null;
        if ($type === 'contact') {
            $emails = (array) ($row['related']['contact_emails'] ?? []);
            $phones = (array) ($row['related']['contact_phones'] ?? []);
            $mobile = collect($phones)->first(fn ($p) => str_contains(strtolower((string) ($p['phone_type']['id'] ?? $p['phone_type'] ?? '')), 'mobile')) ?? ($phones[0] ?? null);

            return new CrmRecord('contact', $id, [
                'name' => (string) ($row['name'] ?? trim(($row['first_name'] ?? '').' '.($row['last_name'] ?? ''))) ?: null,
                'email' => isset($emails[0]['email_address']) ? strtolower((string) $emails[0]['email_address']) : null,
                'mobile' => is_array($mobile) ? Phone::normalise((string) ($mobile['phone_number'] ?? '')) : null,
                'kind' => str_contains(strtolower((string) ($row['type'] ?? '')), 'vendor') ? 'vendor' : 'buyer',
                'opted_out' => (bool) ($row['marketing_unsubscribed'] ?? $row['do_not_contact'] ?? false),
                'owner' => isset($row['agent_id']) ? (string) $row['agent_id'] : null,
            ], $updated);
        }
        if ($type === 'listing') {
            $a = (array) ($row['property']['address'] ?? $row['address'] ?? []);
            $state = strtolower((string) ($row['system_listing_state'] ?? ''));

            return new CrmRecord('listing', $id, [
                'listing_type' => 'sale',
                'property_type' => strtolower(str_replace(' ', '_', (string) ($row['property_category'] ?? 'house'))),
                'unit_number' => $a['unit_number'] ?? null, 'street_number' => $a['street_number'] ?? null, 'street_name' => $a['street_name'] ?? null,
                'suburb_name' => $a['suburb_or_town'] ?? $a['suburb'] ?? null, 'state' => isset($a['state_or_region']) ? strtoupper((string) $a['state_or_region']) : null, 'postcode' => $a['postcode'] ?? null,
                'headline' => $row['advert_internet']['heading'] ?? null, 'description' => $row['advert_internet']['body'] ?? null,
                'price_min' => isset($row['price_match']) ? (int) $row['price_match'] : null, 'price_display' => $row['price_advertise_as'] ?? null,
                'bedrooms' => isset($row['attr_bedrooms']) ? (int) $row['attr_bedrooms'] : null, 'bathrooms' => isset($row['attr_bathrooms']) ? (int) $row['attr_bathrooms'] : null,
                'car_spaces' => isset($row['attr_total_car_accom']) ? (int) $row['attr_total_car_accom'] : null,
                'land_area' => isset($row['attr_land_area']) ? (float) $row['attr_land_area'] : null,
                'status' => match ($state) {
                    'current' => 'active', 'under_contract', 'conditional' => 'under_offer', 'sold', 'settled' => 'sold', 'withdrawn' => 'withdrawn', 'off_market' => 'off_market', default => 'draft',
                },
                'owner' => isset($row['listing_agent_1_id']) ? (string) $row['listing_agent_1_id'] : null,
            ], $updated);
        }

        if ($type === 'task') {
            $related = (array) ($row['related'] ?? []);
            [$aboutType, $about] = isset($related['listing_id']) ? ['listing', $related['listing_id']] : (isset($related['appraisal_id']) ? ['deal', $related['appraisal_id']] : (isset($related['contact_id']) ? ['contact', $related['contact_id']] : [null, null]));

            return new CrmRecord('task', $id, [
                'title' => $row['details'] ?? null, 'due_at' => isset($row['remind_date']) ? Carbon::parse((string) $row['remind_date'], 'Australia/Sydney')->setTime(9, 0)->utc()->toIso8601String() : null,
                'done' => (bool) ($row['completed'] ?? false), 'owner' => isset($row['assignee_id']) ? (string) $row['assignee_id'] : null,
                'about_type' => $aboutType, 'about' => $about !== null ? (string) $about : null,
            ], $updated);
        }

        return new CrmRecord('deal', $id, [
            'name' => $row['contact_name'] ?? null, 'address' => $row['property_address'] ?? null, 'stage' => $this->stage((string) ($row['appraisal_status'] ?? '')),
            'expected_price' => isset($row['price_estimate']) ? (int) $row['price_estimate'] : null, 'owner' => isset($row['agent_id']) ? (string) $row['agent_id'] : null,
            'contact' => isset($row['contact_id']) ? (string) $row['contact_id'] : null,
        ], $updated);
    }

    private function stage(string $status): string
    {
        return match (strtolower($status)) {
            'booked', 'scheduled' => 'appraisal_booked',
            'appraised', 'completed' => 'appraised',
            'won', 'listed' => 'listed',
            'lost' => 'lost',
            default => 'new',
        };
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    private function contactData(array $v): array
    {
        return array_filter([
            'name' => $v['name'] ?? null,
            'related' => array_filter([
                'contact_emails' => array_key_exists('email', $v) && $v['email'] !== null ? [['email_address' => $v['email'], 'email_primary' => true]] : null,
                'contact_phones' => array_key_exists('mobile', $v) && $v['mobile'] !== null ? [['phone_number' => $v['mobile'], 'phone_type' => 'mobile', 'phone_primary' => true]] : null,
            ]) ?: null,
            'type' => array_key_exists('kind', $v) ? ($v['kind'] === 'vendor' ? 'vendor' : 'person') : null,
            'marketing_unsubscribed' => array_key_exists('opted_out', $v) ? (bool) $v['opted_out'] : null,
            'agent_id' => $v['owner'] ?? null,
        ], fn ($x) => $x !== null);
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    private function listingData(array $v): array
    {
        return array_filter([
            'advert_internet' => array_filter(['heading' => $v['headline'] ?? null, 'body' => $v['description'] ?? null]) ?: null,
            'price_match' => $v['price_min'] ?? null,
            'price_advertise_as' => $v['price_display'] ?? null,
            'attr_bedrooms' => $v['bedrooms'] ?? null,
            'attr_bathrooms' => $v['bathrooms'] ?? null,
            'attr_total_car_accom' => $v['car_spaces'] ?? null,
            'property' => array_key_exists('street_name', $v) ? ['address' => array_filter(['unit_number' => $v['unit_number'] ?? null, 'street_number' => $v['street_number'] ?? null,
                'street_name' => $v['street_name'] ?? null, 'suburb_or_town' => $v['suburb_name'] ?? null, 'state_or_region' => $v['state'] ?? null, 'postcode' => $v['postcode'] ?? null])] : null,
            'system_listing_state' => isset($v['status']) ? (['active' => 'current', 'under_offer' => 'under_contract', 'sold' => 'sold', 'withdrawn' => 'withdrawn', 'off_market' => 'off_market'][$v['status']] ?? null) : null,
            'listing_agent_1_id' => $v['owner'] ?? null,
        ], fn ($x) => $x !== null);
    }

    /** Signs in as the agency's SoldSolo user in Rex; the token is kept (encrypted) until Rex refuses it. */
    private function login(CrmConnection $connection): string
    {
        try {
            $response = Http::acceptJson()->timeout(20)->post($this->url('authentication', 'login'), [
                'email' => $connection->credential('email'), 'password' => $connection->credential('password'), 'application' => (string) config('crm.rex.application'),
            ]);
        } catch (Throwable $e) {
            throw new CrmUnavailable('Couldn’t reach Rex: '.mb_substr($e->getMessage(), 0, 150));
        }
        if ($response->serverError() || $response->status() === 429) {
            throw new CrmUnavailable('Rex is busy; trying again shortly.');
        }
        $token = $response->json('result');
        if (! is_string($token) || $token === '' || $response->json('error') !== null) {
            throw new CrmRejected('Rex didn’t accept that sign-in. Check the email and password of the '.Brand::name().' user in Rex.');
        }
        $connection->credentials = array_merge($connection->credentials ?? [], ['token' => $token]);
        if ($connection->exists) {
            $connection->save();
        }

        return $token;
    }

    /**
     * @param  array<string, mixed>  $args
     *
     * @throws CrmUnavailable|CrmRejected
     */
    private function call(CrmConnection $connection, string $service, string $method, array $args = [], bool $again = true): mixed
    {
        $token = $connection->credential('token') !== '' ? $connection->credential('token') : $this->login($connection);
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(30)->post($this->url($service, $method), $args);
        } catch (Throwable $e) {
            throw new CrmUnavailable('Couldn’t reach Rex: '.mb_substr($e->getMessage(), 0, 150));
        }
        if ($response->status() === 429 || $response->serverError()) {
            throw new CrmUnavailable('Rex is busy or over its hourly limit; trying again shortly.');
        }
        $error = $response->json('error');
        if ($response->status() === 401 || (is_array($error) && str_contains(strtolower((string) ($error['type'] ?? '')), 'auth'))) {
            if ($again) {
                $connection->credentials = array_merge($connection->credentials ?? [], ['token' => '']);
                $this->login($connection);

                return $this->call($connection, $service, $method, $args, false);
            }
            throw new CrmRejected('Rex didn’t accept '.Brand::name().'’s sign-in. Check the '.Brand::name().' user in Rex still exists and has its permissions.');
        }
        if ($error !== null || $response->clientError()) {
            $message = is_array($error) ? (string) ($error['message'] ?? 'check the details in '.Brand::name()) : 'check the details in '.Brand::name();
            throw new CrmRejected('Rex refused it: '.mb_substr($message, 0, 200));
        }

        return $response->json('result');
    }

    private function url(string $service, string $method): string
    {
        return rtrim((string) config('crm.rex.url'), '/')."/{$service}/{$method}";
    }
}
