<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Domain\Marketing\Notifications\NewEnquiryReceived;
use App\Domain\Partners\Partners;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreEnquiryRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Demo and trial requests from agencies, and questions from the contact page.
 */
class EnquiryController extends Controller
{
    /** Book a demo or start a free trial (checkout arrives in Sprint 2). */
    public function demo(): Response
    {
        $intent = request()->query('intent') === 'trial' ? 'trial' : 'demo';
        $plan = request()->query('plan');

        return Inertia::render('platform/demo', [
            'intent' => $intent,
            'plan' => is_string($plan) ? $plan : null,
        ]);
    }

    public function store(StoreEnquiryRequest $request, Funnel $funnel): RedirectResponse
    {
        // Bots that fill the hidden field get the same answer as people, but nothing is saved.
        if ($request->boolean('honeypot_hit')) {
            return back()->with('status', 'enquiry-sent');
        }

        $enquiry = PartnerEnquiry::query()->create([
            ...$request->enquiryData(),
            'ip_address' => $request->ip(),
        ]);

        Notification::route('mail', (string) config('soldly.contact.enquiries_email'))
            ->notify(new NewEnquiryReceived($enquiry));

        // A lead for the partner whose link they came from (Sprint 40.1).
        $partner = app(Partners::class)->fromRequest($request);
        if ($partner !== null && $enquiry->type === EnquiryType::Partner) {
            app(Partners::class)->lead($partner, 'demo', $enquiry->name, $enquiry->email);
        }

        if ($request->input('type') === 'partner') {
            $funnel->record($request, 'demo_requested');
        }

        return back()->with('status', 'enquiry-sent');
    }
}
