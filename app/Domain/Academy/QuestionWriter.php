<?php

namespace App\Domain\Academy;

use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\QuizQuestion;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Ai\WordingChecks;
use App\Support\Brand;
use Illuminate\Support\Str;

/**
 * The AI writes new quiz questions for a lesson (Sprint 42.2). New questions are saved with status "review":
 * nobody is asked them until a person approves them in the Academy's review list.
 */
class QuestionWriter
{
    private const RULES = <<<'TXT'
You write multiple-choice questions for {brand}'s Academy, which trains Australian real estate agents.

Write new questions that test understanding and judgement of the lesson below, not memory of its wording.
Levels: 1 = easy (recall a key point), 2 = medium (apply it to a simple situation), 3 = hard (a realistic situation with a judgement call or a common mistake).

Rules:
1. Australian English, plain words. One clearly right answer, three plausible wrong answers.
2. Only test what the lesson says or what follows directly from it. Never invent laws, numbers or deadlines.
3. Never encourage misleading buyers or vendors, underquoting or pressure selling.
4. Don't repeat or reword the existing questions.
5. No names of real people or companies, no contact details or links.

Reply with JSON only:
{"questions": [{"level": 1, "question": "...", "options": ["...", "...", "...", "..."], "answer": 0, "explanation": "one sentence"}]}
TXT;

    public function __construct(private readonly AiClient $ai) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /**
     * Ask for new questions at the given levels. Returns how many were saved for review.
     *
     * @param  array<int, int>  $perLevel  level => how many
     * @param  string  $status  "review" normally; "live" only inside a draft course that a person reviews before publishing
     */
    public function write(Lesson $lesson, array $perLevel = [1 => 2, 2 => 2, 3 => 2], string $status = 'review'): int
    {
        $perLevel = array_filter(array_map(fn ($n) => max(0, min(5, (int) $n)), $perLevel));
        if ($perLevel === [] || ! $this->ai->available()) {
            return 0;
        }
        $existing = $lesson->questions()->where('status', '!=', 'rejected')->pluck('question')->map(fn ($q) => '- '.$q)->implode("\n");
        $want = collect($perLevel)->map(fn (int $n, int $level) => "{$n} at level {$level}")->implode(', ');
        $ask = "Lesson: {$lesson->title}\n\n".Str::limit((string) $lesson->body, 6000, '')."\n\nExisting questions:\n".($existing ?: '(none)')."\n\nWrite {$want}.";

        try {
            $json = $this->ai->complete((string) config('ai.models.writer'), Brand::text(self::RULES), [['type' => 'text', 'text' => $ask]], 3000)->json();
        } catch (AiException) {
            return 0;
        }

        /** @var array<string, true> $known */
        $known = [];
        foreach ($lesson->questions()->pluck('question') as $q) {
            $known[mb_strtolower(trim((string) $q))] = true;
        }
        $saved = 0;
        $position = (int) $lesson->questions()->max('position') + 1;
        foreach (is_array($json['questions'] ?? null) ? array_slice($json['questions'], 0, 15) : [] as $q) {
            $row = $this->clean($q);
            if ($row === null || isset($known[mb_strtolower($row['question'])]) || ($perLevel[$row['level']] ?? 0) <= 0) {
                continue;
            }
            $perLevel[$row['level']]--;
            $known[mb_strtolower($row['question'])] = true;
            $lesson->questions()->create([...$row, 'status' => $status, 'source' => 'ai', 'position' => $position++]);
            $saved++;
        }

        return $saved;
    }

    /** @return array{level: int, question: string, options: list<string>, answer: int, explanation: string|null}|null */
    private function clean(mixed $q): ?array
    {
        if (! is_array($q) || ! is_array($q['options'] ?? null) || ! is_string($q['question'] ?? null)) {
            return null;
        }
        $text = fn (mixed $t, int $max) => is_string($t) ? Str::limit(Str::squish($t), $max, '') : '';
        $options = array_values(array_map(fn ($o) => $text($o, 200), array_slice($q['options'], 0, 5)));
        $answer = is_numeric($q['answer'] ?? null) ? (int) $q['answer'] : -1;
        $level = is_numeric($q['level'] ?? null) ? (int) $q['level'] : 0;
        $question = $text($q['question'], 300);
        if ($question === '' || count($options) < 2 || in_array('', $options, true) || $answer < 0 || $answer >= count($options) || ! isset(QuizQuestion::LEVELS[$level])) {
            return null;
        }
        if (WordingChecks::contactDetails($question.' '.implode(' ', $options)) !== []) {
            return null;
        }

        return ['level' => $level, 'question' => $question, 'options' => $options, 'answer' => $answer, 'explanation' => $text($q['explanation'] ?? null, 400) ?: null];
    }
}
