<?php

namespace App\Http\Controllers\Campaigns;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Campaigns\Campaigns;
use App\Domain\Campaigns\Channels;
use App\Domain\Campaigns\LetterboxOrders;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignItem;
use App\Domain\Campaigns\Models\LetterboxOrder;
use App\Domain\Campaigns\PostPreviews;
use App\Domain\Campaigns\SocialCaptions;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * One campaign (Sprint 12.5): check the words, approve or cancel, order a letterbox drop, record
 * the vendor's just-sold consent, and see the results. Agents see their own listings' campaigns;
 * principals and admins see the agency's.
 */
class CampaignController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly Campaigns $campaigns, private readonly LetterboxOrders $letterbox) {}

    public static function routes(string $area): void
    {
        Route::get('campaigns', [self::class, 'index'])->defaults('area', $area)->name('campaigns.index');
        Route::get('campaigns/{campaign}', [self::class, 'show'])->defaults('area', $area)->whereNumber('campaign')->name('campaigns.show');
        Route::put('campaigns/{campaign}', [self::class, 'update'])->defaults('area', $area)->whereNumber('campaign')->middleware('throttle:30,1')->name('campaigns.update');
        Route::post('campaigns/{campaign}/rewrite', [self::class, 'rewrite'])->defaults('area', $area)->whereNumber('campaign')->middleware('throttle:20,10')->name('campaigns.rewrite'); // Sprint 46.1
        Route::post('campaigns/{campaign}/items/{item}', [self::class, 'include'])->defaults('area', $area)->whereNumber(['campaign', 'item'])->name('campaigns.items.include'); // Sprint 46.3
        Route::post('campaigns/{campaign}/cancel', [self::class, 'cancel'])->defaults('area', $area)->whereNumber('campaign')->name('campaigns.cancel');
        Route::post('campaigns/{campaign}/consent', [self::class, 'consent'])->defaults('area', $area)->whereNumber('campaign')->name('campaigns.consent');
        Route::post('campaigns/{campaign}/letterbox', [self::class, 'letterbox'])->defaults('area', $area)->whereNumber('campaign')->middleware('throttle:checkout')->name('campaigns.letterbox');
        Route::get('campaigns/letterbox/return', [self::class, 'letterboxReturn'])->defaults('area', $area)->name('campaigns.letterbox.return');
    }

    public function index(Request $request): Response
    {
        $area = self::area($request);

        return Inertia::render('campaigns/index', [
            'area' => $area,
            'campaigns' => $this->scope($request)->with('listing')->latest('id')->limit(50)->get()->map(fn (Campaign $c) => [
                'id' => $c->id, 'moment' => $c->label(), 'status' => $c->status, 'address' => $c->listing?->displayAddress(), 'created_at' => $c->created_at?->setTimezone('Australia/Sydney')->format('j M Y'), // "12 Dec 2026" (Sprint 24.1)
            ])->values(),
        ]);
    }

    public function show(Request $request, string $campaign, Channels $channels): Response
    {
        $area = self::area($request);
        $c = $this->find($request, (int) $campaign);
        $listing = Listing::acrossAgencies()->findOrFail($c->listing_id);
        $partner = $this->letterbox->partnerFor($listing);

        return Inertia::render('campaigns/show', [
            'area' => $area,
            'campaign' => [
                'id' => $c->id, 'moment' => $c->moment, 'label' => $c->label(), 'status' => $c->status, 'caption' => $c->caption, 'email_subject' => $c->email_subject,
                'email_intro' => $c->email_intro, 'sms_text' => $c->sms_text, 'scheduled_at' => $c->scheduled_at !== null ? Campaigns::localTime($c->scheduled_at, (string) $listing->state) : null,
                'sent_at' => $c->sent_at?->toDateTimeString(), 'link' => $channels->link($c, $listing),
                // One caption per platform, the tone and alt text, with any wording problems (Sprint 46.1).
                'captions' => ['facebook' => $c->captionFor('facebook'), 'instagram' => $c->captionFor('instagram'), 'linkedin' => $c->captionFor('linkedin')],
                'tone' => $c->tone ?? 'warm', 'alt_text' => $c->alt_text,
                // The time picker's value, in the listing's state (Sprint 46.3).
                'send_at' => $c->scheduled_at?->copy()->setTimezone((string) config('sale.timezones.'.strtoupper((string) $listing->state), 'Australia/Sydney'))->format('Y-m-d\TH:i'),
                'issues' => app(SocialCaptions::class)->issues($listing, ['facebook' => $c->captionFor('facebook'), 'instagram' => $c->captionFor('instagram'), 'linkedin' => $c->captionFor('linkedin')]),
            ],
            'tones' => SocialCaptions::TONES,
            'listing' => ['address' => $listing->displayAddress(), 'status' => $listing->status->value, 'just_sold_consent' => $listing->just_sold_consent, 'public_id' => $listing->public_id],
            'previews' => app(PostPreviews::class)->forCampaign($c, $listing), // Sprint 46.3
            'items' => $c->items()->with('account')->get()->map(fn (CampaignItem $i) => ['id' => $i->id, 'channel' => $i->channel, 'account' => $i->account?->name, 'status' => $i->status, 'error' => $i->error, 'metrics' => $i->metrics ?? []])->values(),
            'audience' => $c->items()->where('channel', 'email')->exists() ? $channels->audience($c, $listing)->count() : null,
            'results' => $this->campaigns->results($c),
            'letterbox' => [
                'partner' => $partner !== null ? ['name' => $partner->name, 'minimum' => $partner->minimum, 'turnaround' => $partner->turnaround_days,
                    'postcard' => $partner->postcard_cents_per_100, 'dl_flyer' => $partner->dl_cents_per_100, 'fee_percent' => (int) config('campaigns.letterbox_fee_percent', 10)] : null,
                'orders' => LetterboxOrder::query()->where('campaign_id', $c->id)->latest('id')->get()->map(fn (LetterboxOrder $o) => ['id' => $o->id, 'piece' => $o->piece, 'quantity' => $o->quantity,
                    'area' => $o->area, 'status' => $o->status, 'price_cents' => $o->price_cents, 'delivered_at' => $o->delivered_at?->toDateString()])->values(),
                'moment' => $c->moment === 'sold' ? 'sold' : 'just_listed',
                'available' => in_array($c->moment, ['just_listed', 'sold'], true),
            ],
        ]);
    }

    public function update(Request $request, string $campaign): RedirectResponse
    {
        $c = $this->find($request, (int) $campaign);
        $data = $request->validate([
            'caption' => ['nullable', 'string', 'max:2000'], 'email_subject' => ['nullable', 'string', 'max:160'],
            'captions' => ['sometimes', 'array'], 'captions.facebook' => ['nullable', 'string', 'max:2000'], 'captions.instagram' => ['nullable', 'string', 'max:2200'],
            'captions.linkedin' => ['nullable', 'string', 'max:2000'], 'alt_text' => ['nullable', 'string', 'max:200'],
            'email_intro' => ['nullable', 'string', 'max:1000'], 'sms_text' => ['nullable', 'string', 'max:300'], 'approve' => ['boolean'],
            'send_at' => ['nullable', 'string', 'max:20'],
        ]);
        $this->campaigns->update($c, $data, (bool) ($data['approve'] ?? false), $this->user($request));

        return back()->with('status', ($data['approve'] ?? false) ? 'Approved. It goes out at the send time shown.' : (isset($data['send_at']) ? 'Saved. The send time is updated.' : 'Saved.'));
    }

    public function rewrite(Request $request, string $campaign): RedirectResponse
    {
        $c = $this->find($request, (int) $campaign);
        $data = $request->validate(['tone' => ['required', Rule::in(array_keys(SocialCaptions::TONES))]]);
        $this->campaigns->rewrite($c, $data['tone'], $this->user($request));

        return back()->with('status', 'Written again. Check the words, then approve.');
    }

    /** Leave one post out, or put it back, before the campaign goes (Sprint 46.3). */
    public function include(Request $request, string $campaign, string $item): RedirectResponse
    {
        $c = $this->find($request, (int) $campaign);
        $data = $request->validate(['include' => ['required', 'boolean']]);
        $this->campaigns->include($c, CampaignItem::query()->where('campaign_id', $c->id)->findOrFail((int) $item), (bool) $data['include'], $this->user($request));

        return back()->with('status', $data['include'] ? 'Put back. It goes with the rest.' : 'Left out. The rest still goes.');
    }

    public function cancel(Request $request, string $campaign): RedirectResponse
    {
        $this->campaigns->cancel($this->find($request, (int) $campaign), $this->user($request));

        return back()->with('status', 'Campaign cancelled. Nothing was sent.');
    }

    public function consent(Request $request, string $campaign): RedirectResponse
    {
        $c = $this->find($request, (int) $campaign);
        $data = $request->validate(['consent' => ['required', 'boolean']]);
        $listing = Listing::acrossAgencies()->findOrFail($c->listing_id);
        $listing->forceFill(['just_sold_consent' => (bool) $data['consent']])->save();
        $c->forceFill(['caption' => $this->campaigns->caption($listing->refresh(), $c->moment)])->save();

        return back()->with('status', $data['consent'] ? 'Noted: the vendor agreed. Pieces now show the address and disclosed price.' : 'Noted: pieces show only the suburb.');
    }

    public function letterbox(Request $request, string $campaign): SymfonyResponse
    {
        $area = self::area($request);
        $c = $this->find($request, (int) $campaign);
        $data = $request->validate(['piece' => ['required', Rule::in(['postcard', 'dl_flyer'])], 'quantity' => ['required', 'integer', 'min:1', 'max:20000'], 'area' => ['required', 'string', 'min:5', 'max:500']]);
        $listing = Listing::acrossAgencies()->findOrFail($c->listing_id);
        $url = $this->letterbox->checkoutUrl(Agency::query()->findOrFail($c->agency_id), $listing, $c->id, $data['piece'], $c->moment === 'sold' ? 'sold' : 'just_listed',
            (int) $data['quantity'], (string) $data['area'], $this->user($request), url("/{$area}/campaigns/letterbox/return"), url("/{$area}/campaigns/{$c->id}"));

        return Inertia::location($url);
    }

    public function letterboxReturn(Request $request): RedirectResponse
    {
        $area = self::area($request);
        $order = $request->filled('session_id') ? $this->letterbox->completeCheckout((string) $request->query('session_id')) : null;
        if ($order === null || $order->agency_id !== $this->current->id()) {
            return redirect("/{$area}/campaigns")->with('status', 'The payment didn\'t go through, so nothing was charged.');
        }

        return redirect("/{$area}/campaigns/{$order->campaign_id}")->with('status', 'Paid. The partner has the job and will add proof of delivery.');
    }

    /**
     * @return Builder<Campaign>
     */
    private function scope(Request $request): Builder
    {
        $user = $this->user($request);
        $query = Campaign::query()->where('agency_id', $this->current->id());
        $role = $user->roleIn((int) $this->current->id());
        if ($request->route('area') === 'agent' || $role === AgencyRole::Agent) {
            $query->whereIn('listing_id', Listing::acrossAgencies()->where('agency_id', $this->current->id())->where('lead_agent_id', $user->id)->select('id'));
        }

        return $query;
    }

    private static function area(Request $request): string
    {
        return $request->route('area') === 'agent' ? 'agent' : 'agency';
    }

    private function find(Request $request, int $id): Campaign
    {
        return $this->scope($request)->whereKey($id)->firstOrFail();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
