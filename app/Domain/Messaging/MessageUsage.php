<?php

namespace App\Domain\Messaging;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SMS and WhatsApp usage: counted per agency each month against the plan's allowance (then billed
 * per message on the next invoice), and per private sale against the fair-use cap included in the
 * seller's package.
 */
class MessageUsage
{
    /** Message channels; ID checks share the table under their own channel. */
    public const CHANNELS = ['sms', 'whatsapp'];

    public function __construct(private readonly Settings $settings, private readonly StripeClient $stripe) {}

    /** Refuses a message that would take a private sale over its fair-use cap. */
    public function ensureAllowed(Conversation $conversation, int $segments): void
    {
        if ($conversation->owner_user_id === null) {
            return; // agencies: beyond the allowance is billed, never blocked
        }
        $used = (int) DB::table('message_usage')->where('owner_user_id', $conversation->owner_user_id)->where('listing_id', $conversation->listing_id)->whereIn('channel', self::CHANNELS)->sum('segments');
        $cap = (int) $this->settings->get('messaging.seller_cap', 300);
        if ($used + $segments > $cap) {
            throw ValidationException::withMessages(['body' => "You have used the {$cap} text messages included with your package. Reply by email instead, or ask us for more."]);
        }
    }

    public function record(Conversation $conversation, string $channel, int $segments): void
    {
        $key = [
            'agency_id' => $conversation->owner_user_id === null ? $conversation->agency_id : null,
            'owner_user_id' => $conversation->owner_user_id,
            'listing_id' => $conversation->owner_user_id !== null ? $conversation->listing_id : null,
            'period' => now()->setTimezone('Australia/Sydney')->format('Y-m'),
            'channel' => $channel,
        ];
        DB::transaction(function () use ($key, $segments): void {
            $row = DB::table('message_usage')->where($key)->lockForUpdate()->first();
            if ($row === null) {
                DB::table('message_usage')->insert($key + ['messages' => 1, 'segments' => $segments, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('message_usage')->where('id', $row->id)->update(['messages' => DB::raw('messages + 1'), 'segments' => DB::raw('segments + '.$segments), 'updated_at' => now()]);
            }
        });
    }

    public function allowance(Agency $agency): int
    {
        $slug = AgencySubscription::query()->where('agency_id', $agency->id)->with('plan')->first()?->plan->slug ?? 'starter';
        /** @var array<string, int> $allowances */
        $allowances = (array) $this->settings->get('messaging.allowance', []);

        return (int) ($allowances[$slug] ?? 0);
    }

    /**
     * This month's (or another month's) messages for an agency.
     *
     * @return array{period: string, allowance: int, used: int, sms: int, whatsapp: int, over: int}
     */
    public function summary(Agency $agency, ?string $period = null): array
    {
        $period ??= now()->setTimezone('Australia/Sydney')->format('Y-m');
        $rows = DB::table('message_usage')->where('agency_id', $agency->id)->whereNull('owner_user_id')->where('period', $period)->whereIn('channel', self::CHANNELS)->pluck('segments', 'channel');
        $used = (int) $rows->sum();
        $allowance = $this->allowance($agency);

        return ['period' => $period, 'allowance' => $allowance, 'used' => $used, 'sms' => (int) ($rows['sms'] ?? 0), 'whatsapp' => (int) ($rows['whatsapp'] ?? 0), 'over' => max(0, $used - $allowance)];
    }

    /** Adds last month's messages beyond the allowance to each agency's next Stripe invoice. */
    public function bill(string $period): int
    {
        $billed = 0;
        /** @var array<string, int> $prices */
        $prices = (array) $this->settings->get('messaging.overage_cents', ['sms' => 8, 'whatsapp' => 10]);
        foreach (DB::table('message_usage')->whereNull('owner_user_id')->whereNotNull('agency_id')->where('period', $period)->whereIn('channel', self::CHANNELS)->whereNull('stripe_invoice_item')->distinct()->pluck('agency_id') as $agencyId) {
            $agency = Agency::query()->whereKey($agencyId)->first();
            if ($agency === null || $agency->stripe_customer_id === null) {
                continue;
            }
            $summary = $this->summary($agency, $period);
            if ($summary['over'] === 0) {
                DB::table('message_usage')->where('agency_id', $agency->id)->where('period', $period)->whereIn('channel', self::CHANNELS)->update(['stripe_invoice_item' => 'none', 'updated_at' => now()]);

                continue;
            }
            // Charge SMS parts first, then WhatsApp, for the messages beyond the allowance.
            $smsOver = min($summary['over'], $summary['sms']);
            $waOver = $summary['over'] - $smsOver;
            $amount = $smsOver * (int) ($prices['sms'] ?? 8) + $waOver * (int) ($prices['whatsapp'] ?? 10);
            $item = $this->stripe->post('/v1/invoiceitems', [
                'customer' => $agency->stripe_customer_id,
                'amount' => $amount,
                'currency' => 'aud',
                'description' => "SMS and WhatsApp beyond your plan's {$summary['allowance']} messages ({$period}): {$summary['over']} messages",
            ], idempotencyKey: "soldly-messages-{$agency->id}-{$period}");
            DB::table('message_usage')->where('agency_id', $agency->id)->where('period', $period)->whereIn('channel', self::CHANNELS)->update(['stripe_invoice_item' => (string) $item['id'], 'updated_at' => now()]);
            DB::table('message_usage')->where('agency_id', $agency->id)->where('period', $period)->where('channel', 'sms')->update(['billed_segments' => $smsOver]);
            DB::table('message_usage')->where('agency_id', $agency->id)->where('period', $period)->where('channel', 'whatsapp')->update(['billed_segments' => $waOver]);
            $billed++;
        }

        return $billed;
    }
}
