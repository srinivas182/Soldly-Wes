<?php

namespace App\Domain\Demo;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiResult;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Sample AI answers for the demo site when Bedrock isn't set up (Sprint 14.6). Each answer is
 * written from the facts in the request, in the shape each feature expects, so every AI feature
 * can be tried. The demo banner says AI answers are samples; the model is reported as
 * "demo-sample" in logs and usage.
 */
class DemoAiClient implements AiClient
{
    public const MODEL = 'demo-sample';

    public function available(): bool
    {
        return true;
    }

    public function complete(string $model, string $system, array $content, int $maxTokens = 1500): AiResult
    {
        $text = '';
        $images = [];
        foreach ($content as $c) {
            if ($c['type'] === 'text') {
                $text .= $c['text']."\n";
            } else {
                $images[] = $c;
            }
        }
        $reply = match (true) {
            str_contains($system, '"headlines"') => $this->listing($text),
            str_contains($system, '"highlights"') => $this->photoFeatures($text),
            str_contains($system, '"room"') => $this->photoCoach($images),
            str_contains($system, 'book_inspection_id') => $this->assistant($text),
            str_contains($system, 'answer phone calls') => $this->voice($text),
            str_contains($system, '"issued_on"') => $this->json(['issued_on' => now('Australia/Sydney')->subDays(12)->toDateString()]),
            str_contains($system, '"preapproval"') => $this->json(['kind' => 'preapproval', 'lender' => 'Harbour Bank (demo)', 'amount' => 950000,
                'expires_on' => now('Australia/Sydney')->addDays(75)->toDateString(), 'names' => []]),
            str_contains($system, 'search filters') => $this->searchFromWords($text),
            str_starts_with($system, 'Translate') => $text."\n\n[In the demo this is a sample. The live site translates the message into English.]",
            str_contains($system, 'weekly note') => $this->vendorNote($text),
            str_contains($system, 'social media post') => $this->socialPost($text),
            str_contains($system, 'Classify a real estate agent') => $this->json(['type' => null, 'listing' => null, 'days' => null]),
            str_contains($system, 'the AI assistant on this website') => $this->websiteBot($system, $text),
            str_contains($system, 'copilot') => $this->copilot($text),
            default => 'This is a sample AI answer on the '.Brand::name().' demo site.',
        };

        return new AiResult($reply, self::MODEL, (int) (mb_strlen($system.$text) / 4), (int) (mb_strlen($reply) / 4));
    }

    // ---- Website assistant (Sprint 54.1, QA 22 Dec 2026) --------------------------------------------

