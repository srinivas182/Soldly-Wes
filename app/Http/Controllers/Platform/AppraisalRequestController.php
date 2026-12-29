<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\PlaceQuery;
use App\Domain\Leads\AppraisalMatches;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\SellerLeads;
use App\Domain\Listing\Studio\ListingSchema;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Shared\Consent\ConsentRecorder;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\HumanVerified;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ask for appraisals on the main site (Sprint 29.3): from up to three agents the owner picks, or
 * from an agency, which shares it by its own rules. Only those agents receive the owner's details.
 */
class AppraisalRequestController extends Controller
{
    public const TIMINGS = [
        'now' => 'As soon as possible',
        '3_months' => 'In the next 3 months',
        '6_months' => 'In 3 to 6 months',
        'later' => 'Later, or just curious about the value',
    ];

    public function __construct(private readonly AgentDirectory $directory) {}

    public function create(Request $request, Seo $seo): Response
    {
        $ids = $this->ids($request->query('agents'));
        $agency = is_string($request->query('agency')) ? $this->directory->agency((string) $request->query('agency')) : null;
        $seo->set(['title' => 'Ask for a free appraisal', 'description' => 'Ask up to three local agents for a free appraisal of your home.', 'indexable' => false]);

        return Inertia::render('platform/appraisal', [
            'agents' => $this->directory->cards($this->directory->findMany(array_slice($ids, 0, AgentDirectory::MAX_PICKS))),
            'agency' => $agency !== null && $agency->agency !== null ? ['name' => $agency->agency->name, 'slug' => $agency->slug] : null,
            'timings' => self::TIMINGS,
            'propertyTypes' => ListingSchema::TYPES['residential'],
            'maxPicks' => AgentDirectory::MAX_PICKS,
            'consent' => config('consent.main_appraisal_request.text'),
            'consentMatch' => config('consent.main_appraisal_match.text'),
            'places' => AppraisalMatch::places(),
        ]);
    }

    public function store(Request $request, SellerLeads $leads, ConsentRecorder $consents, AppraisalMatches $matches): RedirectResponse
    {
        $data = $request->validate([
            'agents' => ['array', 'max:'.AgentDirectory::MAX_PICKS],
            'agents.*' => ['integer', 'distinct'],
            'agency' => ['nullable', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'address' => ['required', 'string', 'max:160'],
            'suburb' => ['required', 'string', 'max:80'],
            'property_type' => ['nullable', 'string', Rule::in(array_keys(ListingSchema::TYPES['residential']))],
            'timing' => ['nullable', Rule::in(array_keys(self::TIMINGS))],
            'message' => ['nullable', 'string', 'max:1000'],
            'consent' => ['accepted'],
            'cf-turnstile-response' => [new HumanVerified($request->ip())],
        ], [
            'agents.max' => 'Pick up to '.AgentDirectory::MAX_PICKS.' agents.',
            'phone.regex' => 'Enter a phone number, or leave it empty.',
            'consent.accepted' => 'Tick the box so the agents you picked can contact you.',
        ]);

        /** @var list<int> $ids */
        $ids = array_values(array_map('intval', (array) ($data['agents'] ?? [])));
        $profiles = $this->directory->findMany($ids);
        $agency = isset($data['agency']) && $data['agency'] !== '' ? $this->directory->agency((string) $data['agency']) : null;
        $matchMe = $ids === [] && ($agency === null || $agency->agency === null);
        if (! $matchMe && $profiles->isEmpty() && ($agency === null || $agency->agency === null)) {
            return back()->withErrors(['agents' => 'Pick at least one agent.'])->withInput();
        }

        $user = $request->user() instanceof User ? $request->user() : null;
        $suburb = $this->suburb((string) $data['suburb']);
        if ($matchMe && $suburb === null) {
            return back()->withErrors(['suburb' => 'Pick your suburb from the list as you type, so we can find the agents who cover it.'])->withInput();
        }
        $consents->record($matchMe ? 'main_appraisal_match' : 'main_appraisal_request', 'main_site', $request, $user?->id, mb_strtolower((string) $data['email']));
        $lead = [
            'name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => isset($data['phone']) ? (string) $data['phone'] : null,
            'address' => trim((string) $data['address']).', '.trim((string) $data['suburb']), 'suburb_id' => $suburb?->id,
            'property_type' => isset($data['property_type']) ? (string) $data['property_type'] : null,
            'timing' => isset($data['timing']) ? self::TIMINGS[(string) $data['timing']] : null,
            'message' => isset($data['message']) ? (string) $data['message'] : null,
        ];

        // "Match me with agents" (Sprint 29.5): every agent who covers the suburb; the first three to accept.
        if ($matchMe) {
            $match = $matches->open($suburb, $lead, $user);
            if ($match === null) {
                return back()->withErrors(['suburb' => "No agents on {$this->siteName()} cover {$suburb->label()} yet. Try a nearby suburb, or pick agents yourself."])->withInput();
            }

            return redirect()->route('main.appraisal.sent')->with('appraisal_matched', ['suburb' => $suburb->label(), 'agents' => $match->agents()->count()]);
        }

        $sentTo = [];
        if ($profiles->isNotEmpty()) {
            foreach ($profiles as $profile) {
                /** @var AgentProfile $profile */
                $agencyModel = Agency::query()->find($profile->agency_id);
                if ($agencyModel === null) {
                    continue;
                }
                $leads->directAppraisal($agencyModel, $profile->user_id, $lead, $user);
                $sentTo[] = $profile->user?->name.' ('.$agencyModel->name.')';
            }
        } elseif ($agency !== null && $agency->agency !== null) {
            $leads->directAppraisal($agency->agency, null, $lead, $user);
            $sentTo[] = $agency->agency->name;
        }

        return redirect()->route('main.appraisal.sent')->with('appraisal_sent_to', $sentTo);
    }

    public function sent(Request $request, Seo $seo): Response
    {
        $seo->set(['title' => 'Appraisal request sent', 'indexable' => false]);
        $sentTo = $request->session()->get('appraisal_sent_to');
        $matched = $request->session()->get('appraisal_matched');

        return Inertia::render('platform/appraisal-sent', [
            'sentTo' => is_array($sentTo) ? array_values(array_filter($sentTo, 'is_string')) : [],
            'matched' => is_array($matched) ? ['suburb' => (string) ($matched['suburb'] ?? ''), 'agents' => (int) ($matched['agents'] ?? 0)] : null,
            'places' => AppraisalMatch::places(),
        ]);
    }

    private function siteName(): string
    {
        return (string) config('soldly.brand.name', Brand::name());
    }

    /**
     * @return list<int>
     */
    private function ids(mixed $value): array
    {
        $parts = is_string($value) ? explode(',', $value) : (is_array($value) ? $value : []);

        return array_values(array_unique(array_filter(array_map(fn ($v) => is_numeric($v) ? (int) $v : 0, $parts), fn (int $v) => $v > 0)));
    }

    /** The suburb from "Manly 2095" or "Manly, NSW 2095", when it is one we know. */
    private function suburb(string $text): ?Suburb
    {
        ['name' => $name, 'postcode' => $postcode] = PlaceQuery::parse($text);
        if ($name === '') {
            return null;
        }
        $query = Suburb::query()->whereRaw('lower(name) = ?', [Str::lower($name)]);
        if ($postcode !== null) {
            $query->where('postcode', $postcode);
        }

        return $query->orderBy('id')->first();
    }
}
