<?php

namespace App\Domain\Esign;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Esign\Models\EnvelopeEvent;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Esign\Notifications\EnvelopeFinished;
use App\Domain\Esign\Notifications\SignRequest;
use App\Domain\Listing\Models\Listing;
use App\Domain\Sale\Sales;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Vault\Disclosure;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Vault;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sending documents for signing, and each signer's steps: confirm their mobile, open the document,
 * agree to sign electronically, sign (typed or drawn), or decline. Signers go in order. When the
 * last one signs, the signed PDF is built and sealed, everyone gets a copy at once (Victoria
 * requires it), and a signed contract ticks "Contract signed" on the sale.
 */
class Envelopes
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Outbox $outbox,
        private readonly EsignPlans $plans,
        private readonly EsignUsage $usage,
        private readonly SignedDocument $signed,
        private readonly Vault $vault,
        private readonly Sales $sales,
    ) {}

    /**
     * @param  list<array{role: string, name: string, email: string, mobile: string, contact_id?: int|null}>  $signers  in signing order
     *
     * @throws ValidationException
     */
    public function send(Listing $listing, Document $document, string $kind, array $signers, bool $initialPages, ?User $by, bool $platform = false): Envelope
    {
        // SoldSolo's own documents (Get Help task agreements, Sprint 10) are not the seller's e-signing.
        if (! $platform && ! $this->plans->allowed($listing)) {
            throw ValidationException::withMessages(['esign' => 'Electronic signing comes with the Plus and Assisted packages, or as an add-on for this sale.']);
        }
        if (! array_key_exists($kind, Envelope::KINDS)) {
            throw ValidationException::withMessages(['kind' => 'Choose what this document is.']);
        }
        $version = $document->current;
        if ($document->listing_id !== $listing->id || $version === null || $version->mime !== 'application/pdf') {
            throw ValidationException::withMessages(['document' => 'Only PDFs can be signed. Upload the document as a PDF.']);
        }
        if ($signers === [] || count($signers) > 8) {
            throw ValidationException::withMessages(['signers' => 'Add between one and eight signers.']);
        }
        if ($kind === 'offer_acceptance' && strtoupper((string) $listing->state) !== 'WA') {
            throw ValidationException::withMessages(['kind' => 'The Offer and Acceptance is used in Western Australia. Choose "Contract of sale".']);
        }

        $rows = [];
        foreach ($signers as $i => $s) {
            $mobile = Phone::normalise($s['mobile']);
            if ($mobile === null || ! Phone::isMobile($mobile)) {
                throw ValidationException::withMessages(["signers.{$i}.mobile" => 'Enter an Australian mobile for '.$s['name'].'. Signers confirm it with a code.']);
            }
            $contact = isset($s['contact_id']) ? Contact::query()->withoutGlobalScopes()->find($s['contact_id']) : null;
            // QLD and VIC: a buyer may be sent the contract only after confirming the disclosure (Sprint 8 decision 2).
            if (in_array($kind, ['contract', 'offer_acceptance'], true) && $s['role'] === 'buyer') {
                if ($contact === null) {
                    throw ValidationException::withMessages(["signers.{$i}.contact_id" => 'Choose the buyer from your buyers, so '.Brand::name().' can check what they have been given.']);
                }
                $missing = app(Disclosure::class)->missingFor($listing, $contact);
                if ($missing !== []) {
                    throw ValidationException::withMessages(["signers.{$i}.contact_id" => 'The contract can\'t go to '.$s['name'].' yet. '.implode(' ', array_map(fn (array $m) => "{$m['label']}: {$m['problem']}.", $missing))]);
                }
            }
            $rows[] = ['role' => $s['role'], 'name' => trim($s['name']), 'email' => strtolower(trim($s['email'])), 'mobile' => $mobile, 'contact_id' => $contact?->id];
        }

        $envelope = DB::transaction(function () use ($listing, $document, $version, $kind, $rows, $initialPages, $by, $platform): Envelope {
            $envelope = Envelope::query()->create([
                'listing_id' => $listing->id,
                'agency_id' => $listing->agency_id,
                'sale_id' => $this->sales->current($listing)?->id,
                'document_id' => $document->id,
                'document_version_id' => $version->id,
                'kind' => $kind,
                'title' => $document->title,
                'status' => 'sent',
                'initial_pages' => $initialPages,
                'created_by' => $by?->id,
                'sent_at' => now(),
            ]);
            foreach ($rows as $i => $row) {
                $token = Str::random(40);
                EnvelopeSigner::query()->create([...$row, 'envelope_id' => $envelope->id, 'position' => $i + 1, 'token_hash' => hash('sha256', $token), 'token_encrypted' => Crypt::encryptString($token)]);
            }
            $this->event($envelope, null, 'sent', ['by' => $by?->name, 'signers' => count($rows)]);
            if (! $platform) {
                $this->usage->record($listing);
            }

            return $envelope;
        });

        $this->audit->log('envelope.sent', $listing, [], ['envelope' => $envelope->id, 'document' => $document->id, 'kind' => $kind], $by);
        $this->outbox->record('envelope', $envelope->id, 'envelope.sent', ['listing_id' => $listing->id], $listing->agency_id);
        $this->notifyNext($envelope);

        return $envelope;
    }

    /** The signer whose turn it is, or null when everyone has signed. */
    public function next(Envelope $envelope): ?EnvelopeSigner
    {
        return EnvelopeSigner::query()->where('envelope_id', $envelope->id)->whereNull('signed_at')->orderBy('position')->first();
    }

    public function isTurn(EnvelopeSigner $signer): bool
    {
        return $signer->envelope->open() && $this->next($signer->envelope)?->id === $signer->id;
    }

    public function opened(EnvelopeSigner $signer, ?string $ip): void
    {
        if (! EnvelopeEvent::query()->where('envelope_signer_id', $signer->id)->where('event', 'opened_link')->exists()) {
            $this->event($signer->envelope, $signer, 'opened_link', [], $ip);
        }
    }

    public function mobileVerified(EnvelopeSigner $signer, ?string $ip): void
    {
        $signer->forceFill(['mobile_verified_at' => now()])->save();
        $this->event($signer->envelope, $signer, 'mobile_confirmed', [], $ip);
    }

    /** The signer opened the document: record which version they saw. */
    public function viewed(EnvelopeSigner $signer, ?string $ip): void
    {
        if ($signer->viewed_at === null) {
            $signer->forceFill(['viewed_at' => now(), 'document_sha256' => $signer->envelope->version->sha256])->save();
            $this->event($signer->envelope, $signer, 'opened_document', ['sha256' => $signer->envelope->version->sha256], $ip);
        }
    }

    /**
     * @param  array{type: string, text?: string|null, image?: string|null}  $signature
     *
     * @throws ValidationException
     */
    public function sign(EnvelopeSigner $signer, array $signature, ?string $ip, ?string $agent): void
    {
        $envelope = $signer->envelope;
        if (! $this->isTurn($signer)) {
            throw ValidationException::withMessages(['signature' => $envelope->open() ? 'It isn\'t your turn to sign yet. We\'ll email you when it is.' : 'This document can no longer be signed.']);
        }
        if ($signer->mobile_verified_at === null || $signer->viewed_at === null) {
            throw ValidationException::withMessages(['signature' => 'Confirm your mobile and open the document before you sign.']);
        }
        $text = trim((string) ($signature['text'] ?? ''));
        if ($signature['type'] === 'typed' && mb_strlen($text) < 2) {
            throw ValidationException::withMessages(['text' => 'Type your full name to sign.']);
        }
        $image = (string) ($signature['image'] ?? '');
        if ($signature['type'] === 'drawn' && (SignedDocument::jpeg($image) === null || strlen($image) > 200000)) {
            throw ValidationException::withMessages(['image' => 'Draw your signature in the box.']);
        }

        DB::transaction(function () use ($signer, $envelope, $signature, $text, $image, $ip, $agent): void {
            $signer->forceFill([
                'consented_at' => now(),
                'consent_text' => (string) config('esign.consent'),
                'signed_at' => now(),
                'signature_type' => $signature['type'] === 'drawn' ? 'drawn' : 'typed',
                'signature_text' => $text !== '' ? Str::limit($text, 190, '') : $signer->name,
                'signature_image' => $signature['type'] === 'drawn' ? $image : null,
                'ip' => $ip,
                'user_agent' => Str::limit((string) $agent, 250, ''),
            ])->save();
            $this->event($envelope, $signer, 'consented', ['text' => (string) config('esign.consent')], $ip);
            $this->event($envelope, $signer, 'signed', ['type' => $signer->signature_type], $ip);
        });
        $this->audit->log('envelope.signed', $envelope->listing, [], ['envelope' => $envelope->id, 'signer' => $signer->id, 'role' => $signer->role]);

        if ($this->next($envelope->refresh()) === null) {
            $this->complete($envelope);
        } else {
            $this->notifyNext($envelope);
        }
    }

    public function decline(EnvelopeSigner $signer, string $reason, ?string $ip): void
    {
        $envelope = $signer->envelope;
        if (! $envelope->open() || $signer->signed_at !== null) {
            throw ValidationException::withMessages(['reason' => 'This document can no longer be declined.']);
        }
        $signer->forceFill(['declined_at' => now(), 'decline_reason' => trim($reason)])->save();
        $envelope->forceFill(['status' => 'declined'])->save();
        $this->event($envelope, $signer, 'declined', ['reason' => trim($reason)], $ip);
        $this->audit->log('envelope.declined', $envelope->listing, [], ['envelope' => $envelope->id, 'signer' => $signer->id]);
        $this->outbox->record('envelope', $envelope->id, 'envelope.declined', ['listing_id' => $envelope->listing_id, 'kind' => $envelope->kind], $envelope->agency_id);
        $this->notifyOwner($envelope, new EnvelopeFinished($envelope, 'declined', null, $signer->name.' declined: '.trim($reason)));
    }

    public function void(Envelope $envelope, string $reason, ?User $by): void
    {
        if (! $envelope->open()) {
            throw ValidationException::withMessages(['envelope' => 'Only documents still out for signing can be cancelled.']);
        }
        $envelope->forceFill(['status' => 'voided', 'voided_at' => now(), 'void_reason' => trim($reason)])->save();
        $this->event($envelope, null, 'cancelled', ['by' => $by?->name, 'reason' => trim($reason)]);
        $this->audit->log('envelope.voided', $envelope->listing, [], ['envelope' => $envelope->id, 'reason' => trim($reason)], $by);
        $this->outbox->record('envelope', $envelope->id, 'envelope.voided', ['listing_id' => $envelope->listing_id, 'kind' => $envelope->kind], $envelope->agency_id);
        foreach ($envelope->signers()->whereNotNull('notified_at')->get() as $signer) {
            Notification::route('mail', $signer->email)->notify(new EnvelopeFinished($envelope, 'voided', null, trim($reason)));
        }
    }

    /** Remind the signer whose turn it is, after a while, a few times at most. Returns how many were reminded. */
    public function remindDue(): int
    {
        $count = 0;
        Envelope::query()->where('status', 'sent')->get()->each(function (Envelope $envelope) use (&$count): void {
            $signer = $this->next($envelope);
            $since = $signer === null ? null : ($signer->reminded_at ?? $signer->notified_at);
            if ($signer === null || $since === null || $signer->reminders >= (int) config('esign.max_reminders')
                || $since->gt(now()->subHours((int) config('esign.remind_after_hours')))) {
                return;
            }
            Notification::route('mail', $signer->email)->notify(new SignRequest($signer, true));
            $signer->forceFill(['reminders' => $signer->reminders + 1, 'reminded_at' => now()])->save();
            $this->event($envelope, $signer, 'reminded');
            $count++;
        });

        return $count;
    }

    private function complete(Envelope $envelope): void
    {
        $pdf = $this->signed->build($envelope);
        $version = $this->vault->store($envelope->listing, $pdf, Str::slug($envelope->title).'-signed.pdf', $envelope->document->kind, null, null, [
            'title' => 'Signed: '.$envelope->title,
            'role' => 'esign',
            'name' => Brand::name().' e-sign',
        ]);
        $envelope->forceFill(['status' => 'completed', 'completed_at' => now(), 'signed_version_id' => $version->id, 'sealed_sha256' => $version->sha256])->save();
        $this->event($envelope, null, 'completed', ['sha256' => $version->sha256]);
        $this->audit->log('envelope.completed', $envelope->listing, [], ['envelope' => $envelope->id, 'version' => $version->id]);
        $this->outbox->record('envelope', $envelope->id, 'envelope.completed', ['listing_id' => $envelope->listing_id, 'kind' => $envelope->kind], $envelope->agency_id);

        foreach ($envelope->signers()->get() as $signer) {
            Notification::route('mail', $signer->email)->notify(new EnvelopeFinished($envelope, 'completed', $signer->url().'/signed.pdf'));
            if ($envelope->kind === 'offer_acceptance' && $signer->role === 'buyer') {
                $this->event($envelope, $signer, 'acceptance_communicated');
            }
        }
        $this->notifyOwner($envelope, new EnvelopeFinished($envelope, 'completed', url(($envelope->listing->seller_id !== null ? '/seller' : '/agency')."/listings/{$envelope->listing->public_id}/legal")));

        $sale = $envelope->sale_id !== null ? $this->sales->current($envelope->listing) : null;
        if ($sale !== null && $sale->id === $envelope->sale_id && in_array($envelope->kind, ['contract', 'offer_acceptance'], true)) {
            $this->sales->update($sale, 'contract_signed', ['done' => true, 'note' => 'Signed on '.Brand::name()], Brand::name().' e-sign', 'agent');
        }
    }

    private function notifyNext(Envelope $envelope): void
    {
        $signer = $this->next($envelope);
        if ($signer === null || $signer->notified_at !== null) {
            return;
        }
        Notification::route('mail', $signer->email)->notify(new SignRequest($signer));
        $signer->forceFill(['notified_at' => now()])->save();
        $this->event($envelope, $signer, 'asked_to_sign');
    }

    private function notifyOwner(Envelope $envelope, EnvelopeFinished $notification): void
    {
        $owner = $envelope->created_by !== null ? User::query()->find($envelope->created_by) : null;
        if ($owner !== null) {
            $owner->notify($notification);
        }
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function event(Envelope $envelope, ?EnvelopeSigner $signer, string $event, array $detail = [], ?string $ip = null): void
    {
        EnvelopeEvent::query()->create(['envelope_id' => $envelope->id, 'envelope_signer_id' => $signer?->id, 'event' => $event, 'detail' => $detail === [] ? null : $detail, 'ip' => $ip]);
    }
}