    /**
     * A useful answer from the agency's own facts, in the shape the website assistant expects: plain sentences and
     * at most two button markers at the end. Selling, buying, recent sales and "talk to a person" each get a real answer.
     */
    private function websiteBot(string $system, string $text): string
    {
        $facts = (string) Str::after($system, 'FACTS:');
        $agency = preg_match('/AGENCY: ([^,.\n]+)/', $facts, $m) === 1 ? trim($m[1]) : 'the agency';
        $agentHere = preg_match('/Bookings go to ([^.\n]+)\./', $facts, $m) === 1 ? trim($m[1]) : null;
        $homes = preg_match_all('/^- (.+?): (.+?); (.+?); (.+?); page (\S+)$/m', $facts, $h, PREG_SET_ORDER) > 0 ? $h : [];
        $packages = preg_match('/SELL IT YOURSELF PACKAGES[^\n]*\n((?:- [^\n]+\n?)+)/', $facts, $m) === 1 ? array_values(array_filter(array_map('trim', explode("\n", $m[1])))) : [];
        $results = preg_match('/VERIFIED RESULTS[^:]*: ([^\n]+)/', $facts, $m) === 1 ? trim($m[1]) : null;
        $lines = array_values(array_filter(explode("\n", $text), fn (string $l) => str_starts_with($l, 'Visitor: ')));
        $asked = mb_strtolower((string) Str::after((string) end($lines), 'Visitor: '));
        $first = count($lines) <= 1;
        $bot = preg_match('/You are (.+?), the AI assistant/', $system, $m) === 1 ? trim($m[1]) : null;
        $hi = $first ? 'Hi, I\'m '.($bot !== null ? "{$bot}, the " : 'the ')."AI assistant for {$agency}. " : '';
        $who = $agentHere ?? 'one of our agents';

        if (preg_match('/\b(sold|sale price|sold for|recent sales|what.*(went|sold))\b/', $asked) === 1) {
            return $hi."I can't see individual sold prices from here, but {$who} can take you through recent sales near you and what they mean for your home at a free appraisal."
                .($results !== null ? " Our recent results: {$results}" : '')."\n\n[[BOOK_APPRAISAL]]\n[[TALK_TO_PERSON]]";
        }
        if (preg_match('/\b(sell|selling|appraisal|apprais|worth|value|valuation|list my|price my)\b/', $asked) === 1) {
            $reply = $hi."Happy to help you sell. The best first step is a free, no-obligation appraisal: {$who} visits, looks through the home and talks you through the price and the best way to sell.";
            if ($packages !== []) {
                $reply .= "\n\nIf you'd like to sell it yourself with our support, our packages start from:\n".$packages[0];
            }

            return $reply."\n\nYou can pick a time for the appraisal, or book a quick call first.\n\n[[BOOK_APPRAISAL]]\n[[BOOK_CALL]]";
        }
        if (preg_match('/\b(buy|buying|for sale|homes?|house|houses|listing|listings|bedroom|inspect)\b/', $asked) === 1) {
            if ($homes === []) {
                return $hi."We don't have homes listed on the website right now. Leave your details and we'll tell you as soon as one comes up that suits you.\n\n[[TALK_TO_PERSON]]";
            }
            $list = implode("\n", array_map(fn (array $x) => '- **'.$x[1].'**: '.$x[2].', '.$x[3], array_slice($homes, 0, 3)));

            return $hi."Here's what we have on the market now:\n{$list}\n\nWant to book a time to see one, or talk to the agent?\n\n[[BOOK_CALL]]\n[[TALK_TO_PERSON]]";
        }
        if (preg_match('/\b(person|human|agent|someone|call me|speak|talk)\b/', $asked) === 1) {
            return $hi."Of course. Leave your details and {$who} will get back to you, or book a call at a time that suits you.\n\n[[TALK_TO_PERSON]]\n[[BOOK_CALL]]";
        }

        return $hi."I can tell you about our homes for sale, how we help owners sell, or book a call or a free appraisal with {$who}. What would you like to do?\n\n[[BOOK_APPRAISAL]]\n[[TALK_TO_PERSON]]";
    }

    // ---- Listing Studio -------------------------------------------------------------------------

    private function listing(string $text): string
    {
        $f = $this->firstJson($text, 'Facts (JSON):') ?? [];
        $suburb = (string) ($f['suburb'] ?? 'the area');
        $type = strtolower((string) ($f['property type'] ?? 'home'));
        $beds = (int) ($f['bedrooms'] ?? 0);
        $baths = (int) ($f['bathrooms'] ?? 0);
        $cars = (int) ($f['car spaces'] ?? 0);
        $features = array_values(array_slice(array_map('strval', (array) ($f['features'] ?? [])), 0, 4));
        $highlights = array_values(array_slice(array_map('strval', (array) ($f['details seen in photos and confirmed by the seller'] ?? [])), 0, 3));
        $size = $beds > 0 ? "{$beds}-bedroom {$type}" : $type;
        $headlines = [
            ucfirst($size).' in the heart of '.$suburb,
            'Easy living in '.$suburb.($features !== [] ? ' with '.strtolower($features[0]) : ''),
            'Room to grow: '.$size.' close to everything in '.$suburb,
        ];
        $para = [
            "This {$size} in {$suburb} offers comfortable, easy living".($baths > 0 ? " with {$baths} bathroom".($baths > 1 ? 's' : '') : '').($cars > 0 ? " and parking for {$cars}" : '').'.',
            $features !== [] ? 'Features include '.$this->list(array_map('strtolower', $features)).'.' : null,
            $highlights !== [] ? 'Inside you’ll find '.$this->list(array_map(fn ($h) => lcfirst($h), $highlights)).'.' : null,
            isset($f['land size']) ? "It sits on {$f['land size']}." : null,
            isset($f['price shown to buyers']) ? "Price guide: {$f['price shown to buyers']}." : null,
            'Book an inspection to see it for yourself.',
        ];

        return $this->json(['headlines' => $headlines, 'description' => implode(' ', array_filter($para))]);
    }

