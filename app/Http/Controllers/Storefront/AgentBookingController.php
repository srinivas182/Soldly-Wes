<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\AgentTools\AgentTools;
use App\Domain\Booking\Booking;
use App\Domain\Booking\Bookings;
use App\Domain\Booking\BookingSetting;
use App\Domain\Booking\BookingSlots;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Network\AgentSites;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "Book a time" with an agent, on their website (Sprint 33.3). */
class AgentBookingController extends Controller
{
    public function __construct(private readonly CurrentStorefront $current, private readonly AgentSites $sites, private readonly BookingSlots $slots) {}

    public static function routes(): void
    {
        Route::get('agents/{slug}/book', [self::class, 'show'])->where('slug', '[a-z0-9-]+')->name('agent-site.book');
        Route::post('agents/{slug}/book', [self::class, 'store'])->where('slug', '[a-z0-9-]+')->middleware('throttle:public-forms')->name('agent-site.book.store');
    }

    public function show(Request $request, Seo $seo, string $slug): Response
    {
        $site = $this->site($slug);
        [$agent, $setting, $cover] = $this->who($site);
        $kinds = array_values(array_intersect(array_keys(Booking::KINDS), $setting->enabled ? $setting->kinds : []));
        $kind = in_array($request->query('kind'), $kinds, true) ? (string) $request->query('kind') : ($kinds[0] ?? null);
        $seo->set(['title' => 'Book a time with '.$agent->name, 'indexable' => true, 'canonical' => $site->path().'/book']);

        return Inertia::render('storefront/agent-booking', [
            'agent' => ['name' => $agent->name, 'site_path' => $site->path()],
            'away' => $cover ? ['name' => $site->user->name, 'until' => AgentSetting::query()->where('agency_id', $site->agency_id)->where('user_id', $site->user_id)->value('away_until')] : null,
            'kinds' => array_map(fn (string $k) => ['key' => $k, 'label' => Booking::KINDS[$k], 'minutes' => Booking::MINUTES[$k]], $kinds),
            'kind' => $kind,
            'days' => $kind !== null ? $this->slots->for($setting, $kind) : [],
            'timezone' => $setting->timezone,
            'book_url' => $site->path().'/book',
        ]);
    }

    public function store(Request $request, Bookings $bookings, string $slug): RedirectResponse
    {
        $site = $this->site($slug);
        [$agent, $setting] = $this->who($site);
        $data = $request->validate([
            'kind' => ['required', Rule::in($setting->enabled ? $setting->kinds : [])],
            'starts_at' => ['required', 'date'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'mobile' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'address' => ['required_if:kind,appraisal', 'nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'max:0'],
        ], ['mobile.regex' => 'Enter a mobile number, or leave it empty.', 'address.required_if' => 'Add the address of the home to appraise.']);
        $booking = $bookings->book($agent, $site->agency_id, (string) $data['kind'], Carbon::parse((string) $data['starts_at']), [
            'name' => (string) $data['name'], 'email' => (string) $data['email'], 'mobile' => $data['mobile'] ?? null, 'address' => $data['address'] ?? null, 'notes' => $data['notes'] ?? null,
        ]);

        return redirect('/bookings/'.$booking->token)->with('status', 'You’re booked. We’ve emailed you the details.');
    }

    private function site(string $slug): AgentSite
    {
        $storefront = $this->current->get();
        abort_if($storefront === null, 404);
        $site = $this->sites->find($storefront, $slug);
        abort_if($site === null, 404);
        abort_unless(app(AgentTools::class)->enabled($site->agency_id, $site->user_id, 'booking'), 404); // switched off (Sprint 33.9)

        return $site;
    }

    /**
     * Who takes the booking: the agent, or the colleague covering while they're away.
     *
     * @return array{0: User, 1: BookingSetting, 2: bool}
     */
    private function who(AgentSite $site): array
    {
        $away = AgentSetting::query()->where('agency_id', $site->agency_id)->where('user_id', $site->user_id)->first();
        if ($away !== null && ! $away->available() && $away->cover_user_id !== null && ($cover = User::query()->find($away->cover_user_id)) !== null) {
            $setting = $this->slots->settings($site->agency_id, $cover->id);
            if ($setting->enabled) {
                return [$cover, $setting, true];
            }
        }

        return [$site->user, $this->slots->settings($site->agency_id, $site->user_id), false];
    }
}
