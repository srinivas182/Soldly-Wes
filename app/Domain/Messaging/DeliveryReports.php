<?php

namespace App\Domain\Messaging;

use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use Illuminate\Support\Facades\DB;

/**
 * Amazon SES's delivery reports (Sprint 33.6). A hard bounce stops further marketing email to that
 * address; a complaint ("this is spam") opts the person out of the agency's marketing at once
 * (Spam Act 2003). Both show on the newsletter's report.
 */
class DeliveryReports
{
    public function __construct(private readonly Contacts $contacts) {}

    /** @param  array<string, mixed>  $notice  SES's notification (notificationType) or event (eventType) */
    public function handle(array $notice): string
    {
        $type = (string) ($notice['notificationType'] ?? $notice['eventType'] ?? '');
        $mail = (array) ($notice['mail'] ?? []);
        if ($type === 'Bounce') {
            $bounce = (array) ($notice['bounce'] ?? []);
            if (($bounce['bounceType'] ?? '') !== 'Permanent') {
                return 'soft_bounce'; // SES keeps trying; nothing to change
            }
            foreach ($this->emails((array) ($bounce['bouncedRecipients'] ?? [])) as $email) {
                $this->recipient($mail, $email, 'bounced_at');
                Contact::query()->whereRaw('lower(email) = ?', [$email])->whereNull('email_bounced_at')->update(['email_bounced_at' => now(), 'updated_at' => now()]);
            }

            return 'bounce';
        }
        if ($type === 'Complaint') {
            foreach ($this->emails((array) (($notice['complaint'] ?? [])['complainedRecipients'] ?? [])) as $email) {
                $agencyId = $this->recipient($mail, $email, 'complained_at');
                $q = Contact::query()->whereRaw('lower(email) = ?', [$email])->whereNull('opted_out_at');
                // The agency that sent it, when we can tell; otherwise every agency's copy of them.
                foreach (($agencyId !== null ? $q->where('agency_id', $agencyId) : $q)->get() as $contact) {
                    $this->contacts->optOut($contact);
                }
            }

            return 'complaint';
        }

        return 'ignored';
    }

    /**
     * Marks the newsletter recipient; returns the agency that sent it.
     *
     * @param  array<string, mixed>  $mail
     */
    private function recipient(array $mail, string $email, string $column): ?int
    {
        $ref = null;
        foreach ((array) ($mail['headers'] ?? []) as $h) {
            if (strtolower((string) ($h['name'] ?? '')) === 'x-soldly-ref') {
                $ref = (string) ($h['value'] ?? '');
            }
        }
        $q = DB::table('newsletter_recipients')->join('newsletters', 'newsletters.id', '=', 'newsletter_recipients.newsletter_id')
            ->join('contacts', 'contacts.id', '=', 'newsletter_recipients.contact_id')->whereRaw('lower(contacts.email) = ?', [$email]);
        $row = match (true) {
            $ref !== null && $ref !== '' => (clone $q)->where('newsletter_recipients.token', $ref)->first(['newsletter_recipients.id', 'newsletters.agency_id']),
            is_string($mail['messageId'] ?? null) => (clone $q)->where('newsletter_recipients.ses_message_id', $mail['messageId'])->first(['newsletter_recipients.id', 'newsletters.agency_id']),
            default => null,
        } ?? $q->where('newsletter_recipients.sent_at', '>=', now()->subDays(3))->orderByDesc('newsletter_recipients.sent_at')->first(['newsletter_recipients.id', 'newsletters.agency_id']);
        if ($row === null) {
            return null;
        }
        DB::table('newsletter_recipients')->where('id', (int) $row->id)->whereNull($column)->update([$column => now(), 'updated_at' => now()]);

        return (int) $row->agency_id;
    }

    /**
     * @param  array<int, mixed>  $recipients
     * @return list<string>
     */
    private function emails(array $recipients): array
    {
        $out = [];
        foreach ($recipients as $r) {
            $email = strtolower(trim((string) (((array) $r)['emailAddress'] ?? '')));
            if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $out[] = $email;
            }
        }

        return array_values(array_unique($out));
    }
}
