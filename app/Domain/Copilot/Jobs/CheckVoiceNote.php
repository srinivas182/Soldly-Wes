<?php

namespace App\Domain\Copilot\Jobs;

use App\Domain\Copilot\Copilot;
use App\Domain\Copilot\Models\CopilotRequest;
use App\Domain\Copilot\Transcribe\TranscribeFailed;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Leads\Models\PipelineDeal;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Validation\ValidationException;

/** Waits for a voice note's text, then has the copilot tidy it (Sprint 14.5). */
class CheckVoiceNote implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $requestId, public readonly string $transcribeJob, public readonly int $attempt = 1) {}

    public function handle(Transcriber $transcriber, Copilot $copilot): void
    {
        $request = CopilotRequest::query()->find($this->requestId);
        if ($request === null || $request->status !== 'transcribing') {
            return;
        }
        try {
            $text = $transcriber->result($this->transcribeJob);
        } catch (TranscribeFailed $e) {
            $request->forceFill(['status' => 'failed', 'answer' => $e->getMessage()])->save();

            return;
        }
        if ($text === null) {
            if ($this->attempt >= 40) {
                $request->forceFill(['status' => 'failed', 'answer' => 'That voice note took too long to turn into text. Try again, or type it.'])->save();

                return;
            }
            self::dispatch($this->requestId, $this->transcribeJob, $this->attempt + 1)->delay(now()->addSeconds(5));

            return;
        }
        if ($request->feature === 'transcribe') { // a spoken question for Ask Soldly: the words are the answer (Sprint 50.10)
            $request->forceFill(['status' => 'done', 'answer' => $text])->save();

            return;
        }
        $user = User::query()->findOrFail($request->user_id);
        $deal = isset($request->meta['deal_id']) ? PipelineDeal::query()->withoutGlobalScopes()->whereKey((int) $request->meta['deal_id'])->first() : null;
        try {
            $request->feature === 'quick_add' // Sprint 50.7
                ? $copilot->quickAdd($user, $request->agency_id, $text, $request)
                : $copilot->notes($user, $request->agency_id, $text, $deal, $request);
        } catch (ValidationException $e) {
            $request->forceFill(['status' => 'failed', 'answer' => (string) collect($e->errors())->flatten()->first()])->save();
        }
    }
}
