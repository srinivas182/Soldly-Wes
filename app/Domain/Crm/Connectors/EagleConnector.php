<?php

namespace App\Domain\Crm\Connectors;

use App\Domain\Contact\Phone;
use App\Domain\Crm\CrmRecord;
use App\Domain\Crm\Models\CrmConnection;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * MRI Eagle (Sprint 14.3), through Eagle's Partner API: GraphQL at one address, with a 24-hour
 * token for SoldSolo's partner client and the agency's Eagle account named on every query. Eagle
 * links an agency's account to SoldSolo when the agency asks it to.
 *
 * Eagle's webhooks cover compliance checks and account links, not contacts or properties, and its
 * lists have no "changed since" filter. So SoldSolo reads each list (50 a page) and keeps only what
 * changed since the last check, within the agency's hourly allowance.
 */
class EagleConnector implements CrmConnector
{
    private const PAGE = 50;

    /** @var array<string, string|null> endCursor of each page read, keyed "connection:type:page" */
    private array $after = [];

    public function key(): string
    {
        return 'eagle';
    }

    public function label(): string
    {
        return 'MRI Eagle';
    }

    public function available(): bool
    {
        return (string) config('crm.eagle.client_id') !== '' && (string) config('crm.eagle.client_secret') !== '';
    }

    public function fields(): array
    {
        return [['key' => 'account_id', 'label' => 'Eagle account ID', 'help' => 'Ask Eagle support to link your account to '.Brand::name().', then enter the account ID they confirm.', 'secret' => false]];
    }

    public function guide(): ?string
    {
        return "To: Eagle support\nSubject: Link our account to ".Brand::name()."\n\nHi Eagle support,\n\nPlease link our Eagle account to the ".Brand::name()." partner client, with access to contacts, properties and agents (read and write).\n\nAgency: [your agency name]\nEagle account ID: [your account ID]\n\nThanks,\n[your name]";
    }

    /** @return list<string> */
    public function types(): array
    {
        return ['contact', 'listing'];
    }

    public function pushesChanges(): bool
    {
        return false;
    }

    public function hourlyLimit(): int
    {
        return 600;
    }

    public function check(CrmConnection $connection): array
    {
        $data = $this->query($connection, 'query Check($accountId: ID!) { agents(accountId: $accountId) { nodes { id } } contacts(accountId: $accountId, first: 1) { nodes { id } } }');
        $missing = [];
        foreach (['agents', 'contacts'] as $key) {
            if (! array_key_exists($key, $data) || $data[$key] === null) {
                $missing[] = $key;
            }
        }

        return ['account' => 'Eagle account '.$connection->credential('account_id'), 'id' => $connection->credential('account_id'), 'scopes' => ['contacts', 'properties', 'agents'], 'missing' => $missing];
    }

    public function users(CrmConnection $connection): array
    {
        $out = [];
        foreach ((array) ($this->query($connection, 'query Agents($accountId: ID!) { agents(accountId: $accountId) { nodes { id name email active } } }')['agents']['nodes'] ?? []) as $a) {
            $a = (array) $a;
            if (($a['active'] ?? true) !== false) {
                $out[] = ['id' => (string) $a['id'], 'name' => (string) ($a['name'] ?? ''), 'email' => isset($a['email']) ? strtolower((string) $a['email']) : null];
            }
        }

        return $out;
    }

    public function changes(CrmConnection $connection, string $type, ?string $since, int $page): array
    {
        if (! in_array($type, ['contact', 'listing'], true)) {
            return ['records' => [], 'more' => false];
        }
        $key = "{$connection->id}:{$type}:{$page}";
        $after = $page === 1 ? null : ($this->after[$key] ?? null);
        $list = $type === 'contact' ? 'contacts' : 'properties';
        $fields = $type === 'contact'
            ? 'id firstName lastName emails { email position } mobilePhone doNotContact unsubscribedFromAll updatedAt'
            : 'id unit streetNo street postcode { ... on PostcodeAustralia { suburb state postcode } } status listingType headline description bedrooms bathrooms garageSpaces landSize updatedAt agents { id }';
        $data = $this->query($connection, "query Page(\$accountId: ID!, \$after: String) { {$list}(accountId: \$accountId, first: ".self::PAGE.", after: \$after) { nodes { {$fields} } pageInfo { hasNextPage endCursor } } }", ['after' => $after]);
        $result = (array) ($data[$list] ?? []);
        $this->after["{$connection->id}:{$type}:".($page + 1)] = $result['pageInfo']['endCursor'] ?? null;
        $records = [];
        foreach ((array) ($result['nodes'] ?? []) as $node) {
            $node = (array) $node;
            $updated = isset($node['updatedAt']) ? Carbon::parse((string) $node['updatedAt']) : null;
            if ($since !== null && $updated !== null && $updated->lte(Carbon::parse($since))) {
                continue; // unchanged since the last check
            }
            $records[] = $type === 'contact' ? $this->contact($node, $updated) : $this->listing($node, $updated);
        }

        return ['records' => $records, 'more' => (bool) ($result['pageInfo']['hasNextPage'] ?? false)];
    }

