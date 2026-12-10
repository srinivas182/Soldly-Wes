<?php

namespace App\Http\Controllers\Network;

use App\Domain\Marketing\Seo\Seo;
use App\Domain\Network\LicenceRules;
use App\Domain\Network\Models\MembershipType;
use App\Domain\Network\Models\Network;
use App\Domain\Network\NetworkMembers;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "Join our network" on a network's storefront (Sprint 18.1): what membership costs, and the application. */
class JoinController extends Controller
{
    public function __construct(private readonly CurrentStorefront $current, private readonly NetworkMembers $members) {}

    public static function routes(): void
    {
        Route::get('join-our-network', [self::class, 'show'])->name('network.join');
        Route::post('join-our-network', [self::class, 'apply'])->middleware('throttle:public-forms')->name('network.apply');
    }

    public function show(Seo $seo): Response
    {
        $network = $this->network();
        $seo->set(['title' => 'Join our network', 'description' => 'Join '.$network->agency->name.' as an independent agent: what membership includes, what it costs and how to apply.', 'indexable' => true, 'canonical' => '/join-our-network']);

        return Inertia::render('storefront/network-join', [
            'network' => ['name' => $network->agency->name, 'intro' => $network->intro],
            'types' => MembershipType::query()->where('agency_id', $network->agency_id)->where('active', true)->orderBy('position')->orderBy('id')->get()->map->toPublicArray()->values(),
            'states' => collect(LicenceRules::states($network->agency_id))->map(fn (array $s, string $code) => ['code' => $code, 'name' => $s['name'], 'own' => $s['own'], 'registered' => $s['registered']])->values(),
            'licensed_states' => $network->licensees()->pluck('state')->values(),
            'ref' => is_string(request()->query('ref')) ? Str::limit(request()->query('ref'), 12, '') : null,
        ]);
    }

    public function apply(Request $request): RedirectResponse
    {
        $network = $this->network();
        $data = $request->validate([
            'membership_type_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'mobile' => ['required', 'string', 'max:30', 'regex:/^[0-9 +()-]{8,}$/'],
            'state' => ['required', Rule::in(array_keys(LicenceRules::states($network->agency_id)))],
            'licence_basis' => ['required', Rule::in(['own', 'registered'])],
            'licence_kind' => ['required', 'string', 'max:40'],
            'licence_number' => ['required', 'string', 'max:40'],
            'licence_expires_at' => ['required', 'date', 'after:today'],
            'other_agency' => ['nullable', 'string', 'max:160'],
            'abn' => ['nullable', 'string', 'regex:/^[0-9 ]{11,14}$/'],
            'pi_insurer' => ['nullable', 'string', 'max:120'],
            'pi_expires_at' => ['nullable', 'date', 'after:today'],
            'agree' => ['accepted'],
            'ref' => ['nullable', 'string', 'max:12'],
        ], [
            'licence_expires_at.after' => 'Your licence must be current to apply.',
            'agree.accepted' => 'Please confirm your details are correct.',
            'mobile.regex' => 'Enter a mobile number.',
            'abn.regex' => 'An ABN is 11 digits.',
        ]);
        $this->members->apply($network, $data);

        return back()->with('status', 'Thanks for applying. The network will check your licence and be in touch, usually within a few business days.');
    }

    private function network(): Network
    {
        $storefront = $this->current->get();
        abort_if($storefront === null || $storefront->agency_id === null, 404);
        $network = $this->members->enabledFor($storefront->agency_id);
        abort_if($network === null || ! $network->join_open, 404);

        return $network->load('agency');
    }
}