    private function photoFeatures(string $text): string
    {
        $allowed = $this->firstJson($text, 'Allowed feature keys and names:') ?? [];
        $pick = array_values(array_filter(['air_conditioning', 'dishwasher', 'built_in_wardrobes', 'ensuite', 'outdoor_entertaining', 'floorboards'], fn ($k) => array_key_exists($k, $allowed)));
        if ($pick === []) {
            $pick = array_slice(array_keys($allowed), 0, 2);
        }

        return $this->json(['features' => array_slice($pick, 0, 3), 'highlights' => ['Light-filled open-plan living', 'Kitchen with stone benchtops', 'Covered deck off the living area']]);
    }

    /** @param  list<array{type: string, media_type?: string, data?: string}>  $images */
    private function photoCoach(array $images): string
    {
        $rooms = ['exterior', 'living', 'kitchen', 'bedroom', 'bathroom', 'outdoor'];
        $seed = crc32((string) ($images[0]['data'] ?? Str::random()));

        return $this->json(['room' => $rooms[$seed % count($rooms)], 'confidence' => 70 + $seed % 25, 'privacy' => []]);
    }

    // ---- Buyer assistant ------------------------------------------------------------------------

    private function assistant(string $text): string
    {
        $details = $this->firstJson($text, 'LISTING DETAILS:') ?? [];
        $times = json_decode(trim(Str::between($text, 'INSPECTION TIMES:', 'CONVERSATION SO FAR:')), true);
        $times = is_array($times) ? $times : [];
        $question = trim(Str::after($text, 'LATEST BUYER MESSAGE:'));

        // Each sentence on its own, like a real assistant: answer what the details cover and pass
        // the rest to a person (Sprint 26.3).
        $answers = [];
        $sources = [];
        $unanswered = [];
        foreach (preg_split('/(?<=[?.!])\s+|\s+and\s+(?=(?:how|what|when|is|are|does|do|can|where|why)\b)/i', $question) ?: [] as $part) {
            $part = trim((string) preg_replace("/^(hi|hello|hey|g'day)\\b[^,]{0,30},\\s*/i", '', trim($part)));
            $lower = Str::lower($part);
            if ($lower === '') {
                continue;
            }
            if (preg_match('/inspect|open home|view|see it|when can/', $lower) === 1 && $times !== []) {
                $answers[] = 'The next inspection is '.($times[0]['when'] ?? 'coming up').'. Would you like me to book you in?';
                $sources[] = 'inspection times';

                continue;
            }
            // "Is the solar owned outright?" or "how old is the roof?" are not in any listing's details.
            $beyond = preg_match('/\b(owned|own|lease|old|age|year|built|warranty|why|council|rates|strata fees|neighbou?r)/', $lower) === 1;
            foreach (['bedrooms' => 'bedroom', 'bathrooms' => 'bathroom', 'car spaces' => 'car|park|garage', 'land size' => 'land|block|size', 'features' => 'pool|solar|air|feature|heating'] as $key => $pattern) {
                if (! $beyond && preg_match("/{$pattern}/", $lower) === 1 && isset($details[$key])) {
                    $value = is_array($details[$key]) ? implode(', ', $details[$key]) : (string) $details[$key];
                    $answers[] = ucfirst($key).': '.$value.'.';
                    $sources[] = $key;

                    continue 2;
                }
            }
            if (str_contains($part, '?') || preg_match('/^(how|what|when|is|are|does|do|can|where|why|which)\b/', $lower) === 1) {
                $unanswered[] = ucfirst(rtrim($part, '?.!, ')).'?';
            }
        }

        if ($answers === []) {
            return $this->json(['answer' => '', 'sources' => [], 'unanswered' => $unanswered, 'handover' => true, 'reason' => 'not_in_details', 'book_inspection_id' => null, 'private_inspection' => false]);
        }

        return $this->json(['answer' => implode(' ', $answers), 'sources' => array_values(array_unique($sources)), 'unanswered' => $unanswered,
            'handover' => false, 'reason' => null, 'book_inspection_id' => null, 'private_inspection' => false]);
    }

