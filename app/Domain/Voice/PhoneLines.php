<?php

namespace App\Domain\Voice;

use App\Domain\Contact\Phone;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\SoloPlans;
use App\Domain\Messaging\TwilioClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Domain\Voice\Providers\PhoneProvider;
use App\Domain\Voice\Providers\PhoneProviders;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Listings' AI phone lines (Sprint 16.2): which kind a listing gets, turning a line on, its settings,
 * and giving numbers back once a home has been closed a while.
 */
class PhoneLines
{
    public function __construct(private readonly TwilioClient $twilio, private readonly AuditLogger $audit) {}

    public function available(): bool
    {
        return $this->twilio->configured() && (filled(config('messaging.voice.shared_number')) || filled(config('messaging.voice.bundle_sid')));
    }

    /** Paid packages that include it, and agencies on Pro or Network, get their own number. */
    public function dedicatedAllowed(Listing $listing): bool
    {
        if ($listing->seller_id !== null) {
            return (bool) $listing->package?->includes_phone_line;
        }
        $plan = $listing->agency?->subscription?->plan->slug ?? null;

        return in_array($plan, ['pro', 'network', ...SoloPlans::WITH_PHONE_LINE], true) || ($listing->agency !== null && $listing->agency->subscription === null); // agencies set up by SoldSolo have no plan
    }

    public function for(Listing $listing): ?ListingPhoneLine
    {
        return ListingPhoneLine::query()->where('listing_id', $listing->id)->first();
    }

