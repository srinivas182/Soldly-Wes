<?php

namespace App\Domain\Mcp;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Listing\Public\PublicListings;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The tools SoldSolo offers ChatGPT, Claude and other AI assistants (Sprint 16.3). Everything returned
 * is already public on the listing page: live homes only, never a seller's contact details.
 * The one action, send_enquiry, only sends after the buyer has seen the exact message and agreed.
 */
class HomeTools
{
    public const MAX_RESULTS = 10;

    public function __construct(private readonly PublicListings $public, private readonly ListingEnquiries $enquiries) {}

    /**
     * Tool definitions for tools/list.
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
    {
        $read = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $home = ['type' => 'object', 'properties' => ['home_id' => ['type' => 'string', 'description' => 'The id from search_homes, or a '.Brand::name().' listing page address.']], 'required' => ['home_id'], 'additionalProperties' => false];

        return [
            [
                'name' => 'search_homes',
                'title' => 'Search homes for sale or rent',
                'description' => 'Search live Australian homes on '.Brand::name().', including private sales that are not on the big portals. Returns up to 10 homes with a link to each listing page.',
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                    'listing' => ['type' => 'string', 'enum' => ['sale', 'rent'], 'description' => 'For sale (default) or for rent.'],
                    'suburb' => ['type' => 'string', 'description' => 'Suburb name or postcode.'],
                    'state' => ['type' => 'string', 'enum' => ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT']],
                    'min_price' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Dollars. For rentals, dollars per week.'],
                    'max_price' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Dollars. For rentals, dollars per week.'],
                    'bedrooms' => ['type' => 'integer', 'minimum' => 0, 'description' => 'At least this many.'],
                    'bathrooms' => ['type' => 'integer', 'minimum' => 0, 'description' => 'At least this many.'],
                    'property_type' => ['type' => 'string', 'description' => 'For example house, unit, townhouse, land.'],
                    'features' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'For example pool, solar panels, study, garden.'],
                    'private_sale_only' => ['type' => 'boolean', 'description' => 'Only homes sold by their owners, without an agent.'],
                    'words' => ['type' => 'string', 'description' => 'Other words to look for in the listing, for example "water views".'],
                ]],
                'annotations' => [...$read, 'title' => 'Search homes'],
            ],
            ['name' => 'get_home', 'title' => 'Get a home\'s details', 'description' => 'The full public details of one home: description, features, photos, price guide, open homes and the listing link.',
                'inputSchema' => $home, 'annotations' => [...$read, 'title' => 'Get home details']],
            ['name' => 'inspection_times', 'title' => 'Open home times', 'description' => 'The upcoming open home times for one home, with places left where bookings are limited.',
                'inputSchema' => $home, 'annotations' => [...$read, 'title' => 'Open home times']],
            [
                'name' => 'send_enquiry',
                'title' => 'Send an enquiry to the seller',
                'description' => 'Send the buyer\'s question to the seller or agent of one home. Call it first without confirm_token: it returns the exact message to show the buyer and a confirm_token. Only call it again with that confirm_token after the buyer has read the message and clearly said yes.',
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                    'home_id' => ['type' => 'string'],
                    'name' => ['type' => 'string', 'maxLength' => 120, 'description' => 'The buyer\'s name.'],
                    'email' => ['type' => 'string', 'format' => 'email', 'description' => 'Where the seller can reply.'],
                    'phone' => ['type' => 'string', 'maxLength' => 30],
                    'message' => ['type' => 'string', 'maxLength' => 2000],
                    'wants_documents' => ['type' => 'boolean', 'description' => 'Ask for the contract and building reports.'],
                    'confirm_token' => ['type' => 'string', 'description' => 'Only after the buyer has agreed to the exact message shown.'],
                ], 'required' => ['home_id', 'name', 'email', 'message']],
                'annotations' => ['title' => 'Send enquiry', 'readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{text: string, data: array<string, mixed>, count: int}
     */
    public function searchHomes(array $args, string $client): array
    {
        $rental = ($args['listing'] ?? 'sale') === 'rent';
        $query = Listing::acrossAgencies()->published()->with('photos')->where('listing_type', ($rental ? ListingType::Rental : ListingType::Sale)->value);

        if (($suburb = trim((string) ($args['suburb'] ?? ''))) !== '') {
            if (preg_match('/^\d{4}$/', $suburb) === 1) {
                $query->where('postcode', $suburb);
            } else {
                $query->whereRaw('lower(suburb_name) = ?', [mb_strtolower($suburb)]);
            }
        }
        if (($state = Str::upper(trim((string) ($args['state'] ?? '')))) !== '') {
            $query->where('state', $state);
        }
        foreach (['bedrooms' => 'bedrooms', 'bathrooms' => 'bathrooms'] as $arg => $column) {
            if (is_numeric($args[$arg] ?? null) && (int) $args[$arg] > 0) {
                $query->where($column, '>=', (int) $args[$arg]);
            }
        }
        if (($type = trim((string) ($args['property_type'] ?? ''))) !== '') {
            $type = Str::snake(Str::lower(Str::singular($type)));
            $query->where(fn (Builder $q) => $q->where('property_type', $type)->orWhere('property_type', 'like', '%\\_'.$type)); // "land" finds residential_land and rural_land
        }
        if (($args['private_sale_only'] ?? false) === true) {
            $query->whereNull('agency_id')->whereNotNull('seller_id');
        }
        $min = is_numeric($args['min_price'] ?? null) ? (int) $args['min_price'] : null;
        $max = is_numeric($args['max_price'] ?? null) ? (int) $args['max_price'] : null;
        if ($rental) {
            if ($min !== null) {
                $query->where('rent_per_week', '>=', $min);
            }
            if ($max !== null) {
                $query->where('rent_per_week', '<=', $max);
            }
        } else {
            $query->priceBetween($min, $max);
        }
        foreach ($this->featureKeys((array) ($args['features'] ?? [])) as $key) {
            $query->whereJsonContains('features', $key);
        }
        if (($words = trim((string) ($args['words'] ?? ''))) !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(mb_substr($words, 0, 80))).'%';
            $query->where(fn (Builder $q) => $q->whereRaw("lower(coalesce(headline, '')) like ? escape '!'", [$like])->orWhereRaw("lower(coalesce(description, '')) like ? escape '!'", [$like]));
        }

