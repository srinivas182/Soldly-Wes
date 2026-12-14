<?php

namespace App\Http\Controllers;

use App\Domain\Ads\AdCampaign;
use App\Domain\Ads\Ads;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Paid ads: "Promote", check the ad, approve, results (Sprint 33.8). Agents see theirs; principals all. */
class AdsController extends Controller
{
    public function __construct(private readonly Ads $ads, private readonly CurrentAgency $current) {}

    public static function routes(string $area): void
    {
        Route::get('ads', [self::class, 'index'])->defaults('area', $area)->name('ads.index');
        Route::post('ads', [self::class, 'store'])->defaults('area', $area)->middleware('throttle:10,1')->name('ads.store');
        Route::get('ads/{ad}', [self::class, 'show'])->defaults('area', $area)->whereNumber('ad')->name('ads.show');
        Route::put('ads/{ad}', [self::class, 'update'])->whereNumber('ad')->name('ads.update');
        Route::post('ads/{ad}/rewrite', [self::class, 'rewrite'])->whereNumber('ad')->middleware('throttle:10,1')->name('ads.rewrite');
        Route::post('ads/{ad}/submit', [self::class, 'submit'])->whereNumber('ad')->name('ads.submit');
        Route::post('ads/{ad}/approve', [self::class, 'approve'])->whereNumber('ad')->name('ads.approve');
        Route::post('ads/{ad}/reject', [self::class, 'reject'])->whereNumber('ad')->name('ads.reject');
        Route::post('ads/{ad}/running', [self::class, 'running'])->whereNumber('ad')->name('ads.running');
        Route::delete('ads/{ad}', [self::class, 'destroy'])->whereNumber('ad')->name('ads.destroy');
        if ($area === 'agency') {
            Route::put('ad-accounts/{platform}', [self::class, 'connect'])->where('platform', 'meta|google')->name('ads.accounts.connect');
            Route::delete('ad-accounts/{platform}', [self::class, 'disconnect'])->where('platform', 'meta|google')->name('ads.accounts.disconnect');
        }
    }

    public function index(Request $request, string $area): Response
    {
        $agency = $this->agency();
        $user = $this->authUser($request);
        $all = $area === 'agency' && $this->ads->canApprove($user, $agency->id);
        $ads = AdCampaign::query()->where('agency_id', $agency->id)->when(! $all, fn ($q) => $q->where('user_id', $user->id))->latest('id')->limit(100)->get();

        return Inertia::render('areas/'.$area.'/ads', [
            'ads' => $ads->map(fn (AdCampaign $a) => $this->row($a))->values(),
            'can_approve' => $this->ads->canApprove($user, $agency->id),
            'accounts' => $all ? DB::table('ad_accounts')->where('agency_id', $agency->id)->get(['platform', 'account_id', 'status'])->keyBy('platform') : null,
            'soldly_ready' => ['meta' => $this->ads->platform('meta')->configured($this->ads->account(0, 'meta')[1]), 'google' => $this->ads->platform('google')->configured($this->ads->account(0, 'google')[1])],
            'margin' => $this->ads->margin(),
            'listings' => Listing::acrossAgencies()->where('agency_id', $agency->id)->whereIn('status', ['active', 'under_offer'])->when(! $all, fn ($q) => $q->where('lead_agent_id', $user->id))
                ->latest('id')->limit(50)->get()->map(fn (Listing $l) => ['id' => $l->public_id, 'address' => $l->displayAddress()])->values(),
        ]);
    }

    public function store(Request $request, string $area): RedirectResponse
    {
        $data = $request->validate(['listing' => ['nullable', 'string', 'max:40']]);
        $agency = $this->agency();
        $user = $this->authUser($request);
        $listing = null;
        if (($data['listing'] ?? null) !== null) {
            $listing = Listing::acrossAgencies()->where('agency_id', $agency->id)->where('public_id', $data['listing'])->firstOrFail();
            abort_unless($listing->lead_agent_id === $user->id || $this->ads->canApprove($user, $agency->id), 403);
        }
        $ad = $this->ads->start($agency, $user, $listing);

        return redirect("/{$area}/ads/{$ad->id}");
    }

