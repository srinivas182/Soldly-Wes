<?php

namespace App\Domain\Inbox\Email;

use App\Domain\Ai\AiClient;
use App\Support\Brand;
use Throwable;

/**
 * Enquiries in another language (Juwai's are often in Chinese) get an English translation from
 * SoldSolo's assistant, shown under the original, which is always kept (Sprint 13.5).
 */
class EnquiryTranslator
{
    public function __construct(private readonly AiClient $ai) {}

    public static function needsTranslation(string $text): bool
    {
        // Mostly not Latin script: Chinese, Japanese, Korean, Arabic, Thai, Cyrillic and so on.
        $letters = preg_match_all('/\p{L}/u', $text);
        $latin = preg_match_all('/\p{Latin}/u', $text);

        return $letters > 0 && $latin / $letters < 0.5;
    }

    /** The message with an English translation under it, or the message as it was. */
    public function withTranslation(string $message): string
    {
        if (trim($message) === '' || ! self::needsTranslation($message) || ! $this->ai->available()) {
            return $message;
        }
        try {
            $english = trim($this->ai->complete((string) config('ai.models.checker'),
                'Translate this property enquiry into plain Australian English. Keep names, numbers, prices, addresses and contact details exactly as written. Reply with the translation only.',
                [['type' => 'text', 'text' => mb_substr($message, 0, 4000)]], 800)->text);
        } catch (Throwable) {
            return $message;
        }

        return $english !== '' ? $message."\n\nIn English (translated by ".Brand::name()."'s assistant):\n".$english : $message;
    }
}