    /**
     * Turns on a listing's line: its own number when allowed and Twilio can supply one, otherwise
     * the shared number with a 4-digit code.
     */
    public function turnOn(Listing $listing, User $by): ListingPhoneLine
    {
        if (! $this->available()) {
            throw ValidationException::withMessages(['line' => 'Phone lines aren\'t switched on yet.']);
        }
        if (! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer, ListingStatus::Draft], true)) {
            throw ValidationException::withMessages(['line' => 'Phone lines are for homes that are for sale.']);
        }
        $line = $this->for($listing);
        if ($line !== null && $line->status !== 'released') {
            $line->forceFill(['status' => 'active', 'closed_at' => null])->save();

            return $line;
        }
        $attributes = null;
        if ($this->dedicatedAllowed($listing) && filled(config('messaging.voice.bundle_sid'))) {
            try {
                $bought = $this->twilio->buyVoiceNumber(route('webhooks.twilio.voice'), route('webhooks.twilio.voice.status'));
                $attributes = ['kind' => 'dedicated', 'number' => $bought['number'], 'code' => null, 'twilio_sid' => $bought['sid']];
            } catch (RuntimeException $e) {
                report($e); // fall back to the shared number below
            }
        }
        $attributes ??= $this->shared();
        $owner = $listing->seller_id !== null ? User::query()->find($listing->seller_id) : User::query()->find($listing->lead_agent_id);
        $line = ListingPhoneLine::query()->updateOrCreate(['listing_id' => $listing->id], [...$attributes, 'status' => 'active', 'seconds_used' => 0, 'closed_at' => null,
            'minutes_limit' => (int) config('messaging.voice.minutes_included', 300), 'transfer_to' => Phone::normalise($owner?->phone), 'transfer_enabled' => false,
            'transfer_hours' => ['from' => '09:00', 'to' => '18:00', 'days' => [1, 2, 3, 4, 5, 6, 7]]]);
        $this->audit->log('phone_line.on', $listing, [], ['kind' => $line->kind], $by);

        return $line;
    }

    /**
     * @param  array{transfer_enabled: bool, transfer_to: string|null, from: string, to: string, days: list<int>}  $data
     */
    public function update(ListingPhoneLine $line, array $data, User $by): void
    {
        $mobile = Phone::normalise($data['transfer_to']);
        if ($data['transfer_enabled'] && ($mobile === null || ! Phone::isMobile($mobile))) {
            throw ValidationException::withMessages(['transfer_to' => 'Enter an Australian mobile number to put calls through to.']);
        }
        $line->forceFill(['transfer_enabled' => $data['transfer_enabled'], 'transfer_to' => $mobile,
            'transfer_hours' => ['from' => $data['from'], 'to' => $data['to'], 'days' => array_map('intval', $data['days'])]])->save();
        $this->audit->log('phone_line.updated', $line->listing ?? $line, [], ['transfer' => $data['transfer_enabled']], $by);
    }

    public function turnOff(ListingPhoneLine $line, User $by): void
    {
        $line->forceFill(['status' => 'off'])->save();
        $this->audit->log('phone_line.off', $line->listing ?? $line, [], [], $by);
    }

    public function findByNumber(string $number, ?string $code = null): ?ListingPhoneLine
    {
        $number = Phone::normalise($number) ?? $number;

        return ListingPhoneLine::query()->with('listing')->where('number', $number)->where('status', '!=', 'released')
            ->when($code !== null, fn ($q) => $q->where('code', $code), fn ($q) => $q->where('kind', 'dedicated'))->first();
    }

    /** One of the providers' shared numbers (Sprint 73.1: Twilio's or Plivo's). */
    public function isShared(string $number): bool
    {
        return app(PhoneProviders::class)->sharing($number) !== null;
    }

    public function recordCall(ListingPhoneLine $line, int $seconds): void
    {
        ListingPhoneLine::query()->whereKey($line->id)->increment('seconds_used', max(0, $seconds));
    }

    /**
     * Daily: closes lines of homes no longer for sale (they keep saying the home has sold), and
     * gives dedicated numbers back after the set number of days.
     */
    public function tidy(): int
    {
        $n = 0;
        ListingPhoneLine::query()->with('listing')->where('status', '!=', 'released')->each(function (ListingPhoneLine $line) use (&$n): void {
            if ($line->mode === 'private') {
                app(PrivateLines::class)->rollMonth($line); // Sprint 71.5: each month's allowance
            }
            $live = $line->listing !== null && in_array($line->listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true);
            if (! $live && $line->closed_at === null) {
                $line->forceFill(['closed_at' => now()])->save();
                $n++;
            } elseif (! $live && $line->closed_at->lt(now()->subDays((int) config('messaging.voice.release_after_days', 30)))) {
                if ($line->twilio_sid !== null) {
                    try {
                        app(PhoneProviders::class)->forLine($line)->releaseNumber($line->twilio_sid); // Sprint 73.1: with the line's provider
                    } catch (RuntimeException $e) {
                        report($e);

                        return;
                    }
                }
                $line->forceFill(['status' => 'released'])->save();
                $n++;
            }
        });

        return $n;
    }

    /**
     * The shared number with a new 4-digit code.
     *
     * Sprint 73.1: the given provider's shared number, or Twilio's (agencies' lines).
     *
     * @return array{kind: string, number: string, code: string, twilio_sid: null}
     */
    public function shared(?PhoneProvider $provider = null): array
    {
        $shared = $provider !== null ? $provider->sharedNumber() : Phone::normalise((string) config('messaging.voice.shared_number'));
        if ($shared === null) {
            throw ValidationException::withMessages(['line' => 'A phone number couldn\'t be set up. Try again later.']);
        }

        return ['kind' => 'shared', 'number' => $shared, 'code' => $this->nextCode($shared), 'twilio_sid' => null];
    }

    private function nextCode(string $shared): string
    {
        $used = DB::table('listing_phone_lines')->where('number', $shared)->pluck('code')->all(); // released codes too: never reused
        for ($i = 0; $i < 50; $i++) {
            $code = (string) random_int(1000, 9999);
            if (! in_array($code, $used, true)) {
                return $code;
            }
        }
        throw ValidationException::withMessages(['line' => 'The shared number is full. Try again later.']);
    }
}
