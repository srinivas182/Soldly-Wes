<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Booking\BookingSetting;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Leads\SellerLeads;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Network\AgentSites;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\SitePages;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Notifications\StorefrontEnquiryReceived;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** A network agent's own page (Sprint 18.2), on the network's storefront or the agent's own domain. */
class AgentSiteController extends Controller
{
    public function __construct(private readonly CurrentStorefront $current, private readonly AgentSites $sites) {}

    public static function routes(): void
    {
        Route::get('agents/{slug}', [self::class, 'show'])->where('slug', '[a-z0-9-]+')->name('agent-site.show');
        Route::get('agents/{slug}/{page}', [self::class, 'subpage'])->where(['slug' => '[a-z0-9-]+', 'page' => '[a-z0-9-]+'])->name('agent-site.page'); // Sprint 33.2
        Route::post('agents/{slug}/contact', [self::class, 'contact'])->where('slug', '[a-z0-9-]+')->middleware('throttle:public-forms')->name('agent-site.contact');
    }

    public function show(Seo $seo, string $slug): Response
    {
        return $this->render($seo, $this->site($slug));
    }

    /** The agent's own domain shows their page at its home address. */
    public function render(Seo $seo, AgentSite $site, bool $ownDomain = false): Response
    {
        $page = $this->sites->page($site);
        $storefront = $this->current->get();
        $name = $site->user->name;
        // Sprint 33.2: once the agent publishes a page in the builder, visitors see that instead.
        $built = app(SiteBuilder::class)->live(SiteBuilder::forAgent($site), '');
        $seo->set([
            'title' => $name.($site->headline !== null ? ': '.$site->headline : ''),
            'description' => Str::limit(Str::squish($site->bio ?? "{$name}, real estate agent with {$storefront?->name}. Homes for sale, recent sales and verified reviews."), 160),
            'indexable' => true, 'canonical' => $ownDomain ? '/' : $site->path(),
        ])->addSchema(array_filter([
            '@type' => 'RealEstateAgent', 'name' => $name, 'image' => $page['agent']['photo_url'], 'telephone' => $page['agent']['phone'],
            'areaServed' => $page['agent']['areas'] ?: null, 'knowsLanguage' => $page['agent']['languages'] ?: null,
            'worksFor' => ['@type' => 'RealEstateAgent', 'name' => $storefront?->name],
            'aggregateRating' => $page['reviews']['count'] > 0 ? ['@type' => 'AggregateRating', 'ratingValue' => $page['reviews']['average'], 'reviewCount' => $page['reviews']['count']] : null,
        ], fn ($v) => $v !== null));
        if ($built !== null && is_array($built->published)) {
            return app(SitePages::class)->render($built, $built->published, storefront: $storefront);
        }

        $booking = BookingSetting::query()->where('agency_id', $site->agency_id)->where('user_id', $site->user_id)->value('enabled');

        return Inertia::render('storefront/agent-site', [...$page, 'own_domain' => $ownDomain, 'booking_url' => $booking === false ? null : $site->path().'/book']);
    }

    /** Another page of an agent's built website (Sprint 33.2). */
    public function subpage(string $slug, string $page): Response
    {
        $site = $this->site($slug);
        $built = app(SiteBuilder::class)->live(SiteBuilder::forAgent($site), $page);
        abort_if($built === null || ! is_array($built->published), 404);

        return app(SitePages::class)->render($built, $built->published, storefront: $this->current->get());
    }

    /** A message or appraisal request, straight to the agent's inbox. */
    public function contact(Request $request, string $slug): RedirectResponse
    {
        $site = $this->site($slug);
        $data = $request->validate([
            'kind' => ['required', 'in:message,appraisal'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'address' => ['required_if:kind,appraisal', 'nullable', 'string', 'max:200'],
            'message' => ['required_if:kind,message', 'nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'max:0'],
        ], ['phone.regex' => 'Enter a phone number, or leave it empty.', 'address.required_if' => 'Add the address of the home you\'d like appraised.', 'message.required_if' => 'Add your message.']);
        $appraisal = $data['kind'] === 'appraisal';
        $enquiry = Enquiry::acrossAgencies()->create([
            'agency_id' => $site->agency_id, 'assigned_to' => $site->user_id, 'source' => EnquirySource::Storefront, 'status' => EnquiryStatus::New,
            'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
            'message' => $appraisal ? trim('Appraisal request for '.$data['address'].".\n".($data['message'] ?? '')) : (string) $data['message'],
            'meta' => ['storefront' => $this->current->get()?->id, 'page' => $appraisal ? 'agent-appraisal' : 'agent-site', 'agent_site' => $site->id],
            'received_at' => now(),
        ]);
        $conversation = app(Inbox::class)->fromEnquiry($enquiry, null);
        $site->user->notify(new StorefrontEnquiryReceived($enquiry, $site->user->name.'\'s page'));
        // An appraisal request on an agent's own site is a seller prospect for that agent, like the agency site's (Sprint 50.1).
        if ($appraisal && $site->agency !== null) {
            app(SellerLeads::class)->directAppraisal($site->agency, $site->user_id, [
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'address' => (string) $data['address'], 'message' => $data['message'] ?? null,
            ], $request->user(), 'agent_site', $conversation->contact_id);
        }

        return back()->with('status', $appraisal ? 'Thanks. '.$site->user->name.' will be in touch to arrange your appraisal.' : 'Thanks, your message has been sent to '.$site->user->name.'.');
    }

    private function site(string $slug): AgentSite
    {
        $storefront = $this->current->get();
        abort_if($storefront === null, 404);
        $site = $this->sites->find($storefront, $slug);
        abort_if($site === null, 404);

        return $site;
    }
}
