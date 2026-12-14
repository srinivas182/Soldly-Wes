<?php

namespace App\Domain\Ai\Bot;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\Bot\Models\BotConversation;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Booking\Booking;
use App\Domain\Booking\Bookings;
use App\Domain\Booking\BookingSlots;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Sale\Results\SaleResults;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The bot on an agency's site and its agents' own sites (Sprint 39.3). It answers from the agency's
 * own listings, results, packages and answers; books calls and appraisals into the right agent's
 * calendar; and hands the visitor to a person. One conversation uses one AI credit; with none left
 * it still books and takes details, it just doesn't chat.
 */
class TenantBot
{
    public const ACTIONS = ['BOOK_CALL', 'BOOK_APPRAISAL', 'TALK_TO_PERSON'];

    public function __construct(
        private readonly BotEngine $engine,
        private readonly AiCredits $credits,
        private readonly Bookings $bookings,
        private readonly BookingSlots $slots,
        private readonly Inbox $inbox,
    ) {}

    /** @return array{enabled: bool, name: string, greeting: string, lead_user_id: int|null, faq: string} */
    public function settings(int $agencyId): array
    {
        $row = DB::table('agency_bots')->where('agency_id', $agencyId)->first();
        $agency = Agency::query()->find($agencyId);
        $name = $row !== null && filled($row->name) ? (string) $row->name : Brand::text('Ask {brand}');

        return [
            'enabled' => $row === null || (bool) $row->enabled,
            'name' => $name,
            'greeting' => $row !== null && filled($row->greeting) ? (string) $row->greeting
                : "Hi, I’m {$name}, ".($agency->name ?? 'the agency').'’s AI assistant. Ask me about our homes for sale, selling with us, or book a call or an appraisal.',
            'lead_user_id' => $row?->lead_user_id !== null ? (int) $row->lead_user_id : null,
            'faq' => (string) ($row->faq ?? ''),
        ];
    }

    /** @param  array{enabled: bool, name: string|null, greeting: string|null, lead_user_id: int|null, faq: string|null}  $values */
    public function save(int $agencyId, array $values): void
    {
        DB::table('agency_bots')->updateOrInsert(['agency_id' => $agencyId], [...$values, 'updated_at' => now(), 'created_at' => now()]);
    }

    /** The agent who gets bookings and hand-overs: the agent's own site, else the agency's choice, else a principal. */
    public function agentFor(BotConversation $c): ?User
    {
        $id = $c->agent_user_id ?? $this->settings((int) $c->agency_id)['lead_user_id'];
        $agency = Agency::query()->find($c->agency_id);
        $user = $id !== null ? $agency?->members()->where('users.id', $id)->first() : null;

        return $user ?? $agency?->members()->wherePivot('role', AgencyRole::Principal->value)->first();
    }

    public function start(Storefront $storefront, ?AgentSite $agentSite, ?string $ip): BotConversation
    {
        $s = $this->settings((int) $storefront->agency_id);
        $c = new BotConversation(['site' => 'agency', 'agency_id' => $storefront->agency_id, 'agent_user_id' => $agentSite?->user_id, 'bot_name' => $s['name'],
            'ip_hash' => $ip !== null ? hash('sha256', $ip.config('app.key')) : null]);
        $c->add('bot', $s['greeting']);
        $c->save();

        return $c;
    }

    /** @return array{text: string, actions: list<string>} */
    public function say(BotConversation $c, string $text): array
    {
        $c->add('visitor', $text);
        $agencyId = (int) $c->agency_id;
        if (! $c->credit_spent) {
            if (! $this->credits->spend($agencyId, 'website_bot', null, 'bot:'.$c->public_id)) {
                $reply = ['text' => 'Thanks for your message. I can’t chat just now, but you can book a call or an appraisal, or leave your details and a person will get back to you.', 'actions' => self::ACTIONS];
                $c->add('bot', $reply['text']);
                $c->forceFill(['meta' => [...($c->meta ?? []), 'no_credits' => true]])->save();

                return $reply;
            }
            $c->credit_spent = true;
        }
        $agency = Agency::query()->find($agencyId);
        $reply = $this->engine->reply($c, 'You help visitors to '.($agency->name ?? 'this agency').'’s website: buyers asking about homes for sale, and owners thinking of selling. Encourage booking a call or an appraisal, or talking to a person.', $this->facts($c), self::ACTIONS);
        $c->add('bot', $reply['text']);
        $c->save();

        return $reply;
    }