        $total = (clone $query)->count();
        $homes = $query->latest('listed_at')->limit(self::MAX_RESULTS)->get()->map(fn (Listing $l) => $this->summary($l, $client))->values()->all();
        $text = $homes === []
            ? 'No live homes on '.Brand::name().' match that search. Try a nearby suburb, a wider price range or fewer features.'
            : "Found {$total} ".($total === 1 ? 'home' : 'homes').' on '.Brand::name().($total > count($homes) ? ', showing the newest '.count($homes) : '').":\n"
                .implode("\n", array_map(fn (array $h) => "- {$h['address']}: {$h['price']}, ".$this->rooms($h)." ({$h['url']})", $homes));

        return ['text' => $text, 'data' => ['total' => $total, 'homes' => $homes], 'count' => count($homes)];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{text: string, data: array<string, mixed>, count: int}
     */
    public function getHome(array $args, string $client): array
    {
        $listing = $this->find($args);
        $page = $this->public->page($listing);
        $data = [
            ...$this->summary($listing, $client),
            'description' => $page['description'],
            'sale_method' => $page['sale_method'],
            'auction_at' => $page['auction_at'],
            'available_from' => $page['available_from'],
            'land' => $page['land'],
            'building' => $page['building'],
            'features' => array_column($page['features'], 'label'),
            'photos' => array_map(fn (array $p) => ['url' => url($p['src']), 'alt' => $p['alt']], array_slice($page['photos'], 0, 12)),
            'open_homes' => array_map(fn (array $i) => ['label' => $i['label'], 'starts_at' => $i['starts_at'], 'places_left' => $i['places_left']], $page['inspections']),
            'documents_on_request' => $page['documents'],
            'video' => $page['video'],
            'tour' => $page['tour'],
            'phone_line' => $page['phone_line']['number'] ?? null,
        ];
        $text = "{$data['address']} ({$data['status']}): {$data['price']}. ".$this->rooms($data).'.'
            .($data['features'] !== [] ? ' Features: '.implode(', ', $data['features']).'.' : '')
            .($data['open_homes'] !== [] ? ' Next open home: '.$data['open_homes'][0]['label'].'.' : ' No open homes are booked yet.')
            ."\n\n".Str::limit((string) $data['description'], 1200)
            ."\n\nListing page: {$data['url']}";

        return ['text' => $text, 'data' => $data, 'count' => 1];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{text: string, data: array<string, mixed>, count: int}
     */
    public function inspectionTimes(array $args, string $client): array
    {
        $listing = $this->find($args);
        $times = Inspection::query()->with('listing')->where('listing_id', $listing->id)->where('type', InspectionType::OpenHome->value)->upcoming()->limit(6)->get()
            ->map(fn (Inspection $i) => ['label' => InspectionTimes::label($i), 'starts_at' => $i->starts_at->toIso8601String(), 'places_left' => $i->placesLeft()])->values()->all();
        $url = $this->url($listing, $client);
        $text = $times === []
            ? "There are no open homes booked for {$listing->displayAddress()} yet. The buyer can ask for a private inspection with send_enquiry. Listing: {$url}"
            : "Open homes for {$listing->displayAddress()}:\n".implode("\n", array_map(fn (array $t) => '- '.$t['label'].($t['places_left'] !== null ? " ({$t['places_left']} places left)" : ''), $times))
                ."\nBook on the listing page: {$url}";

        return ['text' => $text, 'data' => ['home_id' => $listing->public_id, 'open_homes' => $times, 'url' => $url], 'count' => count($times)];
    }

    /**
     * Two steps: without confirm_token, a preview and a token; with it, the enquiry is sent.
     *
     * @param  array<string, mixed>  $args
     * @return array{text: string, data: array<string, mixed>, count: int}
     */
    public function sendEnquiry(array $args, string $client, string $clientIp): array
    {
        $listing = $this->find($args);
        if (! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
            throw new ToolError('This home is no longer taking enquiries.');
        }
        $name = trim(Str::limit(strip_tags((string) ($args['name'] ?? '')), 120, ''));
        $email = Str::lower(trim((string) ($args['email'] ?? '')));
        $message = trim(Str::limit(strip_tags((string) ($args['message'] ?? '')), 2000, ''));
        $phone = trim(Str::limit((string) ($args['phone'] ?? ''), 30, ''));
        if ($name === '' || $message === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ToolError('A name, a valid email address and a message are needed.');
        }
        $payload = ['listing' => $listing->public_id, 'name' => $name, 'email' => $email, 'phone' => $phone !== '' ? $phone : null, 'message' => $message, 'documents' => (bool) ($args['wants_documents'] ?? false)];
        $hash = hash('sha256', (string) json_encode($payload));

        $token = (string) ($args['confirm_token'] ?? '');
        if ($token === '') {
            $token = Str::random(32);
            Cache::put("mcp:enquiry:{$token}", $hash, now()->addMinutes(30));
            $preview = 'To: the '.($listing->seller_id !== null ? 'owner' : 'agent')." of {$listing->displayAddress()}\nFrom: {$name} <{$email}>".($payload['phone'] !== null ? ", {$payload['phone']}" : '')
                ."\n\n{$message}".($payload['documents'] ? "\n\n(Also asking for the contract and reports.)" : '');

            return ['text' => "Nothing has been sent yet. Show the buyer this message exactly and ask if they want to send it:\n\n{$preview}\n\nIf they say yes, call send_enquiry again with the same details and confirm_token \"{$token}\". Their reply goes to {$email}.",
                'data' => ['sent' => false, 'confirm_token' => $token, 'preview' => $preview], 'count' => 0];
        }

        if (Cache::pull("mcp:enquiry:{$token}") !== $hash) {
            throw new ToolError('That confirmation has expired or the details changed. Call send_enquiry without confirm_token to show the buyer the message again.');
        }
        $this->enquiries->receive($listing, ['name' => $name, 'email' => $email, 'phone' => $payload['phone'], 'message' => $message, 'documents' => $payload['documents']],
            EnquirySource::AiAssistant, null, Str::limit($client, 60, '').' via '.$clientIp);

        return ['text' => 'Sent. The '.($listing->seller_id !== null ? 'owner' : 'agent')." of {$listing->displayAddress()} has the message and will reply to {$email}.",
            'data' => ['sent' => true, 'home_id' => $listing->public_id], 'count' => 1];
    }

    /** @param  array<string, mixed>  $args */
    private function find(array $args): Listing
    {
        $raw = Str::lower(trim((string) ($args['home_id'] ?? '')));
        $id = strlen($raw) === 26 ? $raw : Str::afterLast(Str::before(Str::afterLast($raw, '/'), '?'), '-');
        $listing = strlen($id) === 26 ? Listing::acrossAgencies()->where('public_id', $id)->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])->first() : null;
        if ($listing === null) {
            throw new ToolError('No live home has that id. Use search_homes to find one.');
        }

