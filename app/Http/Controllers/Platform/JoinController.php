<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Onboarding\AbnLookup;
use App\Domain\Agency\Onboarding\AgencySignUp;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Identity\EmailCodes\EmailCode;
use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Partners\Partners;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\SitePages;
use App\Domain\Site\Templates\SiteTemplate;
use App\Domain\Site\Templates\SiteTemplates;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentAgency;
use App\Models\User;
use App\Rules\HumanVerified;
use App\Rules\ValidAbn;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Start free trial" for agencies: choose a plan, check the ABN, record the licence, and land
 * in the back office on a card-free trial.
 */
class JoinController extends Controller
{
    public function create(Request $request, AbnLookup $abn): Response
    {
        return $this->form($request, $abn, AgencyPlan::FOR_AGENCIES);
    }

    /** Sign-up for a licensed agent who trades in their own name (Sprint 69.2): the same steps, for one person. */
    public function createSolo(Request $request, AbnLookup $abn): Response
    {
        return $this->form($request, $abn, AgencyPlan::FOR_SOLO);
    }

    private function form(Request $request, AbnLookup $abn, string $audience): Response
    {
        $plans = AgencyPlan::query()->where('audience', $audience)->purchasable()->ordered()->get();
        $selected = $plans->firstWhere('slug', $request->query('plan')) ?? $plans->firstWhere('highlighted', true) ?? $plans->first();

        return Inertia::render('platform/join', [
            'plans' => $plans->map->toPublicArray()->values(),
            'selectedPlan' => $selected?->slug,
            'interval' => $request->query('interval') === 'year' ? 'year' : 'month',
            'states' => Suburb::STATES,
            'abnLookup' => $abn->configured(),
            'solo' => $audience === AgencyPlan::FOR_SOLO,
            'signedIn' => $request->user() !== null,
            'refCode' => is_string($request->cookie(Partners::COOKIE)) ? $request->cookie(Partners::COOKIE) : null, // Sprint 40.1
            // Sprint 51.6: the web address and the website, chosen at sign-up.
            'addressBase' => (string) config('soldly.domains.storefront_base'),
            'selectedTemplate' => is_string($request->query('design')) ? $request->query('design') : null, // chosen from a full-page preview (Sprint 51.11)
            'templates' => SiteTemplate::query()->where('active', true)->where('builtin', true)->ordered()->get()->map(fn (SiteTemplate $t) => [
                'key' => $t->key,
                'name' => $t->name,
                'description' => $t->description,
                'image' => '/images/site-templates/previews/'.$t->key.'.jpg',
                'plans' => $plans->filter(fn (AgencyPlan $p) => $p->allowed_templates === null || in_array($t->key, $p->allowed_templates, true))->pluck('slug')->values(),
            ])->values(),
        ]);
    }

    /**
     * A website design, full page, before signing up (Sprint 51.11, owner 21 Dec 2026: "should have preview for every
     * template, open url to check preview and choose"). Filled in with the agency name they typed, and SoldSolo's own
     * homes for sale as examples. Not indexed.
     */
    public function previewTemplate(Request $request, string $template, SitePages $pages): \Symfony\Component\HttpFoundation\Response
    {
        $model = SiteTemplate::query()->where('key', $template)->where('active', true)->where('builtin', true)->firstOrFail();
        $name = trim((string) $request->query('name', ''));
        $house = Storefront::query()->where('is_house', true)->first();
        $sample = new Storefront(['name' => $name !== '' ? mb_substr($name, 0, 80) : 'Your agency', 'slug' => 'preview', 'primary_color' => $house?->primary_color]);
        // Sample contact details, so the wording reads right; their own replace them at sign-up.
        $sample->setRelation('agency', new Agency(['name' => $sample->name, 'phone' => '02 9000 0000', 'email' => 'hello@youragency.com.au']));
        ['sections' => $sections] = app(SiteTemplates::class)->previewHome(SiteBuilder::forStorefront($house ?? $sample), $sample, $model->key);
        $page = new SitePage(['site' => 'platform', 'slug' => '', 'title' => "{$model->name} design"]);

        $response = $pages->render($page, ['sections' => $sections, 'seo' => ['title' => "{$model->name} design preview", 'description' => ''], 'look' => $model->key], preview: true, storefront: $house)
            ->with('design', ['key' => $model->key, 'name' => $model->name, 'agency' => $sample->name])
            ->toResponse($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /** The live web address check while they type (Sprint 51.6). */
    public function address(Request $request, AgencySignUp $signUp): JsonResponse
    {
        $data = $request->validate(['slug' => ['nullable', 'string', 'max:80'], 'name' => ['nullable', 'string', 'max:120']]);

        return response()->json($signUp->check((string) ($data['slug'] ?? ''), (string) ($data['name'] ?? '')));
    }

    /** Live ABN check while the form is being filled in. */
    public function abn(Request $request, AbnLookup $lookup): JsonResponse
    {
        $value = (string) $request->query('abn', '');
        $valid = AbnLookup::normalise($value) !== null;

        return response()->json([
            'valid' => $valid,
            'details' => $valid ? $lookup->lookup($value)?->toArray() : null,
        ]);
    }

    /** Emails the sign-up code to the work email, before anything is created (Sprint 53.2). */
    public function sendCode(Request $request, EmailCode $codes): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'name' => ['nullable', 'string', 'max:255'], // Sprint 53.7: the code email greets them by name
        ], ['email.unique' => 'There is already an account with this email. Sign in instead.']);
        $codes->send($data['email'], 'signup', $data['name'] ?? null);