    /** What the bot may say: the agency, its agents, live listings, verified results, its packages and its own answers. */
    public function facts(BotConversation $c): string
    {
        $agency = Agency::query()->findOrFail($c->agency_id);
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();
        $agent = $c->agent_user_id !== null ? User::query()->find($c->agent_user_id) : null;
        $lines = ["AGENCY: {$agency->name}".($agency->phone ? ", phone {$agency->phone}" : '').($agency->email ? ", email {$agency->email}" : '').'.'];
        if ($agent !== null) {
            $lines[] = "This is the website of {$agent->name}, an agent at {$agency->name}. Bookings go to {$agent->name}.";
        }
        $lines[] = 'AGENTS: '.$agency->members()->wherePivotIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])->pluck('name')->implode(', ').'.';

        if ($storefront !== null) {
            $public = app(PublicListings::class);
            $lines[] = "\nHOMES ON THE MARKET (address shown as on the website; prices as advertised):";
            $listings = $public->owned($storefront)->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])->latest('listed_at')->limit(40)->get();
            foreach ($listings as $l) {
                $lines[] = '- '.$l->displayAddress().': '.$public->typeLabel($l).', '.collect(['beds' => $l->bedrooms, 'baths' => $l->bathrooms, 'cars' => $l->car_spaces])->filter(fn ($v) => $v !== null)->map(fn ($v, $k) => "{$v} {$k}")->implode(', ')
                    .'; '.$public->price($l).'; '.$l->status->label().'; page '.$public->path($l);
            }
            if ($listings->isEmpty()) {
                $lines[] = '- None listed right now.';
            }
            $packages = $storefront->sellerPackages()->active()->where('is_addon', false)->orderBy('price_cents')->get();
            if ($packages->isNotEmpty() && $storefront->offersPrivateSelling()) {
                $lines[] = "\nSELL IT YOURSELF PACKAGES (owners sell with our support, for a fixed price):";
                foreach ($packages as $p) {
                    $lines[] = "- {$p->name}: \$".number_format($p->chargeCents() / 100).". {$p->summary}";
                }
            }
        }
        $r = app(SaleResults::class)->for($agency->id);
        if ($r['ready']) {
            $lines[] = "\nVERIFIED RESULTS (last {$r['count']} sales): ".($r['median_days'] !== null ? "median {$r['median_days']} days on market; " : '')
                .($r['rating'] !== null ? "rating {$r['rating']} from {$r['reviews']} reviews." : '');
        }
        $faq = trim($this->settings($agency->id)['faq']);
        if ($faq !== '') {
            $lines[] = "\nTHE AGENCY’S OWN ANSWERS:\n".$faq;
        }
        $lines[] = "\nBookings: a phone call or an appraisal at the owner's home, with the [[BOOK_CALL]] or [[BOOK_APPRAISAL]] buttons. Anything else: [[TALK_TO_PERSON]].";

        return implode("\n", $lines);
    }

    /** @return list<array{date: string, label: string, slots: list<array{start: string, label: string}>}> */
    public function times(BotConversation $c, string $kind): array
    {
        $agent = $this->agentFor($c);

        return $agent === null ? [] : $this->slots->for($this->slots->settings((int) $c->agency_id, $agent->id), $kind);
    }

    /** @param  array{name: string, email: string, phone: string|null, address: string|null}  $person */
    public function book(BotConversation $c, string $kind, Carbon $start, array $person): Booking
    {
        $agent = $this->agentFor($c) ?? abort(404);
        $booking = $this->bookings->book($agent, (int) $c->agency_id, $kind, $start, ['name' => $person['name'], 'email' => $person['email'], 'mobile' => $person['phone'],
            'address' => $person['address'], 'notes' => 'Booked through '.$c->bot_name.".\n\n".mb_substr($c->transcript(), 0, 3000)], 'website_bot');
        $c->add('bot', 'Booked: '.strtolower($booking->label()).' with '.$agent->name.' on '.$this->bookings->when($booking).'. We’ve emailed you the details.');
        $c->forceFill(['name' => $person['name'], 'email' => $person['email'], 'phone' => $person['phone'], 'consent_at' => now(), 'outcome' => 'booked'])->save();

        return $booking;
    }

    /** @param  array{name: string, email: string, phone: string|null, address: string|null}  $person */
    public function handOver(BotConversation $c, array $person): Enquiry
    {
        $agent = $this->agentFor($c);
        $enquiry = Enquiry::acrossAgencies()->create([
            'agency_id' => $c->agency_id, 'assigned_to' => $agent?->id, 'source' => EnquirySource::Storefront, 'status' => EnquiryStatus::New,
            'name' => $person['name'], 'email' => $person['email'], 'phone' => $person['phone'],
            'message' => mb_substr("Asked for a person in the {$c->bot_name} chat.".($person['address'] ? "\nHome: {$person['address']}" : '')."\n\n".$c->transcript(), 0, 10000),
            'meta' => ['page' => 'website-bot', 'bot_conversation' => $c->public_id], 'received_at' => now(),
        ]);
        $this->inbox->fromEnquiry($enquiry, null);
        $c->add('bot', 'Thanks, '.explode(' ', $person['name'])[0].'. '.($agent?->name ?? 'Someone from the team').' will get back to you soon.');
        $c->forceFill(['name' => $person['name'], 'email' => $person['email'], 'phone' => $person['phone'], 'consent_at' => now(), 'status' => 'handed_over', 'outcome' => $c->outcome ?? 'handed_over'])->save();

        return $enquiry;
    }
}
