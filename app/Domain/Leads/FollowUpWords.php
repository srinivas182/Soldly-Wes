<?php

namespace App\Domain\Leads;

use Illuminate\Support\Carbon;

/**
 * A call-back written in a note, made into a follow-up (Sprint 54.1, QA 22 Dec 2026): "call back Friday",
 * "ring her tomorrow", "phone them on Monday". Only a call with a day is taken; anything else stays a note.
 */
final class FollowUpWords
{
    private const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /** @return array{text: string, due: Carbon}|null the follow-up and its day (9 am Sydney, in UTC) */
    public static function fromNote(?string $note, ?Carbon $now = null): ?array
    {
        $note = (string) $note;
        $pattern = '/\b(call|ring|phone)\b(?:\s+(?:them|him|her|back|again))*(?:\s+(?:back|again))?\s+(?:on\s+|this\s+|next\s+)?(today|tomorrow|'.implode('|', self::DAYS).')\b/i';
        if (preg_match($pattern, $note, $m) !== 1) {
            return null;
        }
        $today = ($now ?? now())->copy()->setTimezone('Australia/Sydney')->startOfDay();
        $word = strtolower($m[2]);
        $day = match ($word) {
            'today' => $today,
            'tomorrow' => $today->copy()->addDay(),
            default => $today->copy()->next(ucfirst($word)),
        };

        return ['text' => 'Call back', 'due' => $day->setTime(9, 0)->utc()];
    }
}