        return response()->json(['sent' => true, 'minutes' => EmailCode::MINUTES, 'test_code' => $codes->testCodeWorks()]);
    }

    /** "Welcome to Soldly": the page straight after sign-up (Sprint 53.2, owner test 1d). */
    public function thanks(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $agency = $user?->agencies()->with(['storefront', 'subscription.plan'])->latest('agencies.created_at')->first();
        if ($agency === null) {
            return redirect('/dashboard');
        }

        return Inertia::render('platform/join-thanks', [
            'name' => Str::before((string) $user->name, ' '),
            'agency' => $agency->name,
            'url' => $agency->storefront?->url(),
            'plan' => $agency->subscription?->plan->name,
            'trialEnds' => $agency->subscription?->trial_ends_at?->timezone('Australia/Sydney')->format('j F Y'),
            'email' => $user->email,
            'solo' => $agency->isSolo(), // Sprint 69.2
        ]);
    }

    public function store(Request $request, AbnLookup $lookup, AgencySignUp $signUp, Funnel $funnel, EmailCode $codes): RedirectResponse
    {
        return $this->signUp($request, $lookup, $signUp, $funnel, $codes, AgencyPlan::FOR_AGENCIES);
    }

    /** A solo agent's sign-up (Sprint 69.2): one person, a solo plan, and a licence to trade in their own name. */
    public function storeSolo(Request $request, AbnLookup $lookup, AgencySignUp $signUp, Funnel $funnel, EmailCode $codes): RedirectResponse
    {
        return $this->signUp($request, $lookup, $signUp, $funnel, $codes, AgencyPlan::FOR_SOLO);
    }

    private function signUp(Request $request, AbnLookup $lookup, AgencySignUp $signUp, Funnel $funnel, EmailCode $codes, string $audience): RedirectResponse
    {
        $solo = $audience === AgencyPlan::FOR_SOLO;
        if ($request->filled('website')) {
            return back(); // honeypot
        }

        $guest = $request->user() === null;
        $data = $request->validate([
            'plan' => ['required', Rule::exists('agency_plans', 'slug')->where(fn ($q) => $q->where('active', true)->where('price_on_application', false)->where('audience', $audience))],
            // A solo agent confirms their licence lets them trade in their own name; HQ checks it like any agency's.
            ...($solo ? ['own_licence' => ['accepted']] : []),
            'sre_feed' => ['sometimes', 'boolean'], // Sprint 38.1
            'ref' => ['nullable', 'string', 'max:16'], // a partner's code (Sprint 40.1)
            'interval' => ['required', Rule::enum(BillingInterval::class)],
            'agency_name' => ['required', 'string', 'max:120'],
            'abn' => ['required', new ValidAbn],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'gst_registered' => ['boolean'],
            'licence_number' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-\/ ]+$/'],
            'licence_state' => ['required', Rule::in(Suburb::STATES)],
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9 +()\-]{8,}$/'],
            'terms' => ['accepted'],
            // Sprint 51.6: the web address, the website and the team size they priced.
            'slug' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/'],
            'template' => ['nullable', 'string', Rule::exists('site_templates', 'key')->where('active', true)],
            'agents' => ['nullable', 'integer', 'min:1', 'max:500'],
            'agents_pay' => ['nullable', Rule::in([AgencyMembership::PAID_BY_AGENCY, AgencyMembership::PAID_BY_AGENT])], // Sprint 53.6
            ...($guest ? [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
                'password' => ['required', 'confirmed', Password::defaults()],
                'cf-turnstile-response' => [new HumanVerified($request->ip())],
                'email_code' => ['required', 'string', 'max:12'], // Sprint 53.2: confirmed before the account is made
            ] : []),
        ], [
            'terms.accepted' => 'Please accept the terms to start your trial.',
            'own_licence.accepted' => 'Solo plans are for agents licensed to trade in their own name. Please confirm your licence allows this.',
            'licence_number.regex' => 'Use letters, numbers, spaces, dashes or slashes only.',
            'phone.regex' => 'Please enter a valid phone number.',
            'slug.regex' => 'Use lower-case letters, numbers and dashes.',
            'email_code.required' => 'Enter the 6-digit code we emailed you.',
        ]);
        if ($guest && ! $codes->check((string) $data['email'], (string) $data['email_code'], 'signup')) {
            return back()->withErrors(['email_code' => 'That code isn’t right or has expired. Check the email, or send a new code.'])->withInput();
        }
        if (is_string($data['slug'] ?? null) && ! $signUp->available($data['slug'])) {
            return back()->withErrors(['slug' => $signUp->check($data['slug'], $data['agency_name'])['reason'] ?? 'That web address is taken.'])->withInput();
        }

        $details = $lookup->lookup($data['abn']);
        if ($details !== null && ! $details->active) {
            return back()->withErrors(['abn' => 'The Australian Business Register shows this ABN as cancelled. Please check it.'])->withInput();
        }

        if ($guest) {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save(); // Sprint 53.2: the emailed code confirmed it
            event(new Registered($user));
            Auth::login($user);
        } else {
            $user = $request->user();
        }

        $agency = $signUp->handle($user, [
            'name' => $data['agency_name'],
            'phone' => $data['phone'],
            'abn' => $data['abn'],
            'legal_name' => $data['legal_name'] ?? null,
            'gst_registered' => (bool) ($data['gst_registered'] ?? false),
            'licence_number' => $data['licence_number'],
            'licence_state' => $data['licence_state'],
            'slug' => $data['slug'] ?? null,
            'template' => $data['template'] ?? null,
            'agents_pay' => $solo ? AgencyMembership::PAID_BY_AGENCY : ($data['agents_pay'] ?? AgencyMembership::PAID_BY_AGENCY),
        ], AgencyPlan::query()->where('slug', $data['plan'])->firstOrFail(), BillingInterval::from($data['interval']), $details);

        // Auto-publish to socialrealestate.ai (Sprint 38.1): ticked by default, and only switched on
        // here while the feed is free on the plan, so sign-up never adds a charge.
        $plan = AgencyPlan::query()->where('slug', $data['plan'])->firstOrFail();
        if ($request->boolean('sre_feed', true) && $plan->sre_feed_monthly_cents === 0 && $plan->sre_feed_yearly_cents === 0) {
            app(AgencyBilling::class)->setSreFeed($agency, true, $user);
        }

        // The partner who brought them (Sprint 40.1): an earlier lead, the code they typed, or the link they came from.
        $partners = app(Partners::class);
        $partners->agencySignedUp($agency, $partners->fromRequest($request, is_string($data['ref'] ?? null) ? $data['ref'] : null), $user->email);

        $request->session()->put(SetCurrentAgency::SESSION_KEY, $agency->id);
        $funnel->record($request, $solo ? 'solo_trial_started' : 'agency_trial_started');

        $request->session()->put('signup.agents', $solo || ($data['agents_pay'] ?? null) === AgencyMembership::PAID_BY_AGENT ? 1 : (int) ($data['agents'] ?? 1));

        return to_route('agencies.join.thanks'); // Sprint 53.2: the thank-you page, then the welcome page (51.6)
    }
}
