<?php

namespace App\Domain\Academy;

use App\Domain\Academy\Jobs\WriteMoreQuestions;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Adaptive quizzes (Sprint 42.2). Each quiz serves up to 3 live questions at the person's level for the lesson:
 * a right answer moves them up a level, a wrong one down. A question answered correctly is never asked again;
 * unseen questions come before ones answered wrongly. When the unseen pool runs low the AI is asked to write
 * more, which wait for review before anyone sees them.
 */
class QuizEngine
{
    public const PER_QUIZ = 3;

    /** The person's level for this lesson, replaying their answers in order. */
    public function level(User $user, Lesson $lesson): int
    {
        $level = 1;
        foreach (DB::table('academy_answers')->where('user_id', $user->id)->where('lesson_id', $lesson->id)->orderBy('answered_at')->orderBy('id')->pluck('correct') as $correct) {
            $level = $correct ? min(3, $level + 1) : max(1, $level - 1);
        }

        return $level;
    }

    /**
     * Pick this quiz's questions. Empty when the lesson has no questions, or every one has been answered correctly.
     *
     * @return Collection<int, QuizQuestion>
     */
    public function serve(User $user, Lesson $lesson): Collection
    {
        $level = $this->level($user, $lesson);
        $right = DB::table('academy_answers')->where('user_id', $user->id)->where('lesson_id', $lesson->id)->where('correct', true)->pluck('question_id')->map(fn ($id) => (int) $id)->all();
        $seen = DB::table('academy_answers')->where('user_id', $user->id)->where('lesson_id', $lesson->id)->pluck('question_id')->map(fn ($id) => (int) $id)->flip()->all();
        $pool = $lesson->liveQuestions()->whereNotIn('id', $right)->get();

        $picked = $pool->sortBy(fn (QuizQuestion $q) => [isset($seen[$q->id]) ? 1 : 0, abs($q->level - $level), mt_rand(0, 999)])
            ->take(self::PER_QUIZ)->values();

        $unseen = $pool->filter(fn (QuizQuestion $q) => ! isset($seen[$q->id]))->count();
        if ($unseen - $picked->count() < self::PER_QUIZ) {
            $this->askForMore($lesson);
        }

        return $picked;
    }

    /** True when the lesson has questions and this person has answered every live one correctly. */
    public function mastered(User $user, Lesson $lesson): bool
    {
        $live = $lesson->liveQuestions()->pluck('id');
        if ($live->isEmpty()) {
            return false;
        }

        return DB::table('academy_answers')->where('user_id', $user->id)->where('correct', true)->whereIn('question_id', $live->all())->distinct()->count('question_id') === $live->count();
    }

    /**
     * Mark the served questions and record every answer.
     *
     * @param  list<int>  $servedIds
     * @param  array<int|string, mixed>  $answers  question id => chosen option index
     * @return array{score: int, results: list<array{id: int, question: string, options: list<string>, chosen: int|null, correct: bool, answer: int, explanation: string|null}>}
     */
    public function mark(User $user, Lesson $lesson, array $servedIds, array $answers): array
    {
        $questions = $lesson->questions()->whereIn('id', $servedIds)->get()->keyBy('id');
        $level = $this->level($user, $lesson);
        $results = [];
        $right = 0;
        foreach ($servedIds as $id) {
            $q = $questions->get($id);
            if (! $q instanceof QuizQuestion) {
                continue;
            }
            $chosen = $answers[$id] ?? $answers[(string) $id] ?? null;
            $correct = is_numeric($chosen) && (int) $chosen === $q->answer;
            $right += $correct ? 1 : 0;
            DB::table('academy_answers')->insert(['user_id' => $user->id, 'lesson_id' => $lesson->id, 'question_id' => $q->id, 'correct' => $correct, 'level' => $level, 'answered_at' => now()]);
            $level = $correct ? min(3, $level + 1) : max(1, $level - 1);
            $results[] = ['id' => $q->id, 'question' => $q->question, 'options' => $q->options, 'chosen' => is_numeric($chosen) ? (int) $chosen : null, 'correct' => $correct, 'answer' => $q->answer, 'explanation' => $q->explanation];
        }

        return ['score' => $results === [] ? 0 : (int) round($right / count($results) * 100), 'results' => $results];
    }

    /** At most once a day per lesson, ask the AI for more questions (they wait for review). */
    private function askForMore(Lesson $lesson): void
    {
        if (! app(QuestionWriter::class)->available()) {
            return;
        }
        if (Cache::add('academy:more-questions:'.$lesson->id, true, now()->addDay())) {
            WriteMoreQuestions::dispatch($lesson->id);
        }
    }
}
