<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Storefront\Branding\StorefrontEditor;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Notifications\StorefrontEnquiryReceived;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A storefront's own pages: the team, about and contact.
 */
class StorefrontPageController extends Controller
{
    public function __construct(private readonly CurrentStorefront $current) {}

    public function team(Seo $seo, StorefrontEditor $editor): Response
    {
        $storefront = $this->storefront();
        $team = $editor->team($storefront, true);
        abort_if($team === [], 404);
        $seo->set(['title' => 'Our team', 'description' => "Meet the team at {$storefront->name}.", 'indexable' => true, 'canonical' => '/our-team']);

        return Inertia::render('storefront/team', ['team' => $team]);
    }

    public function about(Seo $seo): Response
    {
        $storefront = $this->storefront();
        abort_if($storefront->about === null || $storefront->about === '', 404);
        $seo->set(['title' => 'About us', 'description' => Str::limit(Str::squish($storefront->about), 160), 'indexable' => true, 'canonical' => '/about-us']);

        return Inertia::render('storefront/about', ['about' => $storefront->about, 'hero_url' => $storefront->heroUrl()]);
    }

    /** Scam advice for sellers, buyers and renters (Sprint 17.6). */
    public function safety(Seo $seo): Response
    {
        $this->storefront();
        $seo->set(['title' => 'Staying safe from scams', 'description' => 'How to spot and stop scams when you buy, sell or rent a home: deposits, fake buyers, fake listings and fake landlords.', 'indexable' => true, 'canonical' => '/staying-safe']);

        return Inertia::render('storefront/safety');
    }

    public function contact(Seo $seo): Response
    {
        $storefront = $this->storefront();
        $seo->set(['title' => 'Contact us', 'description' => "Get in touch with {$storefront->name}.", 'indexable' => true, 'canonical' => '/contact-us']);

        return Inertia::render('storefront/contact');
    }

    public function contactStore(Request $request): RedirectResponse
    {
        $storefront = $this->storefront();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'message' => ['required', 'string', 'max:2000'],
            'website' => ['nullable', 'max:0'], // honeypot
        ], ['phone.regex' => 'Enter a phone number, or leave it empty.', 'website.max' => 'Something went wrong. Please try again.']);

        $enquiry = Enquiry::acrossAgencies()->create([
            'agency_id' => $storefront->agency_id,
            'source' => EnquirySource::Storefront,
            'status' => EnquiryStatus::New,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'message' => $data['message'],
            'meta' => ['storefront' => $storefront->id, 'page' => 'contact'],
            'received_at' => now(),
        ]);

        $agency = $storefront->agency;
        if ($agency !== null) {
            app(Inbox::class)->fromEnquiry($enquiry, null); // the agency's inbox (Sprint 6.1)
            Notification::send($agency->principals(), new StorefrontEnquiryReceived($enquiry, $storefront->name));
        } else {
            Notification::route('mail', (string) config('soldly.support_email'))->notify(new StorefrontEnquiryReceived($enquiry, $storefront->name));
        }

        return back()->with('status', 'Thanks, your message has been sent. You will hear back by email.');
    }

    private function storefront(): Storefront
    {
        $storefront = $this->current->get();
        abort_if($storefront === null, 404);

        return $storefront;
    }
}
