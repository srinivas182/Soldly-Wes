<?php

namespace App\Domain\Voice;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Ai\ListingFacts;
use App\Domain\Assistant\BuyerAssistant;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Copilot\Guard;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Messaging\TwilioClient;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The AI voice on a listing's phone line (Sprint 16.2), turn by turn with Twilio speech
 * recognition. It answers from the listing's details only, books open homes, and passes buyers
 * who want to offer or talk to a person straight to the seller (or agent). Calls are not recorded;
 * each turn is written to the listing's inbox as a transcript.
 */
class VoiceAgent
{
    private const SYSTEM = <<<'TXT'
        You answer phone calls about one home for sale in Australia, for the seller or their agent. Speak in short, friendly, plain Australian English: at most two short sentences, no lists, no symbols, no web links.
        Answer only from the listing details and inspection times given. If the answer isn't there, say you'll pass the question to the seller.
        Never negotiate, never say what price the seller would take, and never give legal, finance or tax advice.
        Reply with JSON only: {"say": string, "intent": "answer" | "book" | "handover" | "goodbye", "inspection_id": number or null}
        Use "book" when the caller wants to come to one of the listed inspection times (give its id). Use "handover" when they want to make an offer, talk to a person, or ask something you can't answer. Use "goodbye" when they're done.
        TXT;

    public function __construct(
        private readonly AiClient $ai,
        private readonly ListingFacts $facts,
        private readonly Inbox $inbox,
        private readonly Contacts $contacts,
        private readonly Inspections $inspections,
        private readonly TwilioClient $twilio,
        private readonly PhoneLines $lines,
    ) {}

    /** The start of a call to a listing's line. */
    public function greet(ListingPhoneLine $line, string $callSid, string $from): string
    {
        $listing = $line->listing;
        if ($listing === null || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true) || $line->status !== 'active') {
            return $this->closed($listing);
        }
        if ($line->minutesLeft() <= 0) {
            return Twiml::say('Thanks for calling about '.$this->address($listing).'. This line can\'t take more calls right now. Please send an enquiry from the listing on '.Brand::name().' and the seller will get back to you.', hangup: true);
        }
        $this->state($callSid, ['line' => $line->id, 'from' => Phone::normalise($from), 'turns' => 0, 'step' => 'talk']);
        $this->transcript($line, $from, null, 'Phone call started.');

