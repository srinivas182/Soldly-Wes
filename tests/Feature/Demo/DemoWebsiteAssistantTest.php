<?php

namespace Tests\Feature\Demo;

use App\Domain\Demo\DemoAiClient;
use Tests\TestCase;

/** Sprint 54.1 (QA, 22 Dec 2026): on the test site the website assistant answers from the agency's facts, not a placeholder. */
class DemoWebsiteAssistantTest extends TestCase
{
    private function ask(string $question, string $history = ''): string
    {
        $system = "You are Harbour Helper, the AI assistant on this website. You help visitors.\n\nFACTS:\nAGENCY: Harbour & Co Realty, phone 02 9000 0000.\nThis is the website of Sam Doyle, an agent at Harbour & Co Realty. Bookings go to Sam Doyle.\n"
            ."HOMES ON THE MARKET (address shown as on the website; prices as advertised):\n- 9 Fig Tree Lane, Hillcrest: House, 3 beds, 2 baths; $1,150,000; For sale; page /properties/9-fig-tree\n"
            ."- 2 Bay Rd, Bayview: Unit, 2 beds; Contact agent; For sale; page /properties/2-bay\n\nVERIFIED RESULTS (last 6 sales): median 21 days on market; rating 4.9 from 12 reviews.\n";

        return (new DemoAiClient)->complete('demo', $system, [['type' => 'text', 'text' => "The chat so far:\n{$history}Visitor: {$question}\n\nWrite your next reply."]])->text;
    }

    public function test_selling_gets_an_appraisal_offer_with_the_agent(): void
    {
        $reply = $this->ask('I need to sell my property, so can you help me?');
        $this->assertStringStartsWith("Hi, I'm Harbour Helper, the AI assistant for Harbour & Co Realty.", $reply);
        $this->assertStringContainsString('Sam Doyle visits', $reply);
        $this->assertStringContainsString('[[BOOK_APPRAISAL]]', $reply);
        $this->assertStringNotContainsString('sample AI answer', $reply);
    }

    public function test_recent_sales_buying_and_a_person_each_get_an_answer(): void
    {
        $sold = $this->ask('What homes have sold on Wren Street recently?');
        $this->assertStringContainsString('recent sales', $sold);
        $this->assertStringContainsString('median 21 days on market', $sold);

        $buy = $this->ask('What homes do you have for sale?', "Visitor: hello\nYou: Hi\n");
        $this->assertStringStartsNotWith('Hi,', $buy); // the greeting is only on the first reply
        $this->assertStringContainsString('**9 Fig Tree Lane, Hillcrest**: House, 3 beds, 2 baths, $1,150,000', $buy);

        $this->assertStringContainsString('[[TALK_TO_PERSON]]', $this->ask('Can I talk to someone?'));
    }
}
