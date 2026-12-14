<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Mcs\McsCard;
use App\Domain\Mcs\McsPartner;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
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
        });
    }

    public function index(): Response
    {
        $s = $this->mcs->settings();
        $counts = DB::table('mcs_events')->where('created_at', '>=', now()->subDays(30))->groupBy('event')->selectRaw('event, count(*) as n')->pluck('n', 'event');

        return Inertia::render('admin/mcs', [
            'settings' => [...$s, 'webhook_url' => rtrim((string) config('app.url'), '/').'/webhooks/mcs/booking/'.$s['webhook_secret']],
            'cards' => McsCard::query()->orderBy('id')->get(['id', 'angle', 'headline', 'body', 'cta', 'active']),
            'last30' => $counts,
            'banned' => McsPartner::BANNED,
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['boolean'], 'website' => ['required', 'url', 'starts_with:https://'], 'booking_url' => ['nullable', 'url', 'starts_with:https://'],
            'promise' => ['required', 'string', 'max:200'], 'about' => ['required', 'string', 'max:1000'], 'case_studies' => ['nullable', 'string', 'max:3000'],
            'cadence_days' => ['required', 'integer', 'min:14', 'max:60'], 'quiet_days' => ['required', 'integer', 'min:0', 'max:60'],
            'weekly_rate_low' => ['required', 'integer', 'min:100', 'max:100000'], 'weekly_rate_high' => ['required', 'integer', 'gte:weekly_rate_low', 'max:100000'],
            'banned_extra' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'], 'logo_dark' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);
        $hits = $this->mcs->banned($data['promise'].' '.$data['about'].' '.($data['case_studies'] ?? ''));
        if ($hits !== []) {
            return back()->withErrors(['about' => 'MCS wording can\'t offer what SoldSolo sells. Remove: '.implode(', ', $hits).'.']);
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

    /** @return array{headline: string, body: string, cta: string, angle: string, active: bool} */
    private function cardData(Request $request): array
    {
        $data = $request->validate(['headline' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:400'], 'cta' => ['nullable', 'string', 'max:40'],
            'angle' => ['nullable', 'string', 'max:40'], 'active' => ['boolean']]);

        return ['headline' => (string) $data['headline'], 'body' => (string) $data['body'], 'cta' => (string) ($data['cta'] ?? 'Book a free call'),
            'angle' => (string) ($data['angle'] ?? 'general'), 'active' => (bool) ($data['active'] ?? true)];
    }
}
