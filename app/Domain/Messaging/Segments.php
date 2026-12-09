<?php

namespace App\Domain\Messaging;

/** How many SMS parts a message takes: 160/153 characters in GSM-7, 70/67 otherwise. */
final class Segments
{
    private const GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞ ÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€";

    public static function count(string $text): int
    {
        $length = 0;
        $gsm = true;
        foreach (mb_str_split($text) as $char) {
            if (! str_contains(self::GSM, $char)) {
                $gsm = false;
                break;
            }
            $length += in_array($char, ['^', '{', '}', '\\', '[', '~', ']', '|', '€'], true) ? 2 : 1;
        }
        if (! $gsm) {
            $length = mb_strlen($text);

            return $length <= 70 ? 1 : (int) ceil($length / 67);
        }

        return $length <= 160 ? 1 : (int) ceil($length / 153);
    }
}
