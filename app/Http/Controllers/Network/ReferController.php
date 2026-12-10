<?php

namespace App\Http\Controllers\Network;

use App\Domain\Marketing\Seo\Seo;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\Referral;
use App\Domain\Network\NetworkMembers;
use App\Domain\Network\Referrals;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "Refer someone" on a network's storefront (Sprint 18.3): anyone can pass on a buyer, seller or landlord. */
class ReferController extends Controller
{
    public function __construct(private readonly CurrentStorefront $current, private readonly NetworkMembers $members) {}

    public static function routes(): void
    {
        Route::get('refer', [self::class, 'show'])->name('network.refer');
        Route::post('refer', [self::class, 'store'])->middleware('throttle:public-forms')->name('network.refer.store');
    }

    public function show(Seo $seo): Response
    {
        $network = $this->network();
        $seo->set(['title' => 'Refer someone', 'description' => 'Know someone buying, selling or renting out a home? Refer them to '.$network->agency->name.'.', 'indexable' => true, 'canonical' => '/refer']);

        return Inertia::render('storefront/refer', ['network' => $network->agency->name, 'fees' => ['buyer' => $network->referralFee('buyer'), 'seller' => $network->referralFee('seller'), 'landlord' => $network->referralFee('landlord')]]);
    }

    public function store(Request $request, Referrals $referrals): RedirectResponse
    {
        $network = $this->network();
        $data = $request->validate([
            'your_name' => ['required', 'string', 'max:120'], 'your_email' => ['required', 'email', 'max:190'],
            'kind' => ['required', Rule::in(array_keys(Referral::KINDS))], 'client_name' => ['required', 'string', 'max:120'],
            'client_email' => ['nullable', 'email', 'max:190', 'required_without:client_phone'], 'client_phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:200'], 'notes' => ['nullable', 'string', 'max:2000'], 'consent' => ['accepted'], 'website' => ['nullable', 'max:0'],
        ], ['consent.accepted' => 'Confirm they agreed to be contacted.', 'client_email.required_without' => 'Add their email or phone number.']);
        $referrals->make($network, $data, null, ['name' => $data['your_name'], 'email' => $data['your_email']]);

        return back()->with('status', 'Thanks for the referral. We\'ll let you know when an agent takes it on.');
    }

    private function network(): Network
    {
        $storefront = $this->current->get();
        abort_if($storefront === null || $storefront->agency_id === null, 404);
        $network = $this->members->enabledFor($storefront->agency_id);
        abort_if($network === null, 404);

        return $network->load('agency');
    }
}