    /** The AI phone line (Sprint 16.2): short spoken answers from the listing. */
    private function voice(string $text): string
    {
        $details = $this->firstJson($text, 'LISTING DETAILS:') ?? [];
        $times = json_decode(trim(Str::between($text, 'INSPECTION TIMES:', 'THE CALLER SAID:')), true);
        $times = is_array($times) ? $times : [];
        $said = Str::lower(trim(Str::after($text, 'THE CALLER SAID:')));
        $reply = fn (string $say, string $intent = 'answer', ?int $id = null) => $this->json(['say' => $say, 'intent' => $intent, 'inspection_id' => $id]);
        if (preg_match('/\b(bye|that\'s all|thanks|thank you|no thanks)\b/', $said) === 1) {
            return $reply('No worries.', 'goodbye');
        }
        if (preg_match('/book|come (to|along)|inspect|open home|see it|viewing/', $said) === 1) {
            return $times === [] ? $reply('There are no open homes booked yet. I\'ll ask the seller to call you about a private time.', 'handover')
                : (preg_match('/book|come|put me down/', $said) === 1 ? $reply('Sure, the next open home is '.$times[0]['when'].'.', 'book', (int) $times[0]['id'])
                    : $reply('The next open home is '.$times[0]['when'].'. Would you like me to book you in?'));
        }
        foreach (['bedrooms' => 'bedroom', 'bathrooms' => 'bathroom', 'car spaces' => 'car|park|garage', 'land size' => 'land|block|size', 'features' => 'pool|solar|air|feature|heating'] as $key => $pattern) {
            if (preg_match("/{$pattern}/", $said) === 1 && isset($details[$key])) {
                return $reply(ucfirst($key).': '.(is_array($details[$key]) ? implode(', ', $details[$key]) : $details[$key]).'.');
            }
        }
        if (str_contains($said, 'price') && isset($details['price shown to buyers'])) {
            return $reply('The price guide is '.$details['price shown to buyers'].'.');
        }

        return $reply('', 'handover');
    }

    private function searchFromWords(string $text): string
    {
        $words = Str::after($text, 'The buyer wrote:');
        $lower = Str::lower($words);
        $money = function (string $pattern) use ($lower): ?int {
            if (preg_match($pattern, $lower, $m) !== 1) {
                return null;
            }
            $n = (float) str_replace(',', '', $m[1]);

            return (int) ($n * match ($m[2] ?? '') {
                'k' => 1000, 'm', 'mil', 'million' => 1_000_000, default => 1,
            });
        };
        preg_match_all('/\b(?:in|near|around)\s+([A-Z][a-z]+(?:\s[A-Z][a-z]+)?)/', $words, $places);

        return $this->json([
            'suburbs' => array_values(array_unique($places[1])),
            'property_types' => array_keys(array_filter(['house' => 'house', 'unit' => 'unit|apartment|flat', 'townhouse' => 'townhouse', 'land' => 'land|block'], fn ($p) => preg_match("/\\b({$p})/", $lower) === 1)),
            'min_price' => $money('/(?:over|above|from|at least)\s*\$?\s*([\d.,]+)\s*(k|m|mil|million)?/'),
            'max_price' => $money('/(?:under|below|up to|max(?:imum)?|less than)\s*\$?\s*([\d.,]+)\s*(k|m|mil|million)?/'),
            'min_bedrooms' => preg_match('/(\d)\s*(?:\+\s*)?(?:bed|br|bedroom)/', $lower, $m) === 1 ? (int) $m[1] : null,
            'min_bathrooms' => preg_match('/(\d)\s*(?:\+\s*)?(?:bath)/', $lower, $m) === 1 ? (int) $m[1] : null,
            'min_car_spaces' => preg_match('/(\d)\s*(?:car|garage|parking)/', $lower, $m) === 1 ? (int) $m[1] : null,
            'features' => array_values(array_filter(['pool', 'air_conditioning', 'solar_panels', 'study'], fn ($k) => str_contains($lower, str_replace('_', ' ', explode('_', $k)[0])))),
            'keywords' => '',
        ]);
    }

    // ---- Agency writing --------------------------------------------------------------------------

    private function vendorNote(string $text): string
    {
        $get = fn (string $label) => preg_match('/'.preg_quote($label, '/').':\s*([^.]+)\./', $text, $m) === 1 ? trim($m[1]) : null;

        return 'Here’s how the week went for '.($get('Property') ?? 'your home').'. We had '.($get('Views on '.Brand::name()) ?? 'steady').' views on '.Brand::name().' and '
            .($get('Enquiries') ?? 'a few').' enquiries, and '.($get('Inspections') ?? 'our').' inspections went ahead. '
            .'Buyers have responded well to the photos and the floor plan. I’ll follow up everyone who came through and let you know what they say.';
    }

