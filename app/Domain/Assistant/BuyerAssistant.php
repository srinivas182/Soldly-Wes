<?php

namespace App\Domain\Assistant;

use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\ListingFacts;
use App\Domain\Ai\WordingChecks;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inbox\Notifications\BuyerMessageReceived;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Seo\SuburbPages;
use App\Domain\Offer\Offers;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * The AI buyer assistant: answers buyers at any hour from the listing's own facts only, books
 * open homes, and hands anything else to the seller or agent. It always says it is an AI, never
 * negotiates price or gives legal or finance advice, and stops as soon as a person replies.
 */
class BuyerAssistant
{
    public const DISCLOSURE = "Hi, I'm the AI assistant for this listing. I answer from the listing's details and can book inspections. The %s sees this conversation and can step in at any time.";

    /** Questions that always go to a person. */
    public const HANDOVER = [
        'price' => '/\b(offer|offers|negotiat|lowest|best price|accept|take less|vendor(?:\'s)? (?:expect|want)|how much (?:would|will) (?:they|the (?:seller|owner|vendor)))/i',
        'legal' => '/\b(contract terms|section 32|cooling[- ]off|vendor statement|legal|lawyer|solicitor|conveyanc|strata dispute|easement)/i',
        'finance' => '/\b(loan|mortgage|deposit bond|finance|pre-?approval|stamp duty|borrow|interest rate|first home (?:buyer|owner) grant)/i',
        'person' => '/\b(speak|talk|call me|phone me|real person|human|agent please|seller please)\b/i',
    ];

    public function __construct(
        private readonly AiClient $ai,
        private readonly ListingFacts $facts,
        private readonly WordingChecks $checks,
        private readonly PublicListings $public,
        private readonly Inbox $inbox,
        private readonly Inspections $inspections,
        private readonly SuburbPages $suburbs,
    ) {}

    /** Is the assistant switched on for this listing? On by default for private sellers. */
    public static function enabledFor(?Listing $listing): bool
    {
        if ($listing === null) {
            return false;
        }
        if ($listing->assistant_enabled !== null) {
            return $listing->assistant_enabled;
        }
        if ($listing->seller_id !== null) {
            return true;
        }

        return $listing->agency_id !== null && (bool) Agency::query()->whereKey($listing->agency_id)->value('assistant_enabled');
    }

    /** Should the assistant answer the latest buyer message in this conversation? */
    public function shouldAnswer(Conversation $conversation): bool
    {
        if (! $this->ai->available() || $conversation->status === 'spam' || in_array($conversation->assistant_state, ['off', 'handed_over'], true)) {
            return false;
        }
        if (! self::enabledFor($conversation->listing)) {
            return false;
        }
        // A person has replied: they have taken over.
        if ($conversation->messages()->where('direction', 'out')->where('sender_kind', 'user')->exists()) {
            return false;
        }
        $last = $conversation->messages()->where('direction', '!=', 'note')->latest('id')->first();

        // Offers are for the seller or agent, never the assistant. Phone calls have their own voice (Sprint 16.2).
        return $last !== null && $last->direction === 'in' && $last->sender_kind === 'contact' && ($last->meta['offer_id'] ?? null) === null && $last->channel !== 'voice';
    }

