<?php

namespace App\Domain\Inspection;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Leads\BuyerScores;
use App\Support\Brand;
use Illuminate\Support\Str;

/**
 * What the agent noted about an attendee (Sprint 45.3): their words (typed, or a voice note typed out in Sydney),
 * plus hot / warm / cold and short tags. The AI only suggests the rating and tags from the agent's own words; the
 * agent confirms. Kept with the attendee and their enquiry; never shown to the seller unless the agency allows it.
 */
class AttendeeNotes
{
    public const TAGS = [
        'price' => 'Price', 'backyard' => 'Backyard', 'kitchen' => 'Kitchen', 'layout' => 'Layout', 'size' => 'Size',
        'location' => 'Location', 'condition' => 'Condition', 'parking' => 'Parking', 'finance' => 'Finance', 'second_look' => 'Wants a second look',
        // Buying position (Sprint 47.3): these count in the likelihood score.
        'pre_approved' => 'Pre-approved finance', 'cash_buyer' => 'Cash buyer', 'needs_to_sell' => 'Needs to sell first', 'just_looking' => 'Just looking',
    ];

    private const RULES = <<<'TXT'
You help an Australian real estate agent file a note they made about a buyer at an open home on {brand}.
From the agent's note only, reply with JSON: {"interest": "hot"|"warm"|"cold"|null, "tags": [...]}.
"interest": hot = keen (wants the contract, a second look, talks offers), warm = interested with doubts, cold = not interested; null if the note doesn't say.
"tags": the topics the note mentions, chosen only from: price, backyard, kitchen, layout, size, location, condition, parking, finance, second_look, pre_approved, cash_buyer, needs_to_sell, just_looking.
Use pre_approved, cash_buyer, needs_to_sell or just_looking only when the note says so plainly.
Never guess beyond the note.
TXT;

    public function __construct(private readonly AiClient $ai) {}

    /** @return array{interest: string|null, tags: list<string>} suggestions for the agent to confirm */
    public function suggest(string $note): array
    {
        if (! $this->ai->available() || trim($note) === '') {
            return ['interest' => null, 'tags' => []];
        }
        try {
            $json = $this->ai->complete((string) config('ai.models.checker'), Brand::text(self::RULES), [['type' => 'text', 'text' => Str::limit($note, 2000, '')]], 200)->json();
        } catch (AiException) {
            return ['interest' => null, 'tags' => []];
        }
        $interest = is_string($json['interest'] ?? null) && array_key_exists($json['interest'], InspectionAttendance::INTEREST) ? $json['interest'] : null;
        $tags = array_values(array_unique(array_filter((array) ($json['tags'] ?? []), fn ($t) => is_string($t) && array_key_exists($t, self::TAGS))));

        return ['interest' => $interest, 'tags' => $tags];
    }

    /** Adds the agent's words to the attendee's notes (and the enquiry), with the time. */
    public function addNote(InspectionAttendance $attendance, string $text, string $by): void
    {
        $text = trim(Str::limit($text, 1500, ''));
        if ($text === '') {
            return;
        }
        $line = now('Australia/Sydney')->format('j M g:ia').' '.$by.': '.$text;
        $notes = trim(((string) $attendance->notes)."\n".$line);
        $attendance->forceFill(['notes' => Str::limit($notes, 2000, '')])->save();
        $this->sync($attendance);
    }

    /** Keeps the enquiry in step: rating, tags and notes. */
    public function sync(InspectionAttendance $attendance): void
    {
        if ($attendance->enquiry_id === null) {
            return;
        }
        $enquiry = Enquiry::query()->find($attendance->enquiry_id);
        $enquiry?->forceFill(['meta' => [...($enquiry->meta ?? []), 'interest' => $attendance->interest, 'tags' => $attendance->tags ?? [], 'notes' => $attendance->notes]])->save();
        app(BuyerScores::class)->rescoreContact($attendance->listing_id, $attendance->contact_id); // the mark and tags count (Sprint 47.3)
    }
}