    private function socialPost(string $text): string
    {
        $suburb = preg_match('/Suburb:\s*([^.]+)\./', $text, $m) === 1 ? trim($m[1]) : 'the area';
        $headline = preg_match('/Headline:\s*([^.]+)\./', $text, $m) === 1 ? trim($m[1]) : 'A great new home';
        $link = preg_match('/Link:\s*(\S+?)\.?$/m', $text, $m) === 1 ? $m[1] : '';

        return "{$headline} 🏡\nNow on the market in {$suburb}. Come and see it at our next open home.\n{$link}";
    }

    // ---- Copilot ---------------------------------------------------------------------------------

    /**
     * The demo's reading of an Ask Soldly request (Sprint 50.10): good enough for the phrasings in the guide.
     *
     * @return array<string, mixed>
     */
    private function crmIntent(string $said): array
    {
        $stages = ['new lead' => 'new', 'appraisal booked' => 'appraisal_booked', 'appraised' => 'appraised', 'proposal sent' => 'proposal_sent', 'authority signed' => 'authority_signed',
            'listed' => 'listed', 'under offer' => 'under_offer', 'sold' => 'sold', 'settled' => 'settled', 'lost' => 'lost'];
        $lower = mb_strtolower($said);
        $stage = null;
        foreach ($stages as $words => $key) {
            if (preg_match('/\bto (the )?'.preg_quote($words, '/').'\b/', $lower) === 1) {
                $stage = $key;
            }
        }
        $due = preg_match('/\b(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/', $lower, $d) === 1 ? now('Australia/Sydney')->next(ucfirst($d[1]))->toDateString()
            : (str_contains($lower, 'tomorrow') ? now('Australia/Sydney')->addDay()->toDateString() : null);
        $address = preg_match('/\bfor (\d+[a-z]?\s+[A-Za-z ]+?(street|st|road|rd|avenue|ave|court|ct|lane|ln|parade|drive|dr|way|crescent|place))\b/i', $said, $a) === 1 ? $a[1] : null;
        $name = fn (string $pattern) => preg_match($pattern, $said, $m) === 1 ? trim($m[1]) : null;
        $action = match (true) {
            preg_match('/\b(overdue|late)\b/', $lower) === 1 && preg_match('/^\s*(who|what)/', $lower) === 1 => 'overdue',
            preg_match('/\bseller prospect|\binto (the |my )?pipeline|\bmake .+ a prospect/', $lower) === 1 => 'make_prospect',
            preg_match('/\bmark .+ (as )?lost\b/', $lower) === 1 => 'mark_lost',
            preg_match('/^\s*(please\s+)?move\b/', $lower) === 1 => 'move',
            preg_match('/\b(task|remind)\b/', $lower) === 1 => 'add_task',
            preg_match('/\bnote\b/', $lower) === 1 => 'add_note',
            default => 'none',
        };
        $who = match ($action) {
            'make_prospect' => $name('/\b(?:make|turn|add)\s+(.+?)\s+(?:a |into |to )/i'),
            'mark_lost' => $name('/\bmark\s+(.+?)\s+(?:as\s+)?lost/i'),
            'move' => $name('/\bmove\s+(.+?)\s+to\b/i'),
            'add_task' => $name('/\b(?:call|email|text|ring|phone|send)\s+([A-Z][a-z]+(?: [A-Z][a-z]+)?)/') ?? $name('/\bfor\s+([A-Z][a-z]+(?: [A-Z][a-z]+)?)/'),
            'add_note' => $name('/\b(?:to|for|on)\s+([A-Z][a-z]+(?:(?: and| &) [A-Z][a-z]+)?(?: [A-Z][a-z]+)?)/'),
            default => null,
        };

        return ['action' => $action, 'who' => $who, 'address' => $address, 'stage' => $stage,
            'reason' => $action === 'mark_lost' ? (trim(Str::after($said, 'lost'), " ,.:-\t") ?: null) : null,
            'task' => $action === 'add_task' ? ucfirst(trim((string) preg_replace('/^.*?\b(?:task|remind me)\s+(?:to\s+)?/i', '', (string) preg_replace('/\s+(on|by|this)\s+\w+day.*$/i', '', $said)))) : null,
            'due' => $due, 'note' => $action === 'add_note' ? trim(Str::after($said, ':')) : null];
    }