    public function save(CrmConnection $connection, string $type, ?string $remoteId, array $values): string
    {
        [$mutation, $attributes, $field] = match ($type) {
            'contact' => [$remoteId === null ? 'createContact' : 'updateContact', $this->contactAttributes($values), 'contact'],
            'listing' => [$remoteId === null ? 'createProperty' : 'updateProperty', $this->listingAttributes($values), 'property'],
            default => throw new CrmRejected('Eagle’s partner API doesn’t take notes yet, so '.Brand::name().'’s activity stays in '.Brand::name().'.'),
        };
        $input = ['accountId' => $connection->credential('account_id'), 'attributes' => $attributes] + ($remoteId !== null ? ['id' => $remoteId] : []);
        $data = $this->query($connection, 'mutation Save($input: '.ucfirst($mutation)."Input!) { {$mutation}(input: \$input) { {$field} { id } errors } }", ['input' => $input], withAccount: false);
        $payload = (array) ($data[$mutation] ?? []);
        if (($payload['errors'] ?? []) !== []) {
            throw new CrmRejected('Eagle refused it: '.mb_substr(implode(' ', array_map('strval', (array) $payload['errors'])), 0, 200));
        }

        return (string) ($payload[$field]['id'] ?? $remoteId ?? '');
    }

    public function count(CrmConnection $connection, string $type): int
    {
        $total = 0;
        $page = 1;
        do {
            $result = $this->changes($connection, $type, null, $page++);
            $total += count($result['records']);
        } while ($result['more'] && $page < 400);

        return $total;
    }

    public function webhook(CrmConnection $connection, Request $request): ?array
    {
        return null; // Eagle's webhooks don't cover contacts or properties
    }

    /** @param  array<string, mixed>  $n */
    private function contact(array $n, ?Carbon $updated): CrmRecord
    {
        $emails = collect((array) ($n['emails'] ?? []))->sortBy('position')->values();

        return new CrmRecord('contact', (string) $n['id'], [
            'name' => trim(($n['firstName'] ?? '').' '.($n['lastName'] ?? '')) ?: null,
            'email' => isset($emails[0]['email']) ? strtolower((string) $emails[0]['email']) : null,
            'mobile' => Phone::normalise(is_string($n['mobilePhone'] ?? null) ? $n['mobilePhone'] : null),
            'kind' => 'buyer',
            'opted_out' => (bool) ($n['doNotContact'] ?? false) || (bool) ($n['unsubscribedFromAll'] ?? false),
        ], $updated);
    }

