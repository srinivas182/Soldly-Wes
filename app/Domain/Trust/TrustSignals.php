<?php

namespace App\Domain\Trust;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Trust\Models\TrustSignal;
use App\Domain\Verification\BuyerIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fake-buyer warnings (Sprint 17.5). Each signal is a plain fact about a buyer, shared across Soldly
 * by their email and mobile (hashed, like ID checks). Sellers and agents see a warning that says
 * what was noticed; nothing is ever blocked or hidden because of it.
 */
class TrustSignals
{
    /** Offers on homes this far apart (km) within a week look like a scam pattern. */
    public const FAR_KM = 150;

    public const LOOKBACK_DAYS = 90;

    /** A contact has just been created or updated: check the email and number themselves. */
    public function contact(Contact $contact, ?string $phoneAsGiven = null): void
    {
        $this->safely(function () use ($contact, $phoneAsGiven): void {
            $domain = Str::lower((string) Str::after((string) $contact->email, '@'));
            if ($domain !== '' && in_array($domain, (array) config('trust.disposable_domains'), true)) {
                $this->record($contact, 'disposable_email', $domain);
            }
            $mobile = Phone::normalise($contact->mobile);
            if ($mobile !== null && str_starts_with($mobile, '+615')) {
                $this->record($contact, 'virtual_number', null); // 05 numbers are location-independent (internet) numbers
            }
            $raw = preg_replace('/[^\d+]/', '', (string) ($phoneAsGiven ?? $contact->mobile)) ?? '';
            if ($raw !== '' && ((str_starts_with($raw, '+') && ! str_starts_with($raw, '+61')) || (str_starts_with($raw, '00') && ! str_starts_with($raw, '0061')))) {
                $this->recordFor($contact->email, $raw, 'overseas_number', null, null, self::LOOKBACK_DAYS);
            }
        });
    }

    /** Offers on several homes far apart in a week. */
    public function offer(Offer $offer): void
    {
        $this->safely(function () use ($offer): void {
            $contact = $offer->contact;
            if ($contact === null) {
                return;
            }
            $contactIds = $this->sameBuyer($contact->email, $contact->mobile);
            $listings = Listing::acrossAgencies()->whereIn('id', Offer::query()->whereIn('contact_id', $contactIds)->where('created_at', '>=', now()->subWeek())->pluck('listing_id'))
                ->whereNotNull('latitude')->get(['id', 'latitude', 'longitude', 'suburb_name']);
            if ($listings->count() < 3) {
                return;
            }
            $max = 0.0;
            foreach ($listings as $a) {
                foreach ($listings as $b) {
                    $max = max($max, self::km((float) $a->latitude, (float) $a->longitude, (float) $b->latitude, (float) $b->longitude));
                }
            }
            if ($max >= self::FAR_KM) {
                $this->record($contact, 'offers_far_apart', $listings->count().' homes, up to '.(int) round($max).' km apart', $offer->listing_id, oncePerDays: 7);
            }
        });
    }

    /** An ID check that didn't pass. */
    public function idFailed(?string $email, ?string $mobile, ?int $listingId): void
    {
        $this->safely(fn () => $this->recordFor($email, $mobile, 'id_failed', null, $listingId, 30));
    }

    /** The same words sent about three or more homes in a week. */
    public function message(Message $message): void
    {
        $this->safely(function () use ($message): void {
            $body = Str::lower(Str::squish($message->body));
            $conversation = $message->conversation;
            if ($message->direction !== 'in' || $message->sender_kind !== 'contact' || mb_strlen($body) < 40 || $conversation?->contact === null) {
                return;
            }
            $hash = hash('sha256', $body);
            $message->forceFill(['meta' => [...($message->meta ?? []), 'body_hash' => $hash]])->saveQuietly();
            $listings = Message::query()->where('meta->body_hash', $hash)->where('messages.created_at', '>=', now()->subWeek())
                ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')->distinct()->count('conversations.listing_id');
            if ($listings >= 3) {
                $this->record($conversation->contact, 'copied_messages', $listings.' homes', $conversation->listing_id, oncePerDays: 7);
            }
        });
    }