        return $listing;
    }

    /** @return array<string, mixed> */
    private function summary(Listing $listing, string $client): array
    {
        $card = $this->public->card($listing);

        return [
            'home_id' => $listing->public_id,
            'address' => $card['address'],
            'suburb' => $listing->suburb_name,
            'state' => $listing->state,
            'postcode' => $listing->postcode,
            'type' => $card['type'],
            'listing' => $listing->listing_type === ListingType::Rental ? 'rent' : 'sale',
            'status' => $card['status_label'],
            'price' => $card['price'],
            'bedrooms' => $card['beds'],
            'bathrooms' => $card['baths'],
            'car_spaces' => $card['cars'],
            'headline' => $card['headline'],
            'private_sale' => $listing->agency_id === null && $listing->seller_id !== null,
            'photo' => $card['photo'] !== null ? url((string) $card['photo']) : null,
            'url' => $this->url($listing, $client),
        ];
    }

    /** The listing page, tagged so visits and enquiries are credited to the assistant. */
    public function url(Listing $listing, string $client): string
    {
        $source = match (true) {
            str_contains(Str::lower($client), 'chatgpt') || str_contains(Str::lower($client), 'openai') => 'chatgpt.com',
            str_contains(Str::lower($client), 'claude') => 'claude.ai',
            default => 'ai-assistant',
        };

        return $this->public->absoluteUrl($listing).'?'.http_build_query(['utm_source' => $source, 'utm_medium' => 'ai_assistant']);
    }

    /** @param  array<string, mixed>  $home */
    private function rooms(array $home): string
    {
        return implode(', ', array_filter([
            $home['bedrooms'] !== null ? $home['bedrooms'].' bed' : null,
            $home['bathrooms'] !== null ? $home['bathrooms'].' bath' : null,
            $home['car_spaces'] !== null ? $home['car_spaces'].' car' : null,
            Str::lower((string) $home['type']),
        ]));
    }

    /**
     * Feature words ("pool", "Solar panels", "solar_panels") to SoldSolo feature keys.
     *
     * @param  array<mixed>  $words
     * @return list<string>
     */
    private function featureKeys(array $words): array
    {
        $labels = [];
        foreach ((array) config('listing.features') as $items) {
            foreach ((array) $items as $key => $label) {
                $labels[(string) $key] = Str::lower((string) $label);
            }
        }
        $keys = [];
        foreach (array_slice($words, 0, 8) as $word) {
            $w = Str::lower(trim((string) $word));
            if ($w === '') {
                continue;
            }
            $match = array_key_exists(Str::snake($w), $labels) ? Str::snake($w)
                : (array_key_first(array_filter($labels, fn (string $label) => $label === $w)) ?? array_key_first(array_filter($labels, fn (string $label) => str_contains($label, $w))));
            if ($match !== null) {
                $keys[] = $match;
            }
        }

        return array_values(array_unique($keys));
    }
}
