<?php

namespace App\Domain\Shared\Checklist;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Evaluates the setup checklists defined in config/checklists.php.
 */
class ChecklistRegistry
{
    /**
     * @return array{name: string, steps: list<array{key: string, label: string, description: string, actionUrl: string|null, complete: bool}>, completed: int, total: int, percent: int, nextStep: string|null}
     */
    public function evaluate(string $name, Model $subject): array
    {
        /** @var array<string, list<class-string<ChecklistStep>>> $definitions */
        $definitions = (array) config('checklists', []);

        if (! isset($definitions[$name])) {
            throw new InvalidArgumentException("Unknown checklist [{$name}].");
        }

        $steps = [];

        foreach ($definitions[$name] as $class) {
            /** @var ChecklistStep $step */
            $step = app($class);
            if ($step instanceof ConditionalStep && ! $step->appliesTo($subject)) {
                continue;
            }

            $steps[] = [
                'key' => $step->key(),
                'label' => $step->label(),
                'description' => $step->description(),
                'actionUrl' => $step->actionUrl(),
                'complete' => $step->isComplete($subject),
            ];
        }

        $total = count($steps);
        $completed = count(array_filter($steps, fn (array $step): bool => $step['complete']));
        $next = array_values(array_filter($steps, fn (array $step): bool => ! $step['complete']))[0] ?? null;

        return [
            'name' => $name,
            'steps' => $steps,
            'completed' => $completed,
            'total' => $total,
            'percent' => $total === 0 ? 100 : (int) round($completed / $total * 100),
            'nextStep' => $next['key'] ?? null,
        ];
    }
}
