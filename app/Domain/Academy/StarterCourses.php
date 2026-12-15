<?php

namespace App\Domain\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\Lesson;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Installs and upgrades HQ's starter library (Sprints 41.1 and 42.1). Runs on every deploy.
 *
 * - First time (HQ has no courses): every starter course is installed and published.
 * - Later versions: each starter course is upgraded in place, but only if HQ hasn't edited it. Lessons are
 *   updated by position, so their IDs (and agents' progress) are kept, and new lessons are added at the end.
 *   A starter course HQ deleted is not brought back.
 */
class StarterCourses
{
    /** @return array{added: int, upgraded: int} */
    public function sync(): array
    {
        if (! Course::query()->whereNull('agency_id')->exists()) {
            return ['added' => $this->install(), 'upgraded' => 0];
        }

        return ['added' => 0, 'upgraded' => $this->upgrade()];
    }

    /** Installs the library when HQ has no courses yet. Returns how many were added. */
    public function install(): int
    {
        if (Course::query()->whereNull('agency_id')->exists()) {
            return 0;
        }

        return DB::transaction(function (): int {
            foreach (StarterLibrary::courses() as $i => $def) {
                /** @var Course $course */
                $course = Course::query()->create([
                    'agency_id' => null,
                    'slug' => Str::slug($def['title']),
                    'status' => 'published',
                    'position' => $i,
                    ...$this->fields($def),
                ]);
                $this->lessons($course, $def['key'], $def['lessons']);
            }

            return count(StarterLibrary::courses());
        });
    }

    /** Upgrades starter courses on an older version that HQ hasn't edited. Returns how many changed. */
    public function upgrade(): int
    {
        $changed = 0;
        foreach (StarterLibrary::courses() as $def) {
            $course = Course::query()->whereNull('agency_id')->where('starter_key', $def['key'])->first();
            if ($course === null || $course->hq_edited || $course->starter_version >= StarterLibrary::VERSION) {
                continue;
            }
            DB::transaction(function () use ($course, $def): void {
                $course->forceFill([...$this->fields($def), 'reviewed_by' => null, 'reviewed_at' => null])->save(); // new content: check again
                $this->lessons($course, $def['key'], $def['lessons']);
            });
            $changed++;
        }

        return $changed;
    }

    /**
     * @param  array{key: string, title: string, summary: string, topic: string, level: string, outcomes: list<string>}  $def
     * @return array<string, mixed>
     */
    private function fields(array $def): array
    {
        return [
            'title' => $def['title'],
            'summary' => $def['summary'],
            'topic' => $def['topic'],
            'level' => $def['level'],
            'outcomes' => $def['outcomes'],
            'checked_on' => StarterLibrary::CHECKED_ON,
            'starter_key' => $def['key'],
            'starter_version' => StarterLibrary::VERSION,
        ];
    }

    /**
     * Lessons by position: existing rows are updated (keeping progress), extra ones added, surplus removed.
     *
     * @param  list<array{title: string, minutes: int, body: string, quiz: list<array{question: string, options: list<string>, answer: int, explanation: string}>}>  $lessons
     */
    private function lessons(Course $course, string $key, array $lessons): void
    {
        /** @var array<int, Lesson> $unused */
        $unused = $course->lessons()->get()->keyBy('id')->all();
        // Same title first, so progress stays with the lesson it was earned on.
        $byTitle = [];
        foreach ($lessons as $i => $def) {
            foreach ($unused as $id => $l) {
                if (mb_strtolower($l->title) === mb_strtolower($def['title'])) {
                    $byTitle[$i] = $l;
                    unset($unused[$id]);
                    break;
                }
            }
        }
        foreach ($lessons as $i => $def) {
            $fields = ['title' => $def['title'], 'body' => $def['body'], 'minutes' => $def['minutes'], 'position' => $i];
            $row = $byTitle[$i] ?? null;
            if ($row === null && $unused !== []) {
                $row = array_shift($unused);
            }
            if ($row === null) {
                $row = $course->lessons()->create($fields);
            } else {
                $row->forceFill($fields)->save();
            }
            $this->questions($row, [
                ...array_map(fn (array $q) => [...$q, 'level' => 1], $def['quiz']),
                ...array_map(fn (array $q) => ['question' => $q[0], 'options' => $q[1], 'answer' => $q[2], 'explanation' => $q[3], 'level' => $q[4]], StarterQuestions::all()[$key][$i] ?? []),
            ]);
        }
        foreach ($unused as $l) {
            $l->delete();
        }
    }

    /**
     * Starter questions by their wording (Sprint 42.2): existing rows are updated so people's answers are kept,
     * new ones added, and starter questions no longer in the library removed. AI-written ones are left alone.
     *
     * @param  list<array{question: string, options: list<string>, answer: int, explanation: string, level: int}>  $questions
     */
    private function questions(Lesson $lesson, array $questions): void
    {
        $existing = $lesson->questions()->get()->keyBy(fn ($q) => mb_strtolower(trim($q->question)));
        $keep = [];
        foreach ($questions as $pos => $q) {
            $fields = ['options' => $q['options'], 'answer' => $q['answer'], 'explanation' => $q['explanation'], 'level' => $q['level'], 'position' => $pos, 'status' => 'live', 'source' => 'starter'];
            $row = $existing->get(mb_strtolower(trim($q['question'])));
            if ($row !== null) {
                $row->forceFill($fields)->save();
            } else {
                $row = $lesson->questions()->create(['question' => $q['question'], ...$fields]);
            }
            $keep[] = $row->id;
        }
        // Upgrades only touch courses HQ hasn't edited, so any other live non-AI question here came from an
        // older starter version (Sprint 41.1 saved those as "hq").
        $lesson->questions()->whereNotIn('id', $keep)->whereIn('source', ['starter', 'hq'])->where('status', 'live')->delete();
    }
}
