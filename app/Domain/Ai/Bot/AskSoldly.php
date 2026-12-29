<?php

namespace App\Domain\Ai\Bot;

use App\Domain\Ai\Bot\Models\BotConversation;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Billing\Gst;
use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Notifications\NewEnquiryReceived;
use App\Domain\Marketing\Showcase\AgencyFaqs;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Domain\Sre\SrePartner;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Ask Soldly on soldsolo.com.au (Sprint 39.2): answers agencies' and agents' questions from the
 * feature list, the plan prices and the FAQ, books a demo in Soldly's own calendar, and turns
 * anyone who leaves details into an enquiry for HQ. HQ pays for these chats; no tenant's credits.
 */
class AskSoldly
{
    public const ACTIONS = ['BOOK_DEMO', 'START_TRIAL', 'TALK_TO_PERSON'];

    public function __construct(private readonly BotEngine $engine, private readonly DemoCalendar $calendar, private readonly AiCredits $credits) {}

    public function name(): string
    {
        return Brand::text('Ask {brand}');
    }

    public function greeting(): string
    {
        return Brand::text('Hi, I’m {brand}’s AI assistant. Ask me anything about {brand} for agencies and agents: features, prices, moving from your current system. I can also book you a demo.');
    }

    public function start(?string $ip): BotConversation
    {
        $c = new BotConversation(['site' => 'main', 'bot_name' => $this->name(), 'ip_hash' => $ip !== null ? hash('sha256', $ip.config('app.key')) : null]);
        $c->add('bot', $this->greeting());
        $c->save();

        return $c;
    }

    /** @return array{text: string, actions: list<string>} */
    public function say(BotConversation $c, string $text): array
    {
        $c->add('visitor', $text);
        $reply = $this->engine->reply($c, Brand::text('You help Australian real estate agencies and agents understand {brand}, the private-sale and agency software, and book a demo or start a free trial.'), $this->facts(), self::ACTIONS);
        $c->add('bot', $reply['text']);
        $c->save();

        return $reply;
    }

    /** What the bot may say: the feature list, plans and prices, Soldly's own seller packages and the FAQ. */
    public function facts(): string
    {
        $lines = [Brand::text('{brand} ({domain}) is Australian software for real estate agencies and solo agents. Home owners can also sell privately with {brand} directly.')];
        $gst = Gst::charged() ? ' + GST' : '';
        $credits = $this->credits->includedByPlan();
        $lines[] = "\nPLANS (prices before GST; GST at ".Gst::percent().'% is added when paying; free trial, no lock-in):';
        foreach (AgencyPlan::query()->forAgencies()->purchasable()->ordered()->get() as $p) {
            $lines[] = "- {$p->name}: \$".number_format($p->monthly_price_cents / 100).$gst.' a month for the agency'
                .($p->extra_agent_monthly_cents > 0 ? ', plus $'.number_format($p->extra_agent_monthly_cents / 100).$gst.' a month per agent' : '')
                .'. '.($credits[$p->slug] ?? 0).' AI credits a month. '.rtrim((string) $p->summary, '.').'. Includes: '.implode('; ', $p->features ?? []).'.';
        }
        $pack = $this->credits->pack();
        $lines[] = "AI credits: one website bot conversation or one Ask {brand} request in the back office uses one credit. Top-ups: {$pack['credits']} credits for \$".number_format($pack['price_cents'] / 100).$gst.'; bought credits never expire.';
        $lines[] = "\nPRIVATE SELLING IS RUN BY {brand} ALONE (since 29 Dec 2026): agencies and solo agents do not sell private-sale packages. Home owners who sell privately with {brand} and want an expert are matched with verified local agencies, who accept them as leads. The prices below are {brand}'s own packages for owners selling themselves; never present them as what an agency charges or earns.";
        $lines[] = "\nSOLO AGENTS: licensed agents who trade in their own name can choose a solo plan (one person, one office, no team).";
        foreach (AgencyPlan::query()->forSolo()->purchasable()->ordered()->get() as $p) {
            $lines[] = "- {$p->name}: \$".number_format($p->monthly_price_cents / 100).$gst." a month. {$p->summary}";
        }
        $lines[] = "\nPRIVATE SELLERS ({brand}'s own Sell it yourself packages, for owners, not agencies):";
        foreach (SellerPackage::query()->whereNull('storefront_id')->where('active', true)->where('is_addon', false)->orderBy('price_cents')->get() as $p) {
            $lines[] = "- {$p->name}: \$".number_format($p->price_cents / 100).($p->addsGst() ? $gst : '').'. '.$p->summary;
        }
        $lines[] = "\nFEATURES:";
        foreach (FeatureCatalogue::areas() as $area) {
            foreach ($area['groups'] as $group) {
                foreach ($group['items'] as $item) {
                    $lines[] = "- {$item['title']}: {$item['body']}".(isset($item['plans']) ? ' (plans: '.implode(', ', $item['plans']).')' : '');
                }
            }
        }
        $lines[] = "\nFAQ:";
        foreach (app(AgencyFaqs::class)->all() as $f) {
            $lines[] = '- Q: '.$f['question'].' A: '.$f['answer'];
        }
        $lines[] = "\nSOCIALREALESTATE.AI: ".SrePartner::disclosure().' {brand} publishes listings there automatically, but it is not part of {brand}. '.SrePartner::supportLine();
        $lines[] = "\nA demo is a ".$this->calendar->config()['minutes'].'-minute call, booked with the [[BOOK_DEMO]] button. The free trial starts with [[START_TRIAL]].';
        // The days and hours HQ set (tester report, 19 Dec 2026): the bot offered a Saturday demo when Saturdays were closed.
        $lines[] = 'DEMO HOURS (Sydney time): '.$this->calendar->hoursSentence().' Only offer demos on these days and times. '
            .'If someone asks for another day or time, say demos are not available then, name the days that are, and offer the [[BOOK_DEMO]] button.';

        return Brand::text(implode("\n", $lines));
    }