    /** Answer the buyer's latest message through the conversation's channel. Returns the reply, if any. */
    public function respond(Conversation $conversation, ?string $channel = null): ?Message
    {
        $listing = $conversation->listing;
        $question = (string) $conversation->messages()->where('direction', 'in')->where('sender_kind', 'contact')->latest('id')->value('body');
        if ($listing === null || trim($question) === '') {
            return null;
        }
        $owner = $conversation->owner_user_id !== null ? 'seller' : 'agent';

        foreach (self::HANDOVER as $topic => $pattern) {
            if (preg_match($pattern, $question) === 1) {
                return $this->handOver($conversation, $topic, $channel);
            }
        }
        if (! $this->withinLimits($conversation)) {
            return $this->handOver($conversation, 'limit', $channel);
        }

        try {
            $result = $this->ai->complete((string) config('ai.assistant.model'), $this->system($owner), [['type' => 'text', 'text' => $this->prompt($conversation, $listing, $question)]], 600)->json();
        } catch (Throwable $e) {
            report($e);

            return $this->handOver($conversation, 'error', $channel);
        }

        $answer = trim((string) ($result['answer'] ?? ''));
        $sources = array_values(array_filter((array) ($result['sources'] ?? []), 'is_string'));
        $private = ($result['private_inspection'] ?? false) === true;
        if (($result['handover'] ?? false) === true || $answer === '' || ($sources === [] && ($result['book_inspection_id'] ?? null) === null && ! $private)) {
            return $this->handOver($conversation, (string) ($result['reason'] ?? 'unknown'), $channel);
        }
        if ($this->checks->check($answer, $listing) !== []) {
            return $this->handOver($conversation, 'wording', $channel); // contact details, unverifiable claims or a hidden price
        }

        $bookId = $result['book_inspection_id'] ?? null;
        if (is_int($bookId) || (is_string($bookId) && ctype_digit($bookId))) {
            $inspection = Inspection::query()->with('listing')->where('listing_id', $listing->id)->where('type', InspectionType::OpenHome->value)->upcoming()->whereKey((int) $bookId)->first();
            $contact = $conversation->contact;
            if ($inspection !== null && $contact !== null) {
                try {
                    $this->inspections->book($inspection, ['name' => $contact->displayName()], 'assistant', $contact);
                    $answer .= "\n\nYou're booked for ".InspectionTimes::label($inspection).'. A confirmation is on its way.';
                } catch (Throwable) {
                    $answer .= "\n\nI couldn't book that time (it may be full). The {$owner} will be in touch.";
                }
            }
        }

        if ($private && $bookId === null) {
            // The request itself goes through the listing page form, which confirms the buyer's
            // mobile with a code first (safety for sellers showing strangers through).
            $answer .= "\n\nTo ask for a private inspection, choose \"Ask for a private inspection\" on the listing page: ".$this->public->absoluteUrl($listing)
                ." . We'll text you a code to confirm your mobile, then the {$owner} will offer you a time.";
        }

        // Part of the message the details can't answer goes to a person, with what was answered (Sprint 26.3).
        $unanswered = array_values(array_filter(array_map(fn ($q) => is_string($q) ? trim($q) : '', (array) ($result['unanswered'] ?? [])), fn (string $q) => $q !== ''));
        if ($unanswered !== []) {
            $answer .= "\n\nI've passed your other ".(count($unanswered) === 1 ? 'question' : 'questions')." to the {$owner}, who will reply to you here soon.";
            $waiting = $conversation->waiting_since ?? now();
            $message = $this->send($conversation, $this->withDisclosure($conversation, $answer, $owner), $channel, 'handed_over');
            // "Still to answer: Is the solar owned? How old is the roof?" (Sprint 26.5: no "?;" or "?.")
            $questions = array_map(fn (string $q) => preg_match('/[?.!]$/', $q) === 1 ? $q : $q.'.', array_slice($unanswered, 0, 5));
            $this->forPerson($conversation, 'The assistant answered part of this. Still to answer: '.implode(' ', $questions), $waiting);

            return $message;
        }

        return $this->send($conversation, $this->withDisclosure($conversation, $answer, $owner), $channel, 'active');
    }

    /** The seller or agent takes the conversation over; the assistant stops. */
    public function takeOver(Conversation $conversation): void
    {
        $conversation->forceFill(['assistant_state' => 'off'])->save();
    }

    private function handOver(Conversation $conversation, string $reason, ?string $channel): ?Message
    {
        $owner = $conversation->owner_user_id !== null ? 'seller' : 'agent';
        $waiting = $conversation->waiting_since ?? now();
        $why = match ($reason) {
            'price' => 'the buyer asked about price or an offer',
            'legal' => 'the buyer asked a legal question',
            'finance' => 'the buyer asked about finance',
            'person' => 'the buyer asked for a person',
            'limit' => 'the assistant reached its daily limit',
            'error' => 'the assistant was not available',
            'wording' => 'the answer needed a person to check it',
            default => 'the answer is not in the listing details',
        };
        $text = "Thanks for your question. I've passed it to the {$owner}, who will reply to you here soon.";
        $listing = $conversation->listing;
        if ($reason === 'price' && $listing !== null && Offers::closedReason($listing) === null) {
            $text .= ' If you would like to make an offer, you can put it in writing here: '.$this->public->absoluteUrl($listing).'/offer';
        }
        $message = $this->send($conversation, $this->withDisclosure($conversation, $text, $owner), $channel, 'handed_over');
        $this->forPerson($conversation, "Handed to you because {$why}.", $waiting);

        return $message;
    }

    /** Back to "Needs a reply" with a note saying why, and the seller or agent told. */
    private function forPerson(Conversation $conversation, string $note, ?\DateTimeInterface $waiting = null): void
    {
        $conversation->forceFill(['assistant_note' => $note, 'status' => 'open', 'waiting_since' => $waiting ?? now()])->save();
        $last = $conversation->messages()->where('direction', 'in')->latest('id')->first();
        $recipients = $this->inbox->recipients($conversation);
        if ($last !== null && $recipients->isNotEmpty()) {
            Notification::send($recipients, new BuyerMessageReceived($conversation, $last));
        }
    }

