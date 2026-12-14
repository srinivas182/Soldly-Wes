<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Mcs\McsCard;
use App\Domain\Mcs\McsPartner;
use App\Domain\Mcs\McsResearch;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: the MCS partner card's settings and cards (Sprint 35.3). */
class McsController extends Controller
{
    public function __construct(private readonly McsPartner $mcs) {}

    /** Inside the admin group; changes are for super admins. */
    public static function routes(): void
    {
        Route::get('mcs', [self::class, 'index'])->name('mcs.index');
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::post('mcs/settings', [self::class, 'settings'])->name('mcs.settings');
            Route::post('mcs/cards', [self::class, 'storeCard'])->name('mcs.cards.store');
            Route::put('mcs/cards/{card}', [self::class, 'updateCard'])->whereNumber('card')->name('mcs.cards.update');
            Route::delete('mcs/cards/{card}', [self::class, 'destroyCard'])->whereNumber('card')->name('mcs.cards.destroy');
            // Tailored cards (Sprint 35.4)
            Route::put('mcs/angles/{angle}', [self::class, 'angle'])->whereNumber('angle')->name('mcs.angles.update');
            Route::post('mcs/angles', [self::class, 'storeAngle'])->name('mcs.angles.store');
            Route::post('mcs/profiles/{profile}/review', [self::class, 'review'])->whereNumber('profile')->name('mcs.profiles.review');
        });
    }

    public function index(): Response
    {
        $s = $this->mcs->settings();
        $counts = DB::table('mcs_events')->where('created_at', '>=', now()->subDays(30))->groupBy('event')->selectRaw('event, count(*) as n')->pluck('n', 'event');

        return Inertia::render('admin/mcs', [
            'settings' => [...$s, 'webhook_url' => rtrim((string) config('app.url'), '/').'/webhooks/mcs/booking/'.$s['webhook_secret']],
            'cards' => McsCard::query()->orderBy('id')->get(['id', 'angle', 'headline', 'body', 'cta', 'active', 'ab_group', 'ab_retired_at']),
            'last30' => $counts,
            'banned' => McsPartner::BANNED,
            // Tailored cards (Sprint 35.4): themes, the cards waiting for HQ, and the latest cards shown.
            'angles' => DB::table('mcs_angles')->orderBy('sort')->get(['id', 'key', 'name', 'description', 'mode']),
            'queue' => DB::table('mcs_profiles')->join('users', 'users.id', '=', 'mcs_profiles.user_id')->whereIn('mcs_profiles.status', ['pending', 'blocked'])
                ->where('mcs_profiles.generated_at', '>=', now()->subDays(45))->orderByRaw("case when mcs_profiles.status = 'pending' then 0 else 1 end")->latest('mcs_profiles.generated_at')->limit(100)
                ->get(['mcs_profiles.id', 'users.name', 'mcs_profiles.profile', 'mcs_profiles.angle', 'mcs_profiles.milestone', 'mcs_profiles.headline', 'mcs_profiles.body', 'mcs_profiles.status', 'mcs_profiles.blocked_reason']),
            'recent' => DB::table('mcs_events')->join('users', 'users.id', '=', 'mcs_events.user_id')->leftJoin('mcs_profiles', 'mcs_profiles.id', '=', 'mcs_events.profile_id')
                ->leftJoin('mcs_cards', 'mcs_cards.id', '=', 'mcs_events.card_id')->where('mcs_events.event', 'shown')->latest('mcs_events.id')->limit(50)
                ->get(['mcs_events.created_at', 'users.name', 'mcs_events.angle', DB::raw('coalesce(mcs_profiles.headline, mcs_cards.headline) as headline'), DB::raw('coalesce(mcs_profiles.body, mcs_cards.body) as body')]),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['boolean'], 'website' => ['required', 'url', 'starts_with:https://'], 'booking_url' => ['nullable', 'url', 'starts_with:https://'],
            'promise' => ['required', 'string', 'max:200'], 'about' => ['required', 'string', 'max:1000'], 'case_studies' => ['nullable', 'string', 'max:3000'],
            'cadence_days' => ['required', 'integer', 'min:14', 'max:60'], 'quiet_days' => ['required', 'integer', 'min:0', 'max:60'],
            'weekly_rate_low' => ['required', 'integer', 'min:100', 'max:100000'], 'weekly_rate_high' => ['required', 'integer', 'gte:weekly_rate_low', 'max:100000'],
            'banned_extra' => ['nullable', 'string', 'max:1000'], 'ab_min_shown' => ['sometimes', 'integer', 'min:20', 'max:10000'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'], 'logo_dark' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);
        $hits = $this->mcs->banned($data['promise'].' '.$data['about'].' '.($data['case_studies'] ?? ''));
        if ($hits !== []) {
            return back()->withErrors(['about' => 'MCS wording can\'t offer what '.Brand::name().' sells. Remove: '.implode(', ', $hits).'.']);
        }
        foreach (['logo', 'logo_dark'] as $key) {
            $file = $request->file($key);
            if ($file instanceof UploadedFile) {
                $data[$key] = Storage::disk('public')->url((string) $file->store('mcs', 'public'));
            } else {
                unset($data[$key]);
            }
        }
        $this->mcs->save($data, $this->authUser($request));

        return back()->with('status', 'MCS settings saved.');
    }

    public function storeCard(Request $request): RedirectResponse
    {
        $this->mcs->saveCard(null, $this->cardData($request));

        return back()->with('status', 'Card added.');
    }

    public function updateCard(Request $request, int $card): RedirectResponse
    {
        $this->mcs->saveCard(McsCard::query()->findOrFail($card), $this->cardData($request));

        return back()->with('status', 'Card saved.');
    }

    public function destroyCard(int $card): RedirectResponse
    {
        McsCard::query()->findOrFail($card)->delete();

        return back();
    }

    public function angle(Request $request, int $angle): RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', 'in:review,auto,paused'], 'name' => ['sometimes', 'string', 'max:80'], 'description' => ['sometimes', 'string', 'max:300']]);
        if (isset($data['description']) && $this->mcs->banned($data['description']) !== []) {
            return back()->withErrors(['description' => 'A theme can\'t offer what '.Brand::name().' sells.']);
        }
        DB::table('mcs_angles')->where('id', $angle)->update([...$data, 'updated_at' => now()]);

        return back()->with('status', 'Theme saved.');
    }

    public function storeAngle(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'description' => ['required', 'string', 'max:300']]);
        if ($this->mcs->banned($data['name'].' '.$data['description']) !== []) {
            return back()->withErrors(['description' => 'A theme can\'t offer what '.Brand::name().' sells.']);
        }
        DB::table('mcs_angles')->insert(['key' => Str::slug($data['name'], '_').'_'.Str::lower(Str::random(4)), 'name' => $data['name'],
            'description' => $data['description'], 'mode' => 'review', 'sort' => (int) DB::table('mcs_angles')->max('sort') + 1, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'Theme added. Every card in it waits for your review until you switch it to automatic.');
    }

    public function review(Request $request, int $profile, McsResearch $research): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,block'], 'headline' => ['nullable', 'string', 'max:120'], 'body' => ['nullable', 'string', 'max:400']]);
        $research->review($profile, (string) $data['decision'], $data['headline'] ?? null, $data['body'] ?? null, $this->authUser($request));

        return back();
    }

    /** @return array{headline: string, body: string, cta: string, angle: string, active: bool, ab_against: int|null} */
    private function cardData(Request $request): array
    {
        $data = $request->validate(['headline' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:400'], 'cta' => ['nullable', 'string', 'max:40'],
            'angle' => ['nullable', 'string', 'max:40'], 'active' => ['boolean'], 'ab_against' => ['nullable', 'integer', 'exists:mcs_cards,id']]);

        return ['headline' => (string) $data['headline'], 'body' => (string) $data['body'], 'cta' => (string) ($data['cta'] ?? 'Book a free call'),
            'angle' => (string) ($data['angle'] ?? 'general'), 'active' => (bool) ($data['active'] ?? true), 'ab_against' => isset($data['ab_against']) ? (int) $data['ab_against'] : null];
    }
}