    /**
     * The visitor left their details (with consent): an enquiry for HQ with the chat.
     *
     * @param  array{name: string, email: string, phone?: string|null, agency_name?: string|null}  $person
     */
    public function leaveDetails(BotConversation $c, array $person, string $outcome = 'details_left'): PartnerEnquiry
    {
        $c->forceFill(['name' => $person['name'], 'email' => $person['email'], 'phone' => $person['phone'] ?? null, 'consent_at' => now(), 'outcome' => $c->outcome ?? $outcome])->save();
        $enquiryId = $c->meta['enquiry_id'] ?? null;
        $enquiry = is_int($enquiryId) ? PartnerEnquiry::query()->find($enquiryId) : null;
        $message = "From the {$c->bot_name} chat:\n".$c->transcript();
        if ($enquiry === null) {
            $enquiry = PartnerEnquiry::query()->create(['type' => EnquiryType::Bot, 'status' => EnquiryStatus::New, 'name' => $person['name'], 'email' => $person['email'],
                'phone' => $person['phone'] ?? null, 'agency_name' => $person['agency_name'] ?? null, 'message' => mb_substr($message, 0, 20000)]);
            $c->forceFill(['meta' => [...($c->meta ?? []), 'enquiry_id' => $enquiry->id]])->save();
            Notification::route('mail', (string) config('soldly.contact.enquiries_email'))->notify(new NewEnquiryReceived($enquiry));
        } else {
            $enquiry->forceFill(['message' => mb_substr($message, 0, 20000)])->save();
        }

        return $enquiry;
    }

    /** @param  array{name: string, email: string, phone?: string|null, agency_name?: string|null}  $person */
    public function bookDemo(BotConversation $c, Carbon $start, array $person): void
    {
        $enquiry = $this->leaveDetails($c, $person, 'demo_booked');
        $summary = collect($c->messages)->where('role', 'visitor')->pluck('text')->take(-3)->implode(' / ');
        $booking = $this->calendar->book($start, [...$person, 'notes' => mb_substr($summary, 0, 1000)], $c->id, $enquiry->id);
        $when = $booking->starts_at->copy()->setTimezone(DemoCalendar::TZ)->format('l j F, g:ia');
        $c->add('bot', "Your demo is booked for {$when} Sydney time. We’ve emailed you the invite.");
        $c->forceFill(['outcome' => 'demo_booked'])->save();
        $enquiry->forceFill(['message' => mb_substr("Demo booked for {$when} Sydney time.\n\n".$enquiry->message, 0, 20000)])->save();
    }
}