    /**
     * What a seller sees about a buyer: a level and the plain reasons.
     *
     * @return array{level: string|null, reasons: list<string>}
     */
    public function riskFor(?Contact $contact): array
    {
        if ($contact === null) {
            return ['level' => null, 'reasons' => []];
        }
        $keys = BuyerIdentity::keys($contact);
        if ($keys['email_hash'] === null && $keys['mobile_hash'] === null) {
            return ['level' => null, 'reasons' => []];
        }
        $kinds = TrustSignal::query()->where('created_at', '>=', now()->subDays(self::LOOKBACK_DAYS))
            ->where(fn ($q) => $q->when($keys['email_hash'] !== null, fn ($q) => $q->orWhere('email_hash', $keys['email_hash']))
                ->when($keys['mobile_hash'] !== null, fn ($q) => $q->orWhere('mobile_hash', $keys['mobile_hash'])))
            ->distinct()->pluck('kind')->all();
        // A current verified ID outweighs a throwaway email or a virtual number.
        if (BuyerIdentity::current($contact) !== null) {
            $kinds = array_values(array_diff($kinds, ['disposable_email', 'virtual_number', 'overseas_number']));
        }
        $score = count($kinds) + (in_array('id_failed', $kinds, true) ? 1 : 0) + (in_array('offers_far_apart', $kinds, true) ? 1 : 0);

        return [
            'level' => match (true) {
                $score >= 3 => 'high', $score === 2 => 'medium', $score === 1 => 'low', default => null
            },
            'reasons' => array_values(array_map(fn (string $k) => TrustSignal::WORDS[$k] ?? $k, array_intersect(array_keys(TrustSignal::WORDS), $kinds))),
        ];
    }

    private function record(Contact $contact, string $kind, ?string $detail, ?int $listingId = null, int $oncePerDays = self::LOOKBACK_DAYS): void
    {
        $this->recordFor($contact->email, $contact->mobile, $kind, $detail, $listingId, $oncePerDays);
    }

    private function recordFor(?string $email, ?string $mobile, string $kind, ?string $detail, ?int $listingId, int $oncePerDays): void
    {
        $keys = BuyerIdentity::keysFor($email, $mobile);
        if ($keys['email_hash'] === null && $keys['mobile_hash'] === null) {
            return;
        }
        $exists = TrustSignal::query()->where('kind', $kind)->where('created_at', '>=', now()->subDays($oncePerDays))
            ->where(fn ($q) => $q->when($keys['email_hash'] !== null, fn ($q) => $q->orWhere('email_hash', $keys['email_hash']))
                ->when($keys['mobile_hash'] !== null, fn ($q) => $q->orWhere('mobile_hash', $keys['mobile_hash'])))->exists();
        if (! $exists) {
            TrustSignal::query()->create([...$keys, 'kind' => $kind, 'detail' => $detail !== null ? Str::limit($detail, 300, '') : null, 'listing_id' => $listingId]);
        }
        // Keep the level on every contact record for this buyer, for lists and filters.
        foreach (Contact::query()->withoutGlobalScopes()->whereIn('id', $this->sameBuyer($email, $mobile))->get() as $c) {
            $level = $this->riskFor($c)['level'];
            if ($c->risk_level !== $level) {
                DB::table('contacts')->where('id', $c->id)->update(['risk_level' => $level]);
            }
        }
    }

    /**
     * Every contact record (across sellers and agencies) with this email or mobile.
     *
     * @return list<int>
     */
    private function sameBuyer(?string $email, ?string $mobile): array
    {
        $email = filled($email) ? mb_strtolower(trim((string) $email)) : null;
        $mobile = Phone::normalise($mobile);
        if ($email === null && $mobile === null) {
            return [];
        }

        return array_values(array_map('intval', Contact::query()->withoutGlobalScopes()
            ->where(fn ($q) => $q->when($email !== null, fn ($q) => $q->orWhereRaw('lower(email) = ?', [$email]))->when($mobile !== null, fn ($q) => $q->orWhere('mobile', $mobile)))
            ->limit(500)->pluck('id')->all()));
    }

    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Trust checks never break the thing that triggered them. */
    private function safely(callable $check): void
    {
        try {
            $check();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