    private function copilot(string $text): string
    {
        if (str_contains($text, 'Turn the agent’s request into JSON')) { // Ask Soldly CRM actions (Sprint 50.10)
            return $this->json($this->crmIntent(trim(Str::after($text, 'The request:'))));
        }
        if (str_contains($text, 'Turn what the agent said about a new person')) { // quick add (Sprint 50.7)
            $said = Str::after($text, 'What the agent said:');
            $name = preg_match('/\b(?:Met|met|Spoke to|spoke to|Call|call)\s+([A-Z][a-z]+(?: (?:and|&) [A-Z][a-z]+)?(?: [A-Z][a-z]+)?)/', $said, $m) === 1 ? $m[1] : (preg_match('/\b([A-Z][a-z]+ [A-Z][a-z]+)\b/', $said, $m) === 1 ? $m[1] : 'New contact');
            $phone = preg_match('/(\+?61\s?4\d{2}|04\d{2})[\s]?\d{3}[\s]?\d{3}/', $said, $m) === 1 ? $m[0] : null;
            $email = preg_match('/[\w.+-]+@[\w-]+\.[\w.]+/', $said, $m) === 1 ? $m[0] : null;
            $address = preg_match('/\b\d+[A-Za-z]? [A-Z][a-z]+ (?:Street|St|Road|Rd|Avenue|Ave|Court|Ct|Lane|Ln|Parade|Drive|Dr|Way|Crescent|Place)\b(?:,? [A-Z][a-z]+)?/', $said, $m) === 1 ? $m[0] : null;
            $buyer = preg_match('/\b(buy|buyer|looking for|wants? a)\b/i', $said) === 1 && preg_match('/\bsell/i', $said) !== 1;

            return $this->json(['type' => $buyer ? 'buyer' : 'seller', 'name' => $name, 'phone' => $phone, 'email' => $email, 'address' => $address,
                'note' => trim(preg_replace('/\s+/', ' ', $said) ?? ''), 'follow_up' => preg_match('/call (?:back|them|him|her)?\s*(on )?(\w+day)/i', $said, $f) === 1 ? 'Call back' : null,
                'due' => preg_match('/(monday|tuesday|wednesday|thursday|friday|saturday|sunday)/i', $said, $d) === 1 ? now('Australia/Sydney')->next(ucfirst(strtolower($d[1])))->toDateString() : null]);
        }
        $facts = trim(Str::before(Str::after($text, 'Listing facts:'), "\n\n"));
        $line = fn (string $label) => preg_match('/^'.preg_quote($label, '/').':\s*(.+)$/m', $facts, $m) === 1 ? trim($m[1]) : null;
        $agent = preg_match('/Sign it from ([^.]+)\./', $text, $m) === 1 ? trim($m[1]) : (preg_match('/from ([A-Z][a-z]+ [A-Z][a-z]+)/', $text, $m) === 1 ? $m[1] : 'Your agent');

        if (str_contains($text, 'Draft the agent’s next reply')) {
            $buyer = preg_match('/^Buyer: (.+)$/m', $text, $m) === 1 ? $m[1] : '';
            $parts = ['Hi there,', '', 'Thanks for your message about '.($line('Address') ?? 'the property').'.'];
            if (preg_match('/price|offer|how much/i', $buyer) === 1 && $line('Advertised price') !== null) {
                $parts[] = 'The price guide is '.$line('Advertised price').'. The vendor will consider all offers, and you can make one online through '.Brand::name().'.';
            }
            if (preg_match('/inspect|open|see|view|when/i', $buyer) === 1 || $line('Next inspection') !== null) {
                $parts[] = $line('Next inspection') !== null ? 'The next open home is '.$line('Next inspection').'. I can also arrange a private inspection if that suits better.' : 'I can arrange a private inspection at a time that suits you.';
            }
            $parts[] = '';
            $parts[] = 'Kind regards,';
            $parts[] = $agent;

            return implode("\n", $parts);
        }
        if (str_contains($text, 'follow-up text message')) {
            preg_match_all('/^\d+\.\s+([^(\n]+?)\s*\(([^)]*)\)/m', Str::after($text, 'Buyers:'), $buyers, PREG_SET_ORDER);
            $address = $line('Address') ?? 'the property';

            return $this->json(['drafts' => array_map(fn ($b) => 'Hi '.Str::before(trim($b[1]), ' ').', thanks for coming through '.Str::before($address, ',').' today. '
                .(str_contains($b[2], 'price') ? 'Happy to talk through price and what the vendor is looking for. ' : 'Keen to hear what you thought. ')
                .'Any questions, just reply here. '.Str::before($agent, ' '), $buyers)]);
        }
        if (str_contains($text, 'summary of these offers')) {
            preg_match_all('/^Offer (\d+): (.+)$/m', $text, $offers, PREG_SET_ORDER);
            $out = array_map(fn ($o) => "Offer {$o[1]}: ".rtrim($o[2], '.').'.', $offers);
            $out[] = count($offers) > 1 ? 'The offers differ mainly in price, deposit and conditions; a shorter settlement and fewer conditions usually mean more certainty.' : 'This is the only current offer.';
            $out[] = 'Your conveyancer can advise on the contract terms.';

            return implode("\n\n", $out);
        }
        if (str_contains($text, 'Turn the agent’s notes into JSON')) {
            $notes = trim(Str::after($text, 'Notes:'));
            $tasks = [];
            foreach (preg_split('/[,.;]|\band\b/i', $notes) ?: [] as $bit) {
                $bit = trim($bit);
                if (preg_match('/^(send|call|email|book|follow up|arrange|text|ring|chase|prepare)\b/i', $bit) === 1) {
                    $due = match (true) {
                        (bool) preg_match('/tomorrow|tmrw/i', $bit) => now('Australia/Sydney')->addDay()->toDateString(),
                        (bool) preg_match('/next week/i', $bit) => now('Australia/Sydney')->addWeek()->startOfWeek()->toDateString(),
                        (bool) preg_match('/(monday|tuesday|wednesday|thursday|friday|saturday|sunday)/i', $bit, $d) => Carbon::parse('next '.$d[1], 'Australia/Sydney')->toDateString(),
                        default => null,
                    };
                    $tasks[] = ['title' => ucfirst(trim((string) preg_replace(['/\b(tomorrow|tmrw|next week|on (monday|tuesday|wednesday|thursday|friday|saturday|sunday))\b/i', '/\s{2,}/'], ['', ' '], $bit))), 'due' => $due];
                }
            }
            $stage = preg_match('/signed|authority/i', $notes) === 1 ? 'authority_signed' : (preg_match('/apprais/i', $notes) === 1 ? 'appraised' : null);

            return $this->json(['note' => ucfirst(rtrim($notes, '.')).'.', 'tasks' => $tasks, 'stage' => $stage, 'next_action' => $tasks[0]['title'] ?? null]);
        }
        if (str_contains($text, 'For each appointment')) {
            preg_match_all('/^\d+\.\s+(.+)\n(.*)$/m', $text, $items, PREG_SET_ORDER);

            return $this->json(['paragraphs' => array_map(fn ($i) => trim($i[2]) !== '' ? trim($i[2]).' Have the contract and your notes ready.' : 'Check the details before you go.', $items)]);
        }
        $known = array_filter(array_map('trim', explode("\n", Str::before(Str::after($text, 'Facts:'), 'Question:'))));

        return $known === [] || str_contains(implode(' ', $known), 'None on this page')
            ? 'Open a listing, prospect or conversation and ask again, and I’ll answer from what '.Brand::name().' has on it.'
            : 'From what '.Brand::name().' has here: '.implode('; ', array_slice($known, 0, 4)).'.';
    }

    // ---- Helpers --------------------------------------------------------------------------------

    /** @param  array<mixed>  $data */
    private function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<mixed>|null the first JSON object after a marker */
    private function firstJson(string $text, string $marker): ?array
    {
        $start = strpos($text, '{', (int) strpos($text, $marker));
        if ($start === false) {
            return null;
        }
        $depth = 0;
        $inString = false;
        for ($i = $start, $n = strlen($text); $i < $n; $i++) {
            $c = $text[$i];
            if ($c === '"' && $text[$i - 1] !== '\\') {
                $inString = ! $inString;
            } elseif (! $inString && $c === '{') {
                $depth++;
            } elseif (! $inString && $c === '}' && --$depth === 0) {
                $json = json_decode(substr($text, $start, $i - $start + 1), true);

                return is_array($json) ? $json : null;
            }
        }

        return null;
    }

    /** @param  list<string>  $items */
    private function list(array $items): string
    {
        return count($items) < 2 ? implode('', $items) : implode(', ', array_slice($items, 0, -1)).' and '.end($items);
    }
}