    public function show(Request $request, int $ad, string $area): Response
    {
        $model = $this->find($request, $ad);

        return Inertia::render('areas/'.$area.'/ad', [
            'ad' => [...$this->row($model), 'creative' => [...$model->creative, 'images' => collect($model->creative['images'] ?? [])->map(fn ($p, $size) => url("/ad-images/{$model->token}/{$size}.jpg"))->all()],
                'audience' => $model->audience, 'error' => $model->error, 'destination' => $this->ads->destination($model)],
            'platforms' => AdCampaign::PLATFORMS,
            'can_approve' => $this->ads->canApprove($this->authUser($request), $model->agency_id),
        ]);
    }

    public function update(Request $request, int $ad): RedirectResponse
    {
        $model = $this->find($request, $ad);
        $d = $request->validate([
            'budget' => ['required', 'integer', 'min:50', 'max:50000'], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date'],
            'platforms' => ['required', 'array', 'min:1'], 'platforms.*' => [Rule::in(array_keys(AdCampaign::PLATFORMS))],
            'headline' => ['required', 'string', 'max:40'], 'text' => ['required', 'string', 'max:500'], 'description' => ['nullable', 'string', 'max:90'],
            'radius_km' => ['required', 'integer', 'min:15', 'max:80'], 'retarget' => ['boolean'], 'contacts' => ['boolean'],
        ]);
        $this->ads->update($model, ['budget' => (int) $d['budget'], 'starts_on' => (string) $d['starts_on'], 'ends_on' => (string) $d['ends_on'], 'platforms' => array_values((array) $d['platforms']),
            'headline' => (string) $d['headline'], 'text' => (string) $d['text'], 'description' => (string) ($d['description'] ?? ''), 'radius_km' => (int) $d['radius_km'],
            'retarget' => (bool) ($d['retarget'] ?? false), 'contacts' => (bool) ($d['contacts'] ?? false)]);

        return back()->with('status', 'Saved.');
    }

    public function rewrite(Request $request, int $ad): RedirectResponse
    {
        $model = $this->find($request, $ad);
        abort_unless(in_array($model->status, ['draft', 'rejected'], true), 422);
        $this->ads->write($model);

        return back()->with('status', 'New words and pictures are ready.');
    }

    public function submit(Request $request, int $ad): RedirectResponse
    {
        $model = $this->find($request, $ad);
        $this->ads->submit($model, $this->authUser($request));

        return back()->with('status', $model->status === 'waiting' ? 'Sent to your principal to approve. Nothing is spent until they do.' : 'Approved. It starts on '.$model->starts_on->format('j F').'.');
    }

    public function approve(Request $request, int $ad): RedirectResponse
    {
        $model = $this->find($request, $ad);
        $this->ads->approve($model, $this->authUser($request));

        return back()->with('status', 'Approved. It starts on '.$model->starts_on->format('j F').'.');
    }

    public function reject(Request $request, int $ad): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->ads->reject($this->find($request, $ad), $this->authUser($request), (string) $data['reason']);

