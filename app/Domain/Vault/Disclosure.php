<?php

namespace App\Domain\Vault;

use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Pdf\PdfException;
use App\Domain\Pdf\PdfStamper;
use App\Domain\Sale\SaleDates;
use App\Domain\Sale\Sales;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentShare;
use App\Domain\Vault\Models\DocumentVersion;
use App\Domain\Vault\Notifications\DocumentsShared;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tracked sharing of vault documents with buyers. Each buyer gets one private link per listing,
 * opened with a code to their mobile. Every version given is recorded with when it was opened,
 * downloaded and acknowledged, so the seller can prove a buyer had the disclosure before signing.
 * Copies are stamped with the buyer's name; the original bytes sit unchanged underneath.
 */
class Disclosure
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Outbox $outbox,
        private readonly Vault $vault,
        private readonly PdfStamper $stamper,
    ) {}

    /**
     * Give documents to a buyer (their current versions) and send them their link.
     *
     * @param  iterable<Document>  $documents
     *
     * @throws ValidationException
     */
    public function share(Listing $listing, Contact $contact, iterable $documents, ?Offer $offer = null, ?User $by = null, bool $notify = true): DisclosureLink
    {
        $mobile = Phone::normalise((string) $contact->mobile);
        if ($mobile === null || ! Phone::isMobile($mobile)) {
            throw ValidationException::withMessages(['contact' => ($contact->displayName()).' has no Australian mobile number. Buyers open shared documents with a code to their mobile.']);
        }

        $given = [];
        $link = DB::transaction(function () use ($listing, $contact, $documents, $offer, $by, $mobile, &$given): DisclosureLink {
            $link = $this->linkFor($listing, $contact, $mobile, $offer, $by);
            foreach ($documents as $document) {
                if ($document->listing_id !== $listing->id || $document->current_version_id === null) {
                    continue;
                }
                if ($this->give($link, $document, (int) $document->current_version_id)) {
                    $given[] = $document->title;
                }
            }

            return $link;
        });

        if ($given !== []) {
            $this->audit->log('document.shared', $listing, [], ['link' => $link->id, 'contact' => $contact->id, 'documents' => $given], $by);
            $this->outbox->record('disclosure_link', $link->id, 'document.shared', ['listing_id' => $listing->id, 'documents' => $given], $listing->agency_id);
            if ($notify) {
                $this->send($link, $given);
            }
            // SA: serving the Form 1 can start the buyer's cooling-off later than signing.
            if (strtoupper((string) $listing->state) === 'SA' && ($sale = app(Sales::class)->current($listing)) !== null) {
                app(SaleDates::class)->recalculate($sale);
            }
        }

        return $link;
    }

    /**
     * Documents the seller has set to go to every buyer: given automatically when a buyer with a
     * verified mobile makes an offer or asks for the documents.
     */
    public function autoShare(Listing $listing, Contact $contact, ?Offer $offer = null): ?DisclosureLink
    {
        $documents = Document::query()->where('listing_id', $listing->id)->where('sharing', 'buyers')->whereNotNull('current_version_id')->get();
        if ($documents->isEmpty() || ! Phone::isMobile((string) Phone::normalise((string) $contact->mobile))) {
            return null;
        }

        return $this->share($listing, $contact, $documents, $offer);
    }

    /**
     * A new version of a document: everyone who had the old one gets the new one, and is asked to
     * acknowledge it again.
     */
    public function reshare(DocumentVersion $version): int
    {
        $document = $version->document;
        $links = DisclosureLink::query()->whereNull('revoked_at')
            ->whereIn('id', DocumentShare::query()->where('document_id', $document->id)->whereNull('superseded_at')->where('document_version_id', '!=', $version->id)->select('disclosure_link_id'))
            ->get();
        foreach ($links as $link) {
            DB::transaction(fn () => $this->give($link, $document, $version->id));
            $this->send($link, [$document->title.' (new version)']);
        }
        if ($links->isNotEmpty()) {
            $this->audit->log('document.reshared', $document->listing, [], ['document' => $document->id, 'version' => $version->version, 'buyers' => $links->count()]);
        }

        return $links->count();
    }

    /** The buyer opened their link (after the mobile code). */
    public function opened(DisclosureLink $link): void
    {
        $link->forceFill(['first_opened_at' => $link->first_opened_at ?? now(), 'last_opened_at' => now()])->save();
        DocumentShare::query()->where('disclosure_link_id', $link->id)->whereNull('superseded_at')->whereNull('opened_at')->update(['opened_at' => now()]);
    }

    /**
     * A stamped copy for the buyer. PDFs carry the buyer's name and the date along the bottom of
     * every page; other files (and PDFs that can't be changed) are given as they are.
     *
     * @return array{bytes: string, name: string, mime: string}
     */
    public function copy(DocumentShare $share): array
    {
        $share->loadMissing('version.document', 'link');
        $bytes = $this->vault->read($share->version);
        if ($share->version->mime === 'application/pdf') {
            try {
                $bytes = $this->stamper->stamp($bytes, sprintf(
                    'Copy for %s, given %s through '.Brand::name().'. %s, version %d (SHA-256 %s).',
                    $share->link->name,
                    $share->given_at->copy()->setTimezone('Australia/Sydney')->format('j M Y'),
                    $share->version->document->title,
                    $share->version->version,
                    substr($share->version->sha256, 0, 16),
                ));
            } catch (PdfException) {
                // Password-protected or unusual PDFs go out unstamped; the share record still proves delivery.
            }
        }
        $share->forceFill(['opened_at' => $share->opened_at ?? now(), 'downloaded_at' => $share->downloaded_at ?? now()])->save();
        $this->audit->log('document.downloaded_by_buyer', $share->link->listing, [], ['link' => $share->disclosure_link_id, 'version' => $share->document_version_id]);

        return ['bytes' => $bytes, 'name' => Vault::fileName($share->version), 'mime' => $share->version->mime];
    }

    /** The buyer confirms they received everything currently given to them. */
    public function acknowledge(DisclosureLink $link, ?string $ip, ?string $agent): int
    {
        $count = DocumentShare::query()->where('disclosure_link_id', $link->id)->whereNull('superseded_at')->whereNull('acknowledged_at')
            ->update(['acknowledged_at' => now(), 'ack_ip' => $ip, 'ack_agent' => Str::limit((string) $agent, 250, ''), 'opened_at' => DB::raw('coalesce(opened_at, CURRENT_TIMESTAMP)')]);
        if ($count > 0) {
            $this->audit->log('document.acknowledged', $link->listing, [], ['link' => $link->id, 'documents' => $count]);
            $this->outbox->record('disclosure_link', $link->id, 'document.acknowledged', ['listing_id' => $link->listing_id, 'documents' => $count], $link->agency_id);
        }

        return $count;
    }

    public function revoke(DisclosureLink $link, ?User $by): void
    {
        $link->forceFill(['revoked_at' => now()])->save();
        $this->audit->log('disclosure.revoked', $link->listing, [], ['link' => $link->id], $by);
    }

    /** Send the link again (for example after the buyer lost the email). */
    public function resend(DisclosureLink $link, ?User $by): void
    {
        $this->send($link, []);
        $this->audit->log('disclosure.resent', $link->listing, [], ['link' => $link->id], $by);
    }

    /**
     * Signing-gate items (QLD Form 2 and certificates, VIC Section 32 and contract) whose current
     * document this buyer has not acknowledged. Empty means the contract can go to them to sign.
     *
     * @return list<array{rule: string, label: string, problem: string}>
     */
    public function missingFor(Listing $listing, Contact $contact): array
    {
        $checklist = app(ComplianceChecklist::class);
        $rules = ComplianceChecklist::rules($listing);
        $link = DisclosureLink::query()->where('listing_id', $listing->id)->where('contact_id', $contact->id)->whereNull('revoked_at')->latest('id')->first();
        $missing = [];
        foreach ($checklist->sync($listing) as $key => $item) {
            /** @var ComplianceItem $item */
            if ($rules[$key]['gate'] !== 'signing' || $item->status === 'not_applicable' || $item->overridden_at !== null) {
                continue;
            }
            $version = $item->document?->current_version_id;
            if ($item->status !== 'done' || $version === null) {
                $missing[] = ['rule' => $key, 'label' => $rules[$key]['label'], 'problem' => 'not in the vault yet'];

                continue;
            }
            $share = $link === null ? null : DocumentShare::query()->where('disclosure_link_id', $link->id)->where('document_version_id', $version)->first();
            if ($share?->acknowledged_at === null) {
                $missing[] = ['rule' => $key, 'label' => $rules[$key]['label'], 'problem' => $share === null ? 'not given to this buyer' : 'not acknowledged by this buyer yet'];
            }
        }

        return $missing;
    }

    /**
     * Buyers the seller can share with: people who made offers, inspected or asked about this
     * listing. Those with a link are listed too.
     *
     * @return Collection<int, Contact>
     */
    public function candidates(Listing $listing): Collection
    {
        $ids = collect()
            ->merge(Offer::query()->visible()->where('listing_id', $listing->id)->pluck('contact_id'))
            ->merge(InspectionAttendance::query()->where('listing_id', $listing->id)->pluck('contact_id'))
            ->merge(Conversation::query()->where('listing_id', $listing->id)->pluck('contact_id'))
            ->filter()->unique()->values();

        return Contact::query()->withoutGlobalScopes()->whereIn('id', $ids)->whereNull('merged_into_id')->orderBy('name')->get();
    }

    /**
     * Buyers who asked for the documents from the listing page and haven't been given any yet.
     *
     * @return Collection<int, Contact>
     */
    public function requests(Listing $listing): Collection
    {
        $asked = Conversation::query()->where('listing_id', $listing->id)
            ->whereIn('id', DB::table('enquiries')->join('messages', 'messages.enquiry_id', '=', 'enquiries.id')
                ->where('enquiries.listing_id', $listing->id)->where('enquiries.meta->documents', true)->select('messages.conversation_id'))
            ->pluck('contact_id');
        $given = DisclosureLink::query()->where('listing_id', $listing->id)->pluck('contact_id');

        return Contact::query()->withoutGlobalScopes()->whereIn('id', $asked->diff($given)->filter()->values())->orderBy('name')->get();
    }

    private function linkFor(Listing $listing, Contact $contact, string $mobile, ?Offer $offer, ?User $by): DisclosureLink
    {
        $link = DisclosureLink::query()->where('listing_id', $listing->id)->where('contact_id', $contact->id)->whereNull('revoked_at')->latest('id')->lockForUpdate()->first();
        if ($link !== null) {
            if ($offer !== null && $link->offer_id === null) {
                $link->forceFill(['offer_id' => $offer->id])->save();
            }

            return $link;
        }
        $token = Str::random(40);

        return DisclosureLink::query()->create([
            'listing_id' => $listing->id,
            'agency_id' => $listing->agency_id,
            'contact_id' => $contact->id,
            'offer_id' => $offer?->id,
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => Crypt::encryptString($token),
            'name' => $contact->displayName(),
            'email' => $contact->email,
            'mobile' => $mobile,
            'created_by' => $by?->id,
        ]);
    }

    /** Give one version; supersede the buyer's older versions of the same document. Returns false if they already had it. */
    private function give(DisclosureLink $link, Document $document, int $versionId): bool
    {
        $exists = DocumentShare::query()->where('disclosure_link_id', $link->id)->where('document_version_id', $versionId)->exists();
        if ($exists) {
            return false;
        }
        DocumentShare::query()->where('disclosure_link_id', $link->id)->where('document_id', $document->id)->whereNull('superseded_at')->update(['superseded_at' => now()]);
        DocumentShare::query()->create(['disclosure_link_id' => $link->id, 'document_id' => $document->id, 'document_version_id' => $versionId, 'given_at' => now()]);

        return true;
    }

    /**
     * @param  list<string>  $titles
     */
    private function send(DisclosureLink $link, array $titles): void
    {
        if ($link->email === null) {
            return;
        }
        Notification::route('mail', $link->email)->notify(new DocumentsShared($link, $titles));
        $link->forceFill(['sent_at' => now()])->save();
    }
}
