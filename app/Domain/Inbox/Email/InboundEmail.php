<?php

namespace App\Domain\Inbox\Email;

use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Routes one received email: replies to a conversation's address (from the buyer, or from the
 * seller or agent answering by email), and portal enquiry emails sent to a listing's relay
 * address. Automatic replies and SoldSolo's own emails are ignored so nothing loops.
 */
class InboundEmail
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly ListingEnquiries $enquiries,
        private readonly PortalEmailParser $portals,
    ) {}

    /**
     * @param  list<string>  $recipients  addresses SES received it for
     * @return list<string> what happened, for the log
     */
    public function handle(string $raw, array $recipients): array
    {
        if (strlen($raw) > self::MAX_BYTES) {
            return ['too_large'];
        }
        $mail = MimeMessage::parse($raw);
        $from = MimeMessage::address($mail->header('from'));
        if ($from === null || $this->isAutomatic($mail) || $from === mb_strtolower((string) config('mail.from.address'))) {
            return ['ignored'];
        }
        $domain = mb_strtolower((string) config('inbox.inbound_domain'));
        $results = [];
        foreach (array_unique(array_map('mb_strtolower', $recipients)) as $to) {
            if ($domain === '' || ! str_ends_with($to, '@'.$domain)) {
                continue;
            }
            $local = strstr($to, '@', true) ?: '';
            $results[] = match (true) {
                preg_match('/^c-([a-z0-9]{24})(?:\+c[1-9][0-9]{0,3})?$/', $local, $m) === 1 => $this->reply($m[1], $from, $mail),
                preg_match('/^listing-([0-9a-z]{26})$/', $local, $m) === 1 => $this->portalEnquiry($m[1], $mail),
                default => 'unknown_address',
            };
        }

        return $results;
    }

    private function reply(string $token, string $from, MimeMessage $mail): string
    {
        $conversation = Conversation::query()->with('contact')->where('reply_token', $token)->first();
        if ($conversation === null) {
            return 'unknown_conversation';
        }
        $text = $mail->replyText();
        if ($text === '') {
            return 'empty';
        }

        // The seller or an agent answering from their own mail: send it on to the buyer.
        $user = User::query()->where('email', $from)->first();
        if ($user !== null && $this->inbox->isTeam($conversation, $user) && $conversation->contact?->email !== $from) {
            $this->inbox->reply($conversation, $user, $text, 'email');

            return 'team_reply';
        }

        $known = $conversation->contact?->email === $from;
        $this->inbox->receive($conversation, $text, 'email', 'contact', $known ? [] : ['from' => $from, 'unverified_sender' => true]);
        if (! $known) {
            Log::info('Inbox: reply from an address other than the buyer\'s', ['conversation' => $conversation->id]);
        }

        return 'buyer_reply';
    }

    private function portalEnquiry(string $publicId, MimeMessage $mail): string
    {
        $listing = Listing::acrossAgencies()->where('public_id', $publicId)->first();
        if ($listing === null) {
            return 'unknown_listing';
        }
        $data = $this->portals->parse($mail);
        if ($data['email'] === null && $data['phone'] === null) {
            return 'no_contact_details';
        }
        $this->enquiries->receive($listing, [
            'name' => $data['name'] ?? 'Buyer',
            'email' => $data['email'] ?? '',
            'phone' => $data['phone'],
            'message' => app(EnquiryTranslator::class)->withTranslation((string) $data['message']),
        ], $data['source'], 'email:'.mb_substr((string) ($mail->header('message-id') ?? sha1($mail->text)), 0, 100));

        return 'portal_enquiry';
    }

    private function isAutomatic(MimeMessage $mail): bool
    {
        $auto = strtolower((string) $mail->header('auto-submitted'));
        $precedence = strtolower((string) $mail->header('precedence'));

        return ($auto !== '' && $auto !== 'no')
            || in_array($precedence, ['bulk', 'junk', 'auto_reply', 'list'], true)
            || $mail->header('x-autoreply') !== null
            || $mail->header('x-autorespond') !== null;
    }
}