    /** @param  array<string, mixed>  $n */
    private function listing(array $n, ?Carbon $updated): CrmRecord
    {
        $p = (array) ($n['postcode'] ?? []);

        return new CrmRecord('listing', (string) $n['id'], [
            'listing_type' => str_contains(strtolower((string) ($n['listingType'] ?? 'sale')), 'rent') ? 'rental' : 'sale',
            'unit_number' => $n['unit'] ?? null, 'street_number' => $n['streetNo'] ?? null, 'street_name' => $n['street'] ?? null,
            'suburb_name' => $p['suburb'] ?? null, 'state' => isset($p['state']) ? strtoupper((string) $p['state']) : null, 'postcode' => $p['postcode'] ?? null,
            'headline' => $n['headline'] ?? null, 'description' => $n['description'] ?? null,
            'bedrooms' => isset($n['bedrooms']) ? (int) $n['bedrooms'] : null, 'bathrooms' => isset($n['bathrooms']) ? (int) $n['bathrooms'] : null,
            'car_spaces' => isset($n['garageSpaces']) ? (int) $n['garageSpaces'] : null, 'land_area' => isset($n['landSize']) ? (float) $n['landSize'] : null,
            'status' => match (strtolower((string) ($n['status'] ?? ''))) {
                'current' => 'active', 'under offer', 'conditional' => 'under_offer', 'sold', 'settled' => 'sold', 'withdrawn' => 'withdrawn', 'off market' => 'off_market', default => 'draft',
            },
            'owner' => isset($n['agents'][0]['id']) ? (string) $n['agents'][0]['id'] : null,
        ], $updated);
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    private function contactAttributes(array $v): array
    {
        $name = trim((string) ($v['name'] ?? ''));
        $split = strrpos($name, ' ');

        return array_filter([
            'firstName' => array_key_exists('name', $v) ? ($split !== false ? substr($name, 0, $split) : ($name !== '' ? $name : 'Unknown')) : null,
            'lastName' => array_key_exists('name', $v) ? ($split !== false ? substr($name, $split + 1) : '') : null,
            'emails' => array_key_exists('email', $v) && $v['email'] !== null ? [$v['email']] : null,
            'phoneNumbers' => array_key_exists('mobile', $v) && $v['mobile'] !== null ? [['phoneNumber' => $v['mobile'], 'numberType' => 'MOBILE']] : null,
            'doNotContact' => array_key_exists('opted_out', $v) ? (bool) $v['opted_out'] : null,
        ], fn ($x) => $x !== null);
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    private function listingAttributes(array $v): array
    {
        return array_filter([
            'streetNo' => $v['street_number'] ?? null, 'street' => $v['street_name'] ?? null, 'postcode' => $v['postcode'] ?? null,
            'headline' => $v['headline'] ?? null, 'description' => $v['description'] ?? null,
            'bedrooms' => $v['bedrooms'] ?? null, 'bathrooms' => $v['bathrooms'] ?? null, 'garageSpaces' => $v['car_spaces'] ?? null,
            'status' => isset($v['status']) ? (['active' => 'Current', 'under_offer' => 'Under Offer', 'sold' => 'Sold', 'withdrawn' => 'Withdrawn', 'off_market' => 'Off Market'][$v['status']] ?? null) : null,
            'agentIds' => isset($v['owner']) ? [$v['owner']] : null,
        ], fn ($x) => $x !== null);
    }

    /** SoldSolo's partner token, kept for most of its 24 hours. */
    private function token(bool $fresh = false): string
    {
        if ($fresh) {
            Cache::forget('crm:eagle:token');
        }

        return (string) Cache::remember('crm:eagle:token', now()->addHours(23), function (): string {
            try {
                $response = Http::withBasicAuth((string) config('crm.eagle.client_id'), (string) config('crm.eagle.client_secret'))->acceptJson()->timeout(20)
                    ->post(rtrim((string) config('crm.eagle.url'), '/').'/api/v3/partner_graphql/token');
            } catch (Throwable $e) {
                throw new CrmUnavailable('Couldn’t reach Eagle: '.mb_substr($e->getMessage(), 0, 150));
            }
            $token = $response->json('data.token');
            if (! is_string($token) || $token === '') {
                throw $response->serverError() ? new CrmUnavailable('Eagle is busy; trying again shortly.') : new CrmRejected('Eagle didn’t accept '.Brand::name().'’s partner details. '.Brand::name().'’s team has been told.');
            }

            return $token;
        });
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     *
     * @throws CrmUnavailable|CrmRejected
     */
    private function query(CrmConnection $connection, string $query, array $variables = [], bool $withAccount = true, bool $again = true): array
    {
        if ($withAccount) {
            $variables['accountId'] = $connection->credential('account_id');
        }
        try {
            $response = Http::withToken($this->token())->acceptJson()->timeout(30)
                ->post(rtrim((string) config('crm.eagle.url'), '/').'/api/v3/partner_graphql', ['query' => $query, 'variables' => $variables]);
        } catch (Throwable $e) {
            throw new CrmUnavailable('Couldn’t reach Eagle: '.mb_substr($e->getMessage(), 0, 150));
        }
        if ($response->status() === 401 && $again) {
            $this->token(fresh: true);

            return $this->query($connection, $query, $variables, false, false);
        }
        if ($response->status() === 429 || $response->serverError()) {
            throw new CrmUnavailable('Eagle is busy; trying again shortly.');
        }
        $errors = (array) ($response->json('errors') ?? []);
        if ($errors !== []) {
            $message = (string) ($errors[0]['message'] ?? $errors[0] ?? 'Eagle refused the request');
            throw new CrmRejected(str_contains(strtolower($message), 'not authorized')
                ? 'Eagle hasn’t linked this account to '.Brand::name().' yet, or '.Brand::name().' can’t see '.(preg_match('/for (\w+):/', $message, $m) === 1 ? $m[1] : 'everything it needs').'. Ask Eagle support to link it.'
                : 'Eagle refused it: '.mb_substr($message, 0, 200));
        }

        return (array) ($response->json('data') ?? []);
    }
}
