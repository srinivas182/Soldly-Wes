<?php

namespace App\Domain\Verification;

use App\Domain\Ai\AiClient;
use App\Domain\Offer\Models\Offer;
use App\Domain\Verification\Jobs\ReadFinanceProof;
use App\Domain\Verification\Models\FinanceProof;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * A buyer's pre-approval letter or proof of funds. The AI reads the lender, amount, expiry and name;
 * the name must match the buyer's verified ID (or their name on the offer). The seller only ever
 * sees the badge, never the letter. Files are deleted after 90 days or when the buyer asks.
 */
class FinanceProofs
{
    private const DISK = 'local';

    private const SYSTEM = <<<'TXT'
You read one Australian home loan pre-approval (conditional approval) letter or a proof of funds document.
Reply with JSON only: {"kind": "preapproval"|"funds"|"other", "lender": string|null, "amount": number|null (whole dollars), "expires_on": "YYYY-MM-DD"|null, "names": [the borrower or account holder names exactly as written]}.
If it is not a pre-approval letter or proof of funds, use "other". Never guess an amount or a date that is not written.
TXT;

    public function __construct(private readonly AiClient $ai) {}

    public function upload(Offer $offer, UploadedFile $file, string $kind, bool $shareAmount): FinanceProof
    {
        $path = 'finance/'.Str::random(40).'.'.($file->extension() ?: 'pdf');
        Storage::disk(self::DISK)->put($path, (string) $file->get());
        $proof = FinanceProof::query()->create([
            'offer_id' => $offer->id, ...BuyerIdentity::keys($offer->contact),
            'kind' => $kind, 'status' => 'reading', 'share_amount' => $shareAmount, 'path' => $path, 'mime' => $file->getMimeType(),
        ]);
        ReadFinanceProof::dispatch($proof->id);

        return $proof;
    }

    public function read(FinanceProof $proof): void
    {
        if ($proof->path === null || ! Storage::disk(self::DISK)->exists($proof->path) || ! $this->ai->available()) {
            $proof->forceFill(['status' => 'unreadable'])->save();

            return;
        }
        $bytes = (string) Storage::disk(self::DISK)->get($proof->path);
        $block = $proof->mime === 'application/pdf'
            ? ['type' => 'document', 'media_type' => 'application/pdf', 'data' => base64_encode($bytes)]
            : ['type' => 'image', 'media_type' => (string) $proof->mime, 'data' => base64_encode($bytes)];
        try {
            $data = $this->ai->complete((string) config('verification.models.finance_reader'), self::SYSTEM, [$block, ['type' => 'text', 'text' => 'Read this document.']], 400)->json();
        } catch (Throwable $e) {
            report($e);
            $proof->forceFill(['status' => 'unreadable'])->save();

            return;
        }
        $kind = (string) ($data['kind'] ?? 'other');
        $names = array_values(array_filter((array) ($data['names'] ?? []), 'is_string'));
        if (! in_array($kind, ['preapproval', 'funds'], true) || $names === []) {
            $proof->forceFill(['status' => 'unreadable'])->save();

            return;
        }
        $offer = $proof->offer;
        $verified = BuyerIdentity::current($offer?->contact);
        $buyerNames = $verified !== null ? [$verified->name()] : array_filter([$offer?->contact?->name, ...($offer->current->buyer_names ?? [])]);
        $matches = false;
        foreach ($names as $name) {
            foreach ($buyerNames as $buyer) {
                $matches = $matches || BuyerIdentity::namesMatch($name, $buyer);
            }
        }
        $expires = is_string($data['expires_on'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['expires_on']) === 1 ? Carbon::parse($data['expires_on']) : null;
        $proof->forceFill([
            'status' => 'read',
            'kind' => $kind,
            'lender' => is_string($data['lender'] ?? null) ? mb_substr($data['lender'], 0, 120) : null,
            'amount_cents' => is_numeric($data['amount'] ?? null) ? (int) round((float) $data['amount'] * 100) : null,
            'expires_on' => $expires,
            'name_on_letter' => mb_substr(implode(', ', $names), 0, 190),
            'name_matches' => $matches,
        ])->save();
    }

    public function delete(FinanceProof $proof): void
    {
        if ($proof->path !== null) {
            Storage::disk(self::DISK)->delete($proof->path);
        }
        $proof->delete();
    }

    /** Daily: letters older than 90 days are deleted; the badge details stay until the pre-approval expires. */
    public function deleteOldFiles(): int
    {
        $count = 0;
        FinanceProof::query()->whereNotNull('path')->where('created_at', '<', now()->subDays((int) config('verification.finance_keep_days', 90)))->each(function (FinanceProof $proof) use (&$count): void {
            Storage::disk(self::DISK)->delete((string) $proof->path);
            $proof->forceFill(['path' => null, 'file_deleted_at' => now()])->save();
            $count++;
        });

        return $count;
    }

    /** The newest current badge for this offer's buyer. */
    public static function badgeFor(Offer $offer): ?string
    {
        $keys = BuyerIdentity::keys($offer->contact);
        $proof = FinanceProof::query()->where('status', 'read')
            ->where(fn ($q) => $q->where('offer_id', $offer->id)
                ->when($keys['mobile_hash'] !== null, fn ($q) => $q->orWhere('mobile_hash', $keys['mobile_hash']))
                ->when($keys['email_hash'] !== null, fn ($q) => $q->orWhere('email_hash', $keys['email_hash'])))
            ->latest('id')->get()->first(fn (FinanceProof $p) => $p->current());

        return $proof?->badge($offer->current?->price_cents);
    }
}