        return back()->with('status', 'Sent back with your note.');
    }

    public function running(Request $request, int $ad): RedirectResponse
    {
        $model = $this->find($request, $ad);
        abort_unless(in_array($model->status, ['live', 'paused'], true), 422);
        $this->ads->setRunning($model, $request->boolean('running'));

        return back()->with('status', $model->status === 'live' ? 'Running again.' : 'Paused. Nothing more is spent until you start it again.');
    }

    public function destroy(Request $request, int $ad): RedirectResponse
    {
        $model = $this->find($request, $ad);
        abort_unless(in_array($model->status, ['draft', 'rejected', 'failed'], true), 422);
        $model->delete();

        return back()->with('status', 'Draft deleted.');
    }

    /** The agency's own Meta or Google ad account, instead of Soldly's (spend is then billed by the platform). */
    public function connect(Request $request, string $platform): RedirectResponse
    {
        $agency = $this->agency();
        abort_unless($this->ads->canApprove($this->authUser($request), $agency->id), 403);
        $rules = $platform === 'meta'
            ? ['account_id' => ['required', 'regex:/^(act_)?\d{5,20}$/'], 'token' => ['required', 'string', 'max:500'], 'page_id' => ['required', 'regex:/^\d{5,25}$/']]
            : ['account_id' => ['required', 'regex:/^[\d-]{10,12}$/'], 'developer_token' => ['required', 'string', 'max:100'], 'client_id' => ['required', 'string', 'max:200'],
                'client_secret' => ['required', 'string', 'max:200'], 'refresh_token' => ['required', 'string', 'max:500'], 'manager_id' => ['nullable', 'string', 'max:20']];
        $d = $request->validate($rules);
        $creds = collect($d)->except('account_id')->map(fn ($v) => (string) $v)->all();
        DB::table('ad_accounts')->updateOrInsert(['agency_id' => $agency->id, 'platform' => $platform],
            ['account_id' => (string) $d['account_id'], 'credentials' => encrypt((string) json_encode($creds)), 'status' => 'active', 'updated_at' => now(), 'created_at' => now()]);

        return back()->with('status', 'Your own account is connected. New ads run on it and the platform bills you for the spend.');
    }

    public function disconnect(Request $request, string $platform): RedirectResponse
    {
        $agency = $this->agency();
        abort_unless($this->ads->canApprove($this->authUser($request), $agency->id), 403);
        DB::table('ad_accounts')->where('agency_id', $agency->id)->where('platform', $platform)->delete();

        return back()->with('status', ('Disconnected. New ads run through '.Brand::name().'’s account.'));
    }

    /** @return array<string, mixed> */
    private function row(AdCampaign $a): array
    {
        $results = $a->results ?? [];
        $charged = $a->chargeCents((int) ($results['spend_cents'] ?? 0));

        return ['id' => $a->id, 'goal' => $a->goal, 'goal_label' => AdCampaign::GOALS[$a->goal] ?? $a->goal, 'headline' => (string) ($a->creative['headline'] ?? ''),
            'status' => $a->status, 'status_label' => AdCampaign::STATUSES[$a->status] ?? $a->status, 'test_mode' => $a->test_mode, 'platforms' => $a->platforms,
            'budget' => intdiv($a->budget_cents, 100), 'starts_on' => $a->starts_on->toDateString(), 'ends_on' => $a->ends_on->toDateString(), 'account' => $a->account,
            'agent' => DB::table('users')->where('id', $a->user_id)->value('name'), 'listing' => $a->listing_id !== null ? Listing::acrossAgencies()->find($a->listing_id)?->displayAddress() : null,
            'results' => ['reach' => (int) ($results['reach'] ?? 0), 'clicks' => (int) ($results['clicks'] ?? 0), 'landed' => $a->landed, 'enquiries' => $a->enquiries, 'bookings' => $a->bookings,
                'cost' => intdiv($charged, 100), 'per_enquiry' => $a->enquiries > 0 && $charged > 0 ? intdiv($charged, $a->enquiries * 100) : null],
            'margin' => (float) $a->margin_percent];
    }

    private function find(Request $request, int $id): AdCampaign
    {
        $agency = $this->agency();
        $user = $this->authUser($request);

        return AdCampaign::query()->where('agency_id', $agency->id)->when(! $this->ads->canApprove($user, $agency->id), fn ($q) => $q->where('user_id', $user->id))->findOrFail($id);
    }

    private function agency(): Agency
    {
        return $this->current->get() ?? abort(404);
    }
}
