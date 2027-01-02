<?php

namespace App\Domain\Voice;

use App\Domain\Billing\Models\Order;
use App\Domain\Contact\Phone;
use App\Domain\Demo\Demo;
use App\Domain\Inbox\Inbox;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Messaging\Segments;
use App\Domain\Messaging\SmsRules;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Domain\Voice\Notifications\PrivateNumberLimitReached;
use App\Domain\Voice\Providers\PhoneProviders;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Private sellers' private numbers (Sprint 71.5, Wes's minutes point 7). Buyers call or text the listing's number;
 * the seller hears "Buyer about 12 Smith St, press 1" and is put through, or gets the text with the address in front,
 * and can text back from the same number. Their own mobile is never shown. When the seller doesn't take a call, or
 * it is outside their hours, the AI answers as it does on the agency phone line. Every call and text is logged in
 * the seller's inbox, counted against the package's monthly limit, and priced for HQ.
 */
class PrivateLines
{
    /** The add-on's slug (Sprint 71.11). */
    public const TOP_UP = 'number-top-up';

    /** ACMA's mobile numbers for creative works (acma.gov.au, "Phone numbers for use in TV shows, films and creative works"), for the demo. */
    public const FICTION = [
        '+61491570006', '+61491570156', '+61491570157', '+61491570158', '+61491570159', '+61491570110', '+61491570313', '+61491570737',
        '+61491571266', '+61491571491', '+61491571804', '+61491572549', '+61491572665', '+61491572983', '+61491573770', '+61491573087',
        '+61491574118', '+61491574632', '+61491575254', '+61491575789', '+61491576398', '+61491576801', '+61491577426', '+61491577644',
        '+61491578957', '+61491578148', '+61491578888', '+61491579212', '+61491579760', '+61491579455',
    ];

    public function __construct(
        private readonly PhoneLines $lines,
        private readonly AuditLogger $audit,
        private readonly PhoneProviders $providers,
    ) {}

    public function applies(Listing $listing): bool
    {
        return $listing->seller_id !== null && $listing->agency_id === null;
    }

    /** The seller agreed to the Privacy Notice for this listing. */
    public function consent(Listing $listing, User $by): void
    {
        if ($listing->privacy_consent_at === null) {
            $listing->forceFill(['privacy_consent_at' => now()])->save();
            $this->audit->log('listing.privacy_consent', $listing, [], ['notice' => route('legal.privacy').'#private-numbers'], $by);
        }
    }

    /**
     * Sets up (or switches back on) the listing's private number, once the seller has agreed and the listing is live.
     * Its own mobile number (calls and texts) where Twilio can supply one; the shared number with a code otherwise.
     */
    public function setUp(Listing $listing, ?User $by = null): ?ListingPhoneLine
    {
        if (! $this->applies($listing) || $listing->privacy_consent_at === null || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
            return null;
        }
        $seller = User::query()->find($listing->seller_id);
        $mobile = Phone::normalise($seller?->phone);
        if (! Phone::isMobile($mobile)) {
            throw ValidationException::withMessages(['phone' => 'Add your mobile number in Settings so we can put buyers through to you.']);
        }
        $limits = ['minutes_limit' => (int) ($listing->package->line_minutes_month ?? 60), 'texts_limit' => (int) ($listing->package->line_texts_month ?? 100)];
        $existing = $this->lines->for($listing);
        if ($existing !== null && $existing->status !== 'released') {
            $existing->forceFill([...$limits, 'mode' => 'private', 'status' => 'active', 'closed_at' => null, 'transfer_to' => $mobile, 'transfer_enabled' => true])->save();

            return $existing;
        }
        $attributes = $this->number($listing);
        $line = ListingPhoneLine::query()->updateOrCreate(['listing_id' => $listing->id], [...$attributes, ...$limits, 'mode' => 'private', 'status' => 'active',
            'seconds_used' => 0, 'forwarded_seconds' => 0, 'texts_used' => 0, 'period_starts_at' => now(), 'closed_at' => null, 'last_buyer' => null,
            'transfer_to' => $mobile, 'transfer_enabled' => true,
            'transfer_hours' => [...(array) config('messaging.voice.private_hours', ['from' => '08:00', 'to' => '20:00']), 'days' => [1, 2, 3, 4, 5, 6, 7]]]);
        $this->audit->log('phone_line.private_on', $listing, [], ['kind' => $line->kind], $by);

        return $line;
    }