        return Twiml::gather(
            "Hi, thanks for calling about {$this->address($listing)}. I'm an automated assistant: I can answer questions about the home and book you into an open home. This call isn't recorded. What would you like to know?",
            route('webhooks.twilio.voice.turn', ['line' => $line->id]),
        );
    }

    /** One thing the caller said, and what the voice says back. */
    public function turn(ListingPhoneLine $line, string $callSid, string $from, string $speech): string
    {
        $listing = $line->listing;
        if ($listing === null) {
            return $this->closed(null);
        }
        $state = $this->state($callSid) ?? ['line' => $line->id, 'from' => Phone::normalise($from), 'turns' => 0, 'step' => 'talk'];
        $state['turns']++;
        $speech = trim($speech);
        $action = route('webhooks.twilio.voice.turn', ['line' => $line->id]);
        if ($speech === '') {
            $this->state($callSid, $state);

            return Twiml::gather('Sorry, I didn\'t catch that. What would you like to know about the home?', $action);
        }
        $this->transcript($line, $from, $speech, null);

        if ($state['step'] === 'name' && isset($state['inspection_id'])) {
            return $this->book($line, $callSid, $state, $speech);
        }
        if ($state['turns'] > (int) config('messaging.voice.max_turns', 10)) {
            return $this->handover($line, $callSid, $state, $speech, 'a long call');
        }
        foreach (BuyerAssistant::HANDOVER as $why => $pattern) {
            if (preg_match($pattern, $speech) === 1 || ($why === 'legal' && Guard::needsAdviser($speech))) {
                return $this->handover($line, $callSid, $state, $speech, $why);
            }
        }

        $times = $this->times($listing);
        try {
            $reply = $this->ai->complete((string) config('ai.assistant.model'), self::SYSTEM, [['type' => 'text', 'text' => 'LISTING DETAILS: '.json_encode($this->facts->for($listing), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                ."\nINSPECTION TIMES: ".json_encode($times, JSON_UNESCAPED_UNICODE)."\nTHE CALLER SAID: ".Str::limit($speech, 500)]], 300)->json();
        } catch (AiException) {
            return $this->handover($line, $callSid, $state, $speech, 'the assistant was not available');
        }
        $say = Str::limit(trim(strip_tags((string) ($reply['say'] ?? ''))), 400);
        $intent = (string) ($reply['intent'] ?? 'answer');
        if ($intent === 'handover' || $say === '') {
            return $this->handover($line, $callSid, $state, $speech, 'a question the listing doesn\'t answer');
        }
        $say = Guard::figures($say, array_values(array_filter([$listing->price_min, $listing->price_max])))[0];
        $this->transcript($line, $from, null, $say);
        if ($intent === 'goodbye') {
            Cache::forget("voice:{$callSid}");

            return Twiml::say($say.' Thanks for calling. Goodbye.', hangup: true);
        }
        $chosen = isset($reply['inspection_id']) ? (int) $reply['inspection_id'] : null;
        if ($intent === 'book' && $chosen !== null && in_array($chosen, array_column($times, 'id'), true)) {
            $this->state($callSid, [...$state, 'step' => 'name', 'inspection_id' => $chosen]);

            return Twiml::gather($say.' Can I take your first and last name for the booking?', $action);
        }
        $this->state($callSid, $state);

        return Twiml::gather($say.' Is there anything else?', $action);
    }

    /**
     * "Try your line": what the voice would say to a caller, without a call, a transcript or a text
     * to anyone. For sellers and agents to check their line, and for the demo.
     *
     * @return array{say: string, handover: bool}
     */
    public function preview(ListingPhoneLine $line, string $speech): array
    {
        $listing = $line->listing;
        if ($listing === null) {
            return ['say' => 'This home is no longer for sale.', 'handover' => false];
        }
        foreach (BuyerAssistant::HANDOVER as $why => $pattern) {
            if (preg_match($pattern, $speech) === 1) {
                return ['say' => 'That\'s one for the '.($listing->seller_id !== null ? 'seller' : 'agent').'. I\'ve passed your number on and they\'ll call you back soon.', 'handover' => true];
            }
        }
        try {
            $reply = $this->ai->complete((string) config('ai.assistant.model'), self::SYSTEM, [['type' => 'text', 'text' => 'LISTING DETAILS: '.json_encode($this->facts->for($listing), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                ."\nINSPECTION TIMES: ".json_encode($this->times($listing), JSON_UNESCAPED_UNICODE)."\nTHE CALLER SAID: ".Str::limit($speech, 500)]], 300)->json();
        } catch (AiException) {
            return ['say' => 'The assistant isn\'t available right now, so the caller would be passed to you.', 'handover' => true];
        }
        $say = trim((string) ($reply['say'] ?? ''));
        if (($reply['intent'] ?? '') === 'handover' || $say === '') {
            return ['say' => 'I\'ll pass that question to the '.($listing->seller_id !== null ? 'seller' : 'agent').' and they\'ll call you back.', 'handover' => true];
        }

        return ['say' => Guard::figures($say, array_values(array_filter([$listing->price_min, $listing->price_max])))[0], 'handover' => false];
    }

    /** The call has ended: count the minutes and tell the seller about it in the inbox. */
    public function ended(ListingPhoneLine $line, string $callSid, int $seconds): void
    {
        $this->lines->recordCall($line, $seconds);
        $state = $this->state($callSid);
        Cache::forget("voice:{$callSid}");
        if ($state !== null && ($conversation = $this->conversation($line, (string) ($state['from'] ?? ''))) !== null) {
            $this->inbox->receive($conversation, 'Phone call ended ('.max(1, (int) ceil($seconds / 60)).' min). The transcript is above.', 'voice', 'contact', ['call' => $callSid], notify: true);
        }
    }

    /** @param  array<string, mixed>  $state */
    private function book(ListingPhoneLine $line, string $callSid, array $state, string $name): string
    {
        $inspection = Inspection::query()->find((int) $state['inspection_id']);
        $name = Str::title(Str::limit(preg_replace('/^(my name is|it\'s|it is|this is)\s+/i', '', trim($name, ' .')) ?? $name, 60, ''));
        try {
            if ($inspection === null) {
                throw new RuntimeException('That inspection is gone.');
            }
            $this->inspections->book($inspection, ['name' => $name, 'phone' => $state['from'] ?? null], 'phone', $this->contact($line, (string) ($state['from'] ?? ''), $name));
        } catch (Throwable) {
            $this->state($callSid, [...$state, 'step' => 'talk']);

            return Twiml::gather('Sorry, I couldn\'t book that one. It may be full. Would you like a different time, or for the seller to call you?', route('webhooks.twilio.voice.turn', ['line' => $line->id]));
        }
        $when = InspectionTimes::label($inspection);
        $this->transcript($line, (string) ($state['from'] ?? ''), null, "Booked {$name} into the inspection on {$when}.");
        $this->state($callSid, [...$state, 'step' => 'talk']);

        return Twiml::gather("Thanks {$name}, you're booked for {$when}. We'll text you the details. Anything else?", route('webhooks.twilio.voice.turn', ['line' => $line->id]));
    }

    /**
     * A caller who wants to offer, talk to a person, or ask something the listing doesn't answer:
     * the seller (or agent) is texted straight away, and during their chosen hours the call is put
     * through. The seller sees the line's number, not the caller's, unless they call back.
     *
     * @param  array<string, mixed>  $state
     */
    private function handover(ListingPhoneLine $line, string $callSid, array $state, string $speech, string $why): string
    {
        $listing = $line->listing;
        if ($listing === null) {
            return $this->closed(null);
        }
        $from = (string) ($state['from'] ?? '');
        $who = $line->transfer_to ?? Phone::normalise(User::query()->find($listing->seller_id ?? $listing->lead_agent_id)?->phone);
        $text = ''.Brand::name().": a buyer called about {$this->address($listing)} and wants to talk to you ({$why}). They said: \"".Str::limit($speech, 140).'" Call them back on '.(Phone::display($from) ?? 'the number in your '.Brand::name().' inbox').'.';
        if ($who !== null) {
            try {
                $this->twilio->send(['To' => $who, 'From' => (string) config('messaging.twilio.sms_from'), 'Body' => $text]);
            } catch (Throwable $e) {
                report($e);
            }
        }
        $this->transcript($line, $from, null, 'Passed to the seller: '.$why.'.');
        Cache::forget("voice:{$callSid}");
        if ($line->canTransferNow()) {
            return Twiml::dial('I\'ll put you through to the '.($listing->seller_id !== null ? 'seller' : 'agent').' now.', (string) $line->transfer_to, $line->number,
                'They couldn\'t answer just now, but they have your number and will call you back. Goodbye.');
        }

        return Twiml::say('That\'s one for the '.($listing->seller_id !== null ? 'seller' : 'agent').'. I\'ve passed your number on and they\'ll call you back soon. Thanks for calling. Goodbye.', hangup: true);
    }

    private function closed(?Listing $listing): string
    {
        $agency = $listing?->agency;
        $extra = $agency !== null && $agency->phone !== null ? ' You can call '.$agency->name.' on '.Phone::display(Phone::normalise($agency->phone) ?? $agency->phone).'.' : '';

        return Twiml::say('Thanks for calling. This home is no longer for sale.'.$extra.' Goodbye.', hangup: true);
    }

    /** @return list<array{id: int, when: string}> */
    private function times(Listing $listing): array
    {
        return array_values(Inspection::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')->where('starts_at', '>', now())->orderBy('starts_at')->limit(5)->get()
            ->map(fn (Inspection $i) => ['id' => $i->id, 'when' => InspectionTimes::label($i)])->all());
    }

    /** Writes a line of the call to the listing's inbox: what the caller said, or what the voice said. */
    private function transcript(ListingPhoneLine $line, string $from, ?string $caller, ?string $voice): void
    {
        $conversation = $this->conversation($line, $from);
        if ($conversation === null) {
            return;
        }
        if ($caller !== null) {
            $this->inbox->receive($conversation, $caller, 'voice', 'contact', [], notify: false);
        }
        if ($voice !== null) {
            $conversation->messages()->create(['direction' => 'out', 'channel' => 'voice', 'body' => $voice, 'sender_kind' => 'ai', 'status' => 'sent']);
        }
    }

    private function conversation(ListingPhoneLine $line, string $from): ?Conversation
    {
        $listing = $line->listing;
        if ($listing === null || Phone::normalise($from) === null) {
            return null;
        }
        $contact = $this->contact($line, $from, null);

        return $contact === null ? null : $this->inbox->conversationFor(Inbox::ownerFor($listing), $contact, $listing, 'voice');
    }

    private function contact(ListingPhoneLine $line, string $from, ?string $name): ?Contact
    {
        $listing = $line->listing;

        return $listing === null ? null : $this->contacts->match(Inbox::ownerFor($listing), $name, null, $from, 'phone');
    }

    private function address(?Listing $listing): string
    {
        return $listing === null ? 'this home' : (string) Str::before($listing->displayAddress(), ',');
    }

    /**
     * @param  array<string, mixed>|null  $set
     * @return array<string, mixed>|null
     */
    private function state(string $callSid, ?array $set = null): ?array
    {
        if ($set !== null) {
            Cache::put("voice:{$callSid}", $set, now()->addHour());

            return $set;
        }
        $state = Cache::get("voice:{$callSid}");

        return is_array($state) ? $state : null;
    }
}
