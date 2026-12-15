<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ai\Hq\HqAssistant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Ask <brand> for HQ (super admins), from live platform numbers. Read-only; not charged to anyone. */
class HqAskController extends Controller
{
    public function __invoke(Request $request, HqAssistant $assistant): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:1000'],
            'history' => ['array', 'max:16'],
            'history.*.role' => ['required', 'in:you,ask'],
            'history.*.text' => ['required', 'string', 'max:4000'],
        ]);
        if (! $assistant->available()) {
            throw ValidationException::withMessages(['question' => 'The AI isn’t connected. Set it up in Admin › Integrations › AI.']);
        }
        /** @var list<array{role: string, text: string}> $history */
        $history = array_values((array) ($data['history'] ?? []));
        $answer = $assistant->answer((string) $data['question'], $history);
        if ($answer === null) {
            throw ValidationException::withMessages(['question' => 'The AI didn’t answer just now. Please try again.']);
        }

        return response()->json(['answer' => $answer]);
    }
}
