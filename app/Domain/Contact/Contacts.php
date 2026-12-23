<?php

namespace App\Domain\Contact;

use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactConsent;
use App\Domain\Trust\TrustSignals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Finding or creating the one contact record for a person, within its owner: an agency, or a
 * private seller for their own sale.
 */
class Contacts
{
    /**
     * @param  array{agency_id: int|null, owner_user_id: int|null}  $owner
     * @return Builder<Contact>
     */
    public static function owned(array $owner): Builder
    {
        return Contact::query()->whereNull('merged_into_id')
            ->when($owner['owner_user_id'] !== null,
                fn (Builder $q) => $q->where('owner_user_id', $owner['owner_user_id']),
                fn (Builder $q) => $q->whereNull('owner_user_id')->where('agency_id', $owner['agency_id']));
    }

    /**
     * The contact with this email or mobile, filling in anything missing; or a new one.
     *
     * @param  array{agency_id: int|null, owner_user_id: int|null}  $owner
     */
    public function match(array $owner, ?string $name, ?string $email, ?string $phone, string $source = 'enquiry', string $kind = 'buyer'): Contact
    {
        $email = $email !== null && trim($email) !== '' ? mb_strtolower(trim($email)) : null;
        $mobile = Phone::normalise($phone);
        $name = $name !== null && trim($name) !== '' ? trim($name) : null;

        $contact = null;
        if ($email !== null) {
            $contact = self::owned($owner)->where('email', $email)->first();
        }
        if ($contact === null && $mobile !== null) {
            $contact = self::owned($owner)->where('mobile', $mobile)->first();
        }
        if ($contact === null) {
            $contact = Contact::query()->create([...$owner, 'name' => $name, 'email' => $email, 'mobile' => $mobile, 'source' => $source, 'kind' => $kind]);
        } else {
            $contact->forceFill([
                'name' => $contact->name ?? $name,
                'email' => $contact->email ?? $email,
                'mobile' => $contact->mobile ?? $mobile,
                // Sprint 54.4 (owner, 23 Dec 2026): someone who asks to sell is a seller, even if they first came as a buyer.
                'kind' => $kind === 'vendor' ? 'vendor' : $contact->kind,
            ])->save();
        }
        app(TrustSignals::class)->contact($contact, $phone); // fake-buyer warnings (Sprint 17.5)

        return $contact;
    }

    public function giveConsent(Contact $contact, string $source, ?string $channel = null, ?string $noticeVersion = null, ?string $wording = null): void
    {
        if (! $contact->consents()->where('purpose', 'marketing')->whereNull('withdrawn_at')->where('channel', $channel)->exists()) {
            $consent = ContactConsent::query()->create(['contact_id' => $contact->id, 'purpose' => 'marketing', 'channel' => $channel, 'source' => $source, 'notice_version' => $noticeVersion, 'given_at' => now()]);
            if ($wording !== null) {
                $consent->forceFill(['wording' => $wording])->save();
            }
        }
    }

    /** STOP, unsubscribe or a request: no more marketing on any channel. */
    public function optOut(Contact $contact): void
    {
        $contact->forceFill(['opted_out_at' => now()])->save();
        $contact->consents()->whereNull('withdrawn_at')->update(['withdrawn_at' => now()]);
    }

    /** Merge a duplicate into the record kept: its conversations, consents and details move over. */
    public function merge(Contact $keep, Contact $duplicate): void
    {
        if ($keep->is($duplicate)) {
            return;
        }
        DB::transaction(function () use ($keep, $duplicate): void {
            $duplicate->consents()->update(['contact_id' => $keep->id]);
            DB::table('conversations')->where('contact_id', $duplicate->id)->update(['contact_id' => $keep->id]);
            $keep->forceFill([
                'name' => $keep->name ?? $duplicate->name,
                'email' => $keep->email ?? $duplicate->email,
                'mobile' => $keep->mobile ?? $duplicate->mobile,
                'notes' => trim(($keep->notes ?? '')."\n".($duplicate->notes ?? '')) ?: null,
            ])->save();
            $duplicate->forceFill(['merged_into_id' => $keep->id])->save();
            $duplicate->delete();
        });
    }
}
