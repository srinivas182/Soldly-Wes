<?php

namespace App\Domain\Inbox\Email;

use App\Domain\Enquiry\Enums\EnquirySource;

/**
 * Reads enquiry emails that portals send to a listing's relay address. The well-known portals'
 * layouts are "Label: value" lines; anything else is kept as a plain message from the sender.
 */
class PortalEmailParser
{
    private const SENDERS = [
        'realestate.com.au' => EnquirySource::RealEstateComAu,
        'domain.com.au' => EnquirySource::Domain,
        'homely.com.au' => EnquirySource::Homely,
        'view.com.au' => EnquirySource::OtherPortal,
        'reiwa.com.au' => EnquirySource::OtherPortal,
        'allhomes.com.au' => EnquirySource::Domain,
    ];

    private const LABELS = [
        'name' => ['name', 'full name', 'from', 'enquirer', 'contact name', 'customer name'],
        'email' => ['email', 'email address', 'e-mail'],
        'phone' => ['phone', 'mobile', 'phone number', 'contact number', 'telephone', 'mobile number'],
        'message' => ['message', 'comments', 'comment', 'enquiry', 'enquiry message', 'question', 'questions'],
    ];

    /**
     * @return array{source: EnquirySource, portal: string, name: string|null, email: string|null, phone: string|null, message: string}
     */
    public function parse(MimeMessage $mail): array
    {
        $from = (string) MimeMessage::address($mail->header('from'));
        $domain = strtolower((string) substr(strrchr($from, '@') ?: '', 1));
        $source = EnquirySource::OtherPortal;
        $portal = $domain !== '' ? $domain : 'email';
        foreach (self::SENDERS as $known => $value) {
            if ($domain === $known || str_ends_with($domain, '.'.$known)) {
                $source = $value;
                $portal = $known;
            }
        }

        $fields = ['name' => null, 'email' => null, 'phone' => null, 'message' => null];
        $lines = preg_split('/\r?\n/', $mail->text) ?: [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*([A-Za-z][A-Za-z \-]{1,30}?)\s*:\s*(.*)$/', $line, $m) !== 1) {
                continue;
            }
            $label = strtolower(trim($m[1]));
            foreach (self::LABELS as $field => $labels) {
                if ($fields[$field] === null && in_array($label, $labels, true)) {
                    $value = trim($m[2]);
                    if ($field === 'message') {
                        // The message may run over the following lines until the next label or the end.
                        $rest = [];
                        foreach (array_slice($lines, $i + 1) as $next) {
                            if (preg_match('/^\s*[A-Za-z][A-Za-z \-]{1,30}\s*:\s*\S/', $next) === 1) {
                                break;
                            }
                            $rest[] = $next;
                        }
                        $value = trim($value."\n".implode("\n", $rest));
                    }
                    $fields[$field] = $value !== '' ? $value : null;
                }
            }
        }
        $replyTo = MimeMessage::address($mail->header('reply-to'));
        $email = $fields['email'] !== null && filter_var($fields['email'], FILTER_VALIDATE_EMAIL) !== false ? strtolower($fields['email']) : null;
        $isPortal = $source !== EnquirySource::OtherPortal || $fields['email'] !== null;

        return [
            'source' => $isPortal ? $source : EnquirySource::Email,
            'portal' => $isPortal ? $portal : 'email',
            'name' => $fields['name'] ?? MimeMessage::displayName($mail->header('reply-to') ?? $mail->header('from')),
            'email' => $email ?? ($replyTo !== null && ! str_ends_with($replyTo, $domain) ? $replyTo : ($isPortal ? null : $from)),
            'phone' => $fields['phone'],
            'message' => $fields['message'] ?? ($mail->replyText() !== '' ? $mail->replyText() : (string) $mail->header('subject')),
        ];
    }
}
