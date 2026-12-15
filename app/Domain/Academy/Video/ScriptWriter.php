<?php

namespace App\Domain\Academy\Video;

use App\Domain\Academy\Models\Lesson;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Ai\WordingChecks;
use App\Support\Brand;
use Illuminate\Support\Str;

/** Turns a lesson into a spoken presenter script (Sprint 42.4). HQ edits it before making the video. */
class ScriptWriter
{
    public const WORDS_PER_MINUTE = 140;

    private const RULES = <<<'TXT'
You write scripts for a presenter in short training videos on {brand}'s Academy for Australian real estate agents.

Rules:
1. Write only what the presenter says: no headings, stage directions, lists, emojis or "[pause]" notes.
2. Australian English, warm and plain, speaking to the agent as "you". Short sentences that sound natural aloud.
3. Open with why the lesson matters in one or two sentences, teach the key points with a short example of what to say, and close with one thing to try this week.
4. Keep every fact from the lesson; never add laws, numbers, fees or deadlines that aren't in it. Where the lesson says to check state rules, say so.
5. No names of real people or companies, no contact details or links.
6. Aim for about {words} words.
TXT;

    public function __construct(private readonly AiClient $ai) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    public function write(Lesson $lesson): ?string
    {
        if (! $this->ai->available()) {
            return null;
        }
        $words = max(120, min(900, $lesson->minutes * self::WORDS_PER_MINUTE));
        $rules = strtr(Brand::text(self::RULES), ['{words}' => (string) $words]);
        try {
            $text = $this->ai->complete((string) config('ai.models.writer'), $rules, [['type' => 'text', 'text' => "Lesson: {$lesson->title}\n\n".Str::limit((string) $lesson->body, 8000, '')]], 2500)->text;
        } catch (AiException) {
            return null;
        }
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $text)));
        foreach (WordingChecks::contactDetails($text) as $found) {
            $text = str_replace($found, '', $text);
        }

        return $text === '' ? null : Str::limit($text, 9000, '');
    }

    /** Roughly how many minutes a script runs. */
    public static function minutes(?string $script): float
    {
        return round(str_word_count((string) $script) / self::WORDS_PER_MINUTE, 1);
    }
}