    /**
     * What the seller sees about their private number (Studio and My sale).
     *
     * @return array{consented: bool, notice_url: string, number: string|null, texts: bool, has_mobile: bool, minutes_limit: int, texts_limit: int, can_try: bool, live: bool, minutes_used: int|null, texts_used: int|null, top_up: array{name: string, price_cents: int, minutes: int, texts: int, url: string}|null}|null
     */
    public function panel(Listing $listing): ?array
    {
        if (! $this->applies($listing)) {
            return null;
        }
        $line = $this->lines->for($listing);
        $line = $line !== null && $line->mode === 'private' && $line->status === 'active' ? $line : null;

        return [
            'consented' => $listing->privacy_consent_at !== null,
            'notice_url' => route('legal.privacy').'#private-numbers',
            'number' => $line?->display(),
            'texts' => $line !== null && $line->kind === 'dedicated',
            'has_mobile' => Phone::isMobile(Phone::normalise(User::query()->find($listing->seller_id)?->phone)),
            'minutes_limit' => $line !== null ? $line->minutes_limit : (int) ($listing->package->line_minutes_month ?? 60),
            'texts_limit' => $line !== null ? (int) ($line->texts_limit ?? 0) : (int) ($listing->package->line_texts_month ?? 100),
            'can_try' => $line !== null && $line->kind === 'dedicated' && Demo::enabled(),
            'live' => in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true),
            // Sprint 71.11: this month's use, and the add-on to buy more.
            'minutes_used' => $line !== null ? intdiv($line->seconds_used, 60) : null,
            'texts_used' => $line?->texts_used,
            'top_up' => $line !== null && ($addon = $this->topUpAddon()) !== null ? ['name' => $addon->name, 'price_cents' => $addon->price_cents, 'minutes' => (int) $addon->line_minutes_month,
                'texts' => (int) $addon->line_texts_month, 'url' => "/seller/listings/{$listing->public_id}/package?addon=".self::TOP_UP] : null,
        ];
    }

    /** The demo's "Try a buyer text": a made-up buyer texts the number; the seller's copy is in Messages sent. */
    public function tryText(Listing $listing, VoiceAgent $agent): void
    {
        $line = $this->lines->for($listing);
        if (! Demo::enabled() || $line === null || $line->mode !== 'private' || $line->kind !== 'dedicated') {
            throw ValidationException::withMessages(['try' => 'This works on the demo, once the listing has its private number.']);
        }
        $this->text($line, self::FICTION[29], 'Hi, is the home still for sale? Could I see it on Saturday morning?', $agent);
    }

    public function isPrivate(ListingPhoneLine $line): bool
    {
        return $line->mode === 'private';
    }

    /** A buyer's call: put through to the seller (who presses 1 to take it), or the AI outside their hours. */
    public function call(ListingPhoneLine $line, string $from, string $callSid, VoiceAgent $agent): string
    {
        $listing = $line->listing;
        if ($listing === null || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true) || $line->status !== 'active') {
            return $agent->greet($line, $callSid, $from); // says the home is no longer for sale
        }
        $this->rollMonth($line);
        $this->note($line, $agent, $from, 'Phone call to your private number.', 'in', 'voice');
        $buyer = Phone::normalise($from);
        if ($buyer !== null && $buyer !== $line->transfer_to) {
            $line->forceFill(['last_buyer' => $buyer])->save();
        }
        if ($line->minutesLeft() <= 0) {
            $this->tellLimit($line, 'minutes');
        }
        if ($line->minutesLeft() <= 0 || ! $line->canTransferNow()) {
            return $agent->greet($line, $callSid, $from);
        }

        return Twiml::forward((string) $line->transfer_to, $line->number,
            Twiml::url('whisper', ['line' => $line->id]), Twiml::url('after', ['line' => $line->id]));
    }

    /** What the seller hears before the call is put through. */
    public function whisper(ListingPhoneLine $line): string
    {
        return Twiml::whisper(Brand::name().'. A buyer is calling about '.self::street($line->listing).'. Press 1 to take the call.',
            Twiml::url('whisper.answer', ['line' => $line->id]));
    }

    public function whisperAnswer(string $digits): string
    {
        return $digits === '1' ? Twiml::empty() : Twiml::say('OK, the assistant will answer it.', hangup: true);
    }

    /** After trying the seller: if they took it, count the minutes; if not, the AI answers. */
    public function after(ListingPhoneLine $line, string $status, int $seconds, string $from, string $callSid, VoiceAgent $agent): string
    {
        if ($status === 'completed' && $seconds > 0) {
            ListingPhoneLine::query()->whereKey($line->id)->increment('forwarded_seconds', $seconds);
            $this->lines->recordCall($line, $seconds);
            $this->note($line, $agent, $from, 'You took the call ('.max(1, (int) ceil($seconds / 60)).' min).', 'in', 'voice');

            return Twiml::hangup();
        }

        return $agent->greet($line, $callSid, $from);
    }

    /**
     * A text to the private number. From a buyer: sent on to the seller with the address in front. From the seller:
     * sent to the last buyer who called or texted. Always logged in the inbox; over the monthly limit, the inbox only.
     */
    public function text(ListingPhoneLine $line, string $from, string $body, VoiceAgent $agent): void
    {
        $listing = $line->listing;
        $mobile = Phone::normalise($from);
        if ($listing === null || $mobile === null || trim($body) === '') {
            return;
        }
        $this->rollMonth($line);
        $body = Str::limit(trim($body), 600, '');
        $street = self::street($listing);

        if ($mobile === $line->transfer_to) { // the seller replying
            $buyer = $line->last_buyer;
            if ($buyer === null) {
                $this->send($line, $mobile, Brand::name().': no buyer has called or texted '.$street.' yet, so there is no one to send this to.');

                return;
            }
            $this->note($line, $agent, $buyer, $body, 'out');
            if ($this->underLimit($line)) {
                $this->send($line, $buyer, $body);
            }

            return;
        }

        $line->forceFill(['last_buyer' => $mobile])->save();
        $this->note($line, $agent, $mobile, $body);
        ListingPhoneLine::query()->whereKey($line->id)->increment('texts_used', Segments::count($body));
        if (SmsRules::isStop($body) || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
            return;
        }
        if ($this->underLimit($line->refresh())) {
            $this->send($line, (string) $line->transfer_to, Brand::name().": buyer about {$street}: ".$body.' (Reply to this text to answer them.)');
        } else {
            $this->tellLimit($line, 'texts');
        }
    }

    /**
     * This month's use and cost of every private number, for HQ.
     *
     * @return list<array{listing: string, address: string, number: string, kind: string, provider: string, status: string, minutes: int, minutes_limit: int, forwarded_minutes: int, texts: int, texts_limit: int|null, cost_usd: float}>
     */
    public function costs(): array
    {
        return array_values(ListingPhoneLine::query()->with('listing')->where('mode', 'private')->where('status', '!=', 'released')->orderByDesc('id')->limit(200)->get()
            ->map(fn (ListingPhoneLine $l) => [
                'listing' => (string) $l->listing?->public_id,
                'address' => (string) $l->listing?->displayAddress(),
                'number' => $l->display(),
                'kind' => $l->kind,
                'provider' => $l->provider ?? 'twilio',
                'status' => $l->status,
                'minutes' => intdiv($l->seconds_used, 60),
                'minutes_limit' => $l->minutes_limit,
                'forwarded_minutes' => intdiv($l->forwarded_seconds, 60),
                'texts' => $l->texts_used,
                'texts_limit' => $l->texts_limit,
                'cost_usd' => self::cost($l),
            ])->all());
    }

    /** The line's provider's list prices for this month so far (US$): the number, minutes received and put through, texts. */
    public static function cost(ListingPhoneLine $line): float
    {
        $c = (array) (config('messaging.voice.provider_costs_usd.'.($line->provider ?? 'twilio')) ?? config('messaging.voice.costs_usd'));
        $number = $line->kind === 'dedicated' ? (float) ($c['number_month'] ?? 0) : 0.0;
        $received = ceil($line->seconds_used / 60) * (float) ($c['receive_minute'] ?? 0);
        $forwarded = ceil($line->forwarded_seconds / 60) * (float) ($c['forward_minute'] ?? 0);
        $texts = $line->texts_used * ((float) ($c['text_out'] ?? 0) + (float) ($c['text_in'] ?? 0)); // each one in and sent on

        return round($number + $received + $forwarded + $texts, 2);
    }

    /** Starts a new month's allowance: back to the package's limits, with any top-ups used up. */
    public function rollMonth(ListingPhoneLine $line): void
    {
        if ($line->period_starts_at === null || $line->period_starts_at->lt(now()->subMonth())) {
            $package = $line->listing?->package;
            $line->forceFill(['seconds_used' => 0, 'forwarded_seconds' => 0, 'texts_used' => 0, 'period_starts_at' => now(), 'limit_told_at' => null,
                ...($package !== null ? ['minutes_limit' => (int) $package->line_minutes_month, 'texts_limit' => (int) $package->line_texts_month] : [])])->save();
        }
    }

    /** The add-on that buys more minutes and texts (Sprint 71.11), if HQ offers it. */
    public function topUpAddon(): ?SellerPackage
    {
        return SellerPackage::query()->whereNull('storefront_id')->where('slug', self::TOP_UP)->where('active', true)->first();
    }

    /** Sprint 71.11: a paid order with the top-up adds its minutes and texts to this month's allowance. */
    public function paid(Order $order): void
    {
        $order->loadMissing('items');
        if ($order->listing_id === null) {
            return;
        }
        foreach ($order->items as $item) {
            $addon = $item->seller_package_id !== null ? SellerPackage::query()->find($item->seller_package_id) : null;
            if ($addon?->slug !== self::TOP_UP) {
                continue;
            }
            $line = ListingPhoneLine::query()->where('listing_id', $order->listing_id)->where('status', '!=', 'released')->first();
            if ($line === null) {
                continue;
            }
            $this->rollMonth($line);
            $line->forceFill([
                'minutes_limit' => $line->minutes_limit + (int) $addon->line_minutes_month,
                'texts_limit' => $line->texts_limit === null ? null : $line->texts_limit + (int) $addon->line_texts_month,
                'limit_told_at' => null,
            ])->save();
            $this->audit->log('phone_line.topped_up', $line->listing ?? $line, [], ['order' => $order->public_id, 'minutes' => $addon->line_minutes_month, 'texts' => $addon->line_texts_month]);
        }
    }

    /** Tells the seller, once a month, that the minutes or texts ran out, with the add-on to buy more. */
    private function tellLimit(ListingPhoneLine $line, string $what): void
    {
        $listing = $line->listing;
        if ($line->limit_told_at !== null || $listing === null) {
            return;
        }
        $line->forceFill(['limit_told_at' => now()])->save();
        User::query()->find($listing->seller_id)?->notify(new PrivateNumberLimitReached($listing, $what, $this->topUpAddon()));
    }

    public static function street(?Listing $listing): string
    {
        return $listing === null ? 'your home' : (string) Str::before($listing->displayAddress(), ',');
    }

    /**
     * The listing's number, from the provider HQ chose (Sprint 73.1): its own mobile number where the provider can
     * supply one, the provider's shared number with a code otherwise.
     *
     * @return array{kind: string, number: string, code: string|null, twilio_sid: string|null, provider: string}
     */
    private function number(Listing $listing): array
    {
        $provider = $this->providers->current();
        $canBuy = $provider->key() === 'plivo' ? filled(config('messaging.plivo.app_id')) : filled(config('messaging.voice.bundle_sid'));
        if ($canBuy && $provider->configured() && ! Demo::enabled()) {
            try {
                $bought = $provider->buyNumber();

                return ['kind' => 'dedicated', 'number' => $bought['number'], 'code' => null, 'twilio_sid' => $bought['sid'], 'provider' => $provider->key()];
            } catch (RuntimeException $e) {
                report($e); // the shared number below
            }
        }
        if (Demo::enabled()) {
            // Nothing is really sent on the demo: one of the mobile numbers ACMA keeps for fiction, which no one owns.
            return ['kind' => 'dedicated', 'number' => self::FICTION[$listing->id % count(self::FICTION)], 'code' => null, 'twilio_sid' => null, 'provider' => $provider->key()];
        }

        // No number of its own yet: the shared number with a code. Calls work; texts need the listing's own number.
        return [...$this->lines->shared($provider), 'provider' => $provider->key()];
    }

    private function underLimit(ListingPhoneLine $line): bool
    {
        return $line->texts_limit === null || $line->texts_used < $line->texts_limit;
    }

    private function send(ListingPhoneLine $line, string $to, string $body): void
    {
        try {
            $provider = $this->providers->forLine($line);
            $from = $line->kind === 'dedicated' ? $line->number : ($provider->key() === 'plivo' ? (string) $provider->sharedNumber() : (string) config('messaging.twilio.sms_from'));
            $provider->sendText($to, $from, $body);
            ListingPhoneLine::query()->whereKey($line->id)->increment('texts_used', Segments::count($body));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Logs a call or text in the seller's inbox, in the buyer's conversation. */
    private function note(ListingPhoneLine $line, VoiceAgent $agent, string $buyer, string $body, string $direction = 'in', string $channel = 'sms'): void
    {
        $conversation = $agent->conversation($line, $buyer);
        if ($conversation === null) {
            return;
        }
        if ($direction === 'in') {
            app(Inbox::class)->receive($conversation, $body, $channel, 'contact', ['private_number' => true], notify: $channel === 'sms');
        } else {
            $conversation->messages()->create(['direction' => 'out', 'channel' => $channel, 'body' => $body, 'sender_kind' => 'user', 'status' => 'sent']);
        }
    }
}