    private function send(Conversation $conversation, string $text, ?string $channel, string $state): ?Message
    {
        $channel ??= in_array($conversation->last_channel, ['sms', 'whatsapp', 'email', 'chat'], true) ? $conversation->last_channel : 'email';
        $conversation->forceFill(['assistant_state' => $state])->save();
        if ($channel === 'chat') {
            // The listing-page chat reads replies straight from the conversation.
            return $conversation->messages()->create(['direction' => 'out', 'channel' => 'chat', 'body' => $text, 'sender_kind' => 'ai', 'status' => 'sent']);
        }
        if ($channel === 'email' && $conversation->contact?->email === null) {
            return null;
        }
        try {
            return $this->inbox->reply($conversation, new User, $text, $channel, 'ai');
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function withDisclosure(Conversation $conversation, string $text, string $owner): string
    {
        $introduced = $conversation->messages()->where('sender_kind', 'ai')->exists();

        return $introduced ? $text : sprintf(self::DISCLOSURE, $owner)."\n\n".$text;
    }

    private function withinLimits(Conversation $conversation): bool
    {
        $day = now()->format('Y-m-d');
        $listingKey = "assistant:{$conversation->listing_id}:{$day}";
        $conversationKey = "assistant:c{$conversation->id}:{$day}";
        if ((int) Cache::get($listingKey, 0) >= (int) config('ai.assistant.per_listing_daily', 150) || (int) Cache::get($conversationKey, 0) >= (int) config('ai.assistant.per_conversation_daily', 20)) {
            return false;
        }
        Cache::put($listingKey, (int) Cache::get($listingKey, 0) + 1, now()->endOfDay());
        Cache::put($conversationKey, (int) Cache::get($conversationKey, 0) + 1, now()->endOfDay());

        return true;
    }

    private function system(string $owner): string
    {
        return <<<TXT
You are the AI assistant for one Australian property listing, answering a buyer's messages for the {$owner}.
Rules:
- Use only the LISTING DETAILS and INSPECTION TIMES given. Never guess or add facts (no school zones, sale history, prices, measurements or features that are not listed).
- If nothing the buyer asks is in the details, or the buyer asks about price negotiation, offers, legal or finance matters, or asks for a person, set "handover": true.
- If the buyer asks several things and the details answer only some, answer those and list each other question, in a few words, in "unanswered". Never guess an answer to them.
- Never give out phone numbers, email addresses or the street number if the details do not show it.
- Be brief, friendly and plain: two to four short sentences, Australian English, no marketing claims.
- If the buyer clearly asks to book one of the listed open home times, set "book_inspection_id" to that time's id. Otherwise null.
- If the buyer wants to see the home at another time, set "private_inspection": true and say a private time can be requested.
- Suburb figures come from public data: say where they come from and that they are for the suburb, not this home.
Reply with JSON only: {"answer": string, "sources": [the detail names you used], "unanswered": [string], "handover": boolean, "reason": "not_in_details|price|legal|finance|person|null", "book_inspection_id": number|null, "private_inspection": boolean}
TXT;
    }

    private function prompt(Conversation $conversation, Listing $listing, string $question): string
    {
        $facts = $this->facts->for($listing);
        $facts['headline'] = $listing->headline;
        $facts['description'] = $listing->description;
        $facts['price as advertised'] = $this->public->price($listing);
        $facts['status'] = $listing->status->label();
        $facts['documents available on request'] = $this->public->page($listing)['documents'];
        $facts['suburb data'] = $this->suburbData($listing);
        $times = Inspection::query()->with('listing')->where('listing_id', $listing->id)->where('type', InspectionType::OpenHome->value)->upcoming()->limit(6)->get()
            ->map(fn (Inspection $i) => ['id' => $i->id, 'when' => InspectionTimes::label($i), 'places_left' => $i->placesLeft()])->values()->all();
        $history = $conversation->messages()->where('direction', '!=', 'note')->latest('id')->limit(8)->get()->reverse()
            ->map(fn (Message $m) => ($m->direction === 'in' ? 'Buyer' : ($m->sender_kind === 'ai' ? 'Assistant' : ucfirst($conversation->owner_user_id !== null ? 'seller' : 'agent'))).': '.mb_strimwidth($m->body, 0, 600, '…'))
            ->implode("\n");

        return "LISTING DETAILS:\n".json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ."\n\nINSPECTION TIMES:\n".json_encode($times, JSON_UNESCAPED_UNICODE)
            ."\n\nCONVERSATION SO FAR:\n{$history}\n\nLATEST BUYER MESSAGE:\n{$question}";
    }

    /**
     * Public suburb figures SoldSolo already holds (open-data medians), labelled with their source.
     *
     * @return list<string>
     */
    private function suburbData(Listing $listing): array
    {
        $suburb = $listing->suburb;
        if ($suburb === null) {
            return [];
        }
        $lines = [];
        foreach (['house' => 'houses', 'unit' => 'units'] as $type => $label) {
            $median = $this->suburbs->latestMedian($suburb, $type);
            if ($median !== null) {
                $lines[] = "Median sale price for {$label} in {$suburb->name}: $".number_format($median->median_price)
                    .' (year to '.$median->period_end->format('F Y').', source: '.$median->source.')';
            }
        }

        return $lines;
    }
}
