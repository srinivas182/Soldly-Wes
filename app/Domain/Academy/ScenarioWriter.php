<?php

namespace App\Domain\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\CourseScenario;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Support\Brand;
use Illuminate\Support\Str;

/** The AI writes three practice scenarios for a course (Sprint 42.4), from its title and lessons. */
class ScenarioWriter
{
    private const RULES = <<<'TXT'
You design role-play practice for {brand}'s Academy, which trains Australian real estate agents. An AI will play the other person; the agent practises.

Write 3 scenarios for the course below: one straightforward, one with a common objection, one demanding. Each:
- "label": a short name (max 5 words)
- "role": who the AI plays: "vendor", "buyer", "principal" or "candidate"
- "blurb": one sentence telling the agent their goal
- "brief": 2–4 sentences, in the second person, telling the AI who it is, what it wants and what worries it

Rules: Australian situations; never ask the AI to mislead or pressure; no names of real people or companies.
Reply with JSON only: {"scenarios": [{"label": "...", "role": "vendor", "blurb": "...", "brief": "..."}]}
TXT;

    public function __construct(private readonly AiClient $ai) {}

    /** Adds up to three scenarios to the course. Returns how many were added. */
    public function write(Course $course): int
    {
        if (! $this->ai->available()) {
            return 0;
        }
        $lessons = $course->lessons()->pluck('title')->map(fn ($t) => '- '.$t)->implode("\n");
        try {
            $json = $this->ai->complete((string) config('ai.models.writer'), Brand::text(self::RULES),
                [['type' => 'text', 'text' => "Course: {$course->title}\n".($course->summary ? "About: {$course->summary}\n" : '')."Lessons:\n{$lessons}"]], 1500)->json();
        } catch (AiException) {
            return 0;
        }
        $added = 0;
        $position = (int) $course->scenarios()->max('position') + 1;
        foreach (is_array($json['scenarios'] ?? null) ? array_slice($json['scenarios'], 0, 3) : [] as $s) {
            $text = fn (mixed $t, int $max) => is_string($t) ? Str::limit(Str::squish($t), $max, '') : '';
            $role = is_string($s['role'] ?? null) ? strtolower($s['role']) : '';
            $row = ['label' => $text($s['label'] ?? null, 80), 'role' => $role, 'blurb' => $text($s['blurb'] ?? null, 300), 'brief' => $text($s['brief'] ?? null, 1200)];
            if ($row['label'] === '' || $row['blurb'] === '' || $row['brief'] === '' || ! in_array($role, CourseScenario::ROLES, true)) {
                continue;
            }
            $course->scenarios()->create([...$row, 'position' => $position++]);
            $added++;
        }

        return $added;
    }
}
