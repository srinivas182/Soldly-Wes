<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Services\AgentServices;
use App\Domain\Contact\Phone;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\PlaceQuery;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Leads\SellerLeads;
use App\Domain\Shared\Consent\ConsentRecorder;
use App\Http\Controllers\Controller;
use App\Rules\HumanVerified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Sellers confirm their mobile to see an agent's services and fees (Sprint 35.6). */
class AgentServicesController extends Controller
{
    public function __construct(private readonly AgentDirectory $directory, private readonly AgentServices $services) {}

    public static function routes(): void
    {
        Route::post('agent/{slug}/services/code', [self::class, 'code'])->where('slug', '[0-9]+(-[a-z0-9-]*)?')->middleware('throttle:5,10')->name('main.agents.services.code');
        Route::post('agent/{slug}/services/verify', [self::class, 'verify'])->where('slug', '[0-9]+(-[a-z0-9-]*)?')->middleware('throttle:10,10')->name('main.agents.services.verify');
    }

    private function profile(string $slug): AgentProfile
    {
        $id = (int) Str::before($slug, '-');
        $profile = $id > 0 ? $this->directory->find($id) : null;
        abort_if($profile === null || $this->services->lines($profile) === [], 404);

        return $profile;
    }

    /** Step 1: their details, then a code to their mobile (or email while SMS isn't set up). */
    public function code(Request $request, string $slug, MobileVerification $mobiles): RedirectResponse
    {
        $profile = $this->profile($slug);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['required', 'string', 'max:32'], 'place' => ['required', 'string', 'max:80'], 'consent' => ['accepted'],
            'cf-turnstile-response' => [new HumanVerified($request->ip())],
        ], ['consent.accepted' => 'Tick the box so this agent can contact you.', 'place.required' => 'Enter your suburb or postcode.']);
        $via = $mobiles->send((string) $data['phone'], (string) $data['email']);
        $request->session()->put('agent_services_pending', ['profile' => $profile->id, 'name' => (string) $data['name'], 'email' => (string) $data['email'],
            'phone' => (string) Phone::normalise((string) $data['phone']), 'place' => (string) $data['place']]);

        return back()->with('services_code', $via);
    }

    /** Step 2: the code. The agent gets a verified seller lead; the seller sees the services. */
    public function verify(Request $request, string $slug, MobileVerification $mobiles, SellerLeads $leads, ConsentRecorder $consents): RedirectResponse
    {
        $profile = $this->profile($slug);
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        /** @var array{profile: int, name: string, email: string, phone: string, place: string}|null $pending */
        $pending = $request->session()->get('agent_services_pending');
        if ($pending === null || $pending['profile'] !== $profile->id) {
            throw ValidationException::withMessages(['code' => 'Ask for a code first.']);
        }
        if (! $mobiles->check($pending['phone'], (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $request->session()->forget('agent_services_pending');
        $consents->record('agent_services', 'main_site', $request, null, mb_strtolower($pending['email']));
        $agency = Agency::query()->find($profile->agency_id);
        if ($agency !== null) {
            $leads->servicesView($agency, $profile->user_id, [...$pending, 'suburb_id' => $this->suburb($pending['place'])?->id]);
        }
        $this->services->unlock($request, $profile);

        return back();
    }

    private function suburb(string $place): ?Suburb
    {
        $place = trim($place);
        if (preg_match('/^\d{4}$/', $place) === 1) {
            return Suburb::query()->where('postcode', $place)->orderBy('id')->first();
        }
        ['name' => $name, 'postcode' => $postcode] = PlaceQuery::parse($place);

        return $name === '' ? null : Suburb::query()->whereRaw('lower(name) = ?', [Str::lower($name)])->when($postcode, fn ($q, $p) => $q->where('postcode', $p))->orderBy('id')->first();
    }
}
