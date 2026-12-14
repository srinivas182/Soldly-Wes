<?php

namespace App\Domain\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Ai\WordingChecks;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The AI course builder (Sprint 41.2). HQ (and, from 41.4, agencies HQ allows) gives a topic and who it's for;
 * the AI drafts the outline, lesson text and quiz. The result is always a draft marked "AI draft": a person
 * reads and publishes it. Contact details and links are taken out of anything the AI writes.
 */
class CourseBuilder
{
    private const RULES = <<<'TXT'
You write short, practical training courses for Australian real estate sales agents on {brand}.

Rules you must follow:
1. Australian English. Plain, clear words. Speak to the agent as "you".
2. Practical and specific: what to say and do, with short example phrases in quotes where useful.
3. Be careful with law: never state a specific law, fine, licence rule or number of days. Where rules differ, say "check your state's rules".
4. No phone numbers, email addresses, links, brand names of other companies, or names of real people.
5. Never encourage misleading buyers or vendors, invented offers, underquoting or pressure selling.
6. Each lesson body: 150 to 300 words of plain text. Separate paragraphs with a blank line. You may use one short list where each line starts with "- ". No headings, no bold, no emojis.
7. Each lesson has 2 or 3 multiple-choice questions, each with 3 or 4 options, exactly one right answer ("answer" is the 0-based index of the right option), and a one-sentence explanation.

Reply with JSON only:
{"title": "...", "summary": "one sentence", "lessons": [{"title": "...", "minutes": 5, "body": "...", "quiz": [{"question": "...", "options": ["...", "..."], "answer": 0, "explanation": "..."}]}]}
TXT;

    public function __construct(private readonly AiClient $ai, private readonly CourseEditor $editor) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'topic' => ['required', 'string', 'in:'.implode(',', array_keys(Course::TOPICS))],
            'subject' => ['required', 'string', 'min:5', 'max:200'],
            'audience' => ['required', 'string', 'in:new,experienced,principals'],
            'level' => ['required', 'string', 'in:'.implode(',', array_keys(Course::LEVELS))],
            'lessons' => ['required', 'integer', 'min:3', 'max:8'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Ask the AI for a course and save it as a draft.
     *
     * @param  array{topic: string, subject: string, audience: string, level: string, lessons: int|string, notes?: string|null}  $brief
     *
     * @throws ValidationException when the AI is unavailable or its reply can't be used
     */
    public function build(?int $agencyId, array $brief, User $by): Course
    {
        if (! $this->ai->available()) {
            throw ValidationException::withMessages(['ai' => 'The AI isn’t available right now. Please try again later.']);
        }
        $audience = ['new' => 'agents in their first two years', 'experienced' => 'experienced agents', 'principals' => 'agency principals and team leaders'][$brief['audience']] ?? 'agents';
        $count = max(3, min(8, (int) $brief['lessons']));
        $ask = "Write a course.\nTopic area: ".(Course::TOPICS[$brief['topic']] ?? $brief['topic'])
            ."\nSubject: ".Str::squish($brief['subject'])
            ."\nFor: {$audience}\nLevel: ".(Course::LEVELS[$brief['level']] ?? $brief['level'])
            ."\nNumber of lessons: {$count}"
            .(filled($brief['notes'] ?? null) ? "\nHQ's notes (follow them unless they break the rules): ".Str::squish((string) $brief['notes']) : '');

        try {
            $json = $this->ai->complete((string) config('ai.models.writer'), Brand::text(self::RULES), [['type' => 'text', 'text' => $ask]], 8000)->json();
        } catch (AiException $e) {
            throw ValidationException::withMessages(['ai' => $e->getMessage()]);
        }

        $lessons = $this->lessons($json['lessons'] ?? null, $count);
        if ($lessons === []) {
            throw ValidationException::withMessages(['ai' => 'The AI reply could not be used. Please try again.']);
        }

        return DB::transaction(function () use ($agencyId, $brief, $json, $lessons, $by): Course {
            $course = $this->editor->create($agencyId, [
                'title' => $this->clean($json['title'] ?? null, 120) ?: Str::limit(Str::squish($brief['subject']), 120, ''),
                'summary' => $this->clean($json['summary'] ?? null, 400),
                'topic' => $brief['topic'],
                'level' => $brief['level'],
            ], $by, aiDraft: true);
            foreach ($lessons as $i => $l) {
                $lesson = $course->lessons()->create(['title' => $l['title'], 'body' => $l['body'], 'minutes' => $l['minutes'], 'position' => $i]);
                foreach ($l['quiz'] as $q => $question) {
                    $lesson->questions()->create([...$question, 'position' => $q]);
                }
            }

            return $course;
        });
    }

    /**
     * Keep only well-formed lessons and questions.
     *
     * @return list<array{title: string, minutes: int, body: string, quiz: list<array{question: string, options: list<string>, answer: int, explanation: string|null}>}>
     */
    private function lessons(mixed $raw, int $count): array
    {
        $out = [];
        foreach (is_array($raw) ? array_slice($raw, 0, $count) : [] as $l) {
            if (! is_array($l)) {
                continue;
            }
            $title = $this->clean($l['title'] ?? null, 120);
            $body = $this->body($l['body'] ?? null);
            if ($title === '' || $body === '') {
                continue;
            }
            $quiz = [];
            foreach (is_array($l['quiz'] ?? null) ? array_slice($l['quiz'], 0, 5) : [] as $q) {
                if (! is_array($q) || ! is_array($q['options'] ?? null)) {
                    continue;
                }
                $options = array_values(array_filter(array_map(fn ($o) => is_string($o) ? $this->clean($o, 200) : '', array_slice($q['options'], 0, 5)), fn (string $o) => $o !== ''));
                $answer = is_numeric($q['answer'] ?? null) ? (int) $q['answer'] : -1;
                $question = $this->clean($q['question'] ?? null, 300);
                if ($question === '' || count($options) < 2 || $answer < 0 || $answer >= count($options) || count($options) !== count($q['options'])) {
                    continue;
                }
                $quiz[] = ['question' => $question, 'options' => $options, 'answer' => $answer, 'explanation' => $this->clean($q['explanation'] ?? null, 400) ?: null];
            }
            $out[] = ['title' => $title, 'minutes' => max(2, min(30, is_numeric($l['minutes'] ?? null) ? (int) $l['minutes'] : 5)), 'body' => $body, 'quiz' => $quiz];
        }

        return $out;
    }

    private function clean(mixed $text, int $max): string
    {
        return is_string($text) ? Str::limit($this->scrub(Str::squish($text)), $max, '') : '';
    }

    private function body(mixed $text): string
    {
        if (! is_string($text)) {
            return '';
        }
        $text = preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $text)) ?? '';

        return trim(Str::limit($this->scrub($text), 6000, ''));
    }

    /** Take out phone numbers, email addresses and links, however the AI wrote them. */
    private function scrub(string $text): string
    {
        for ($i = 0; $i < 10 && ($found = WordingChecks::contactDetails($text)) !== []; $i++) {
            $text = str_replace($found, '', $text);
        }

        return trim($text);
    }
}
