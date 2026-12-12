<?php

namespace Tests\Feature\Compliance;

use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\Offers;
use App\Domain\Sale\EmailCode;
use App\Domain\Sale\Models\DirectoryConveyancer;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleMilestone;
use App\Domain\Sale\Models\SaleParty;
use App\Domain\Sale\Notifications\ConveyancerInvited;
use App\Domain\Sale\Notifications\ConveyancerWrote;
use App\Domain\Sale\Notifications\SaleMessageReceived;
use App\Domain\Vault\Models\DocumentVersion;
use App\Domain\Vault\Vault;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ConveyancerTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        Mail::fake();
        $this->seller = User::factory()->create(['name' => 'Sam Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'NSW', 'property_type' => 'house', 'status' => ListingStatus::Active, 'listed_at' => now()]);
        $this->base = "/seller/listings/{$this->listing->public_id}/legal";
    }

    private function url(SaleParty $party): string
    {
        return '/conveyancer/'.Crypt::decryptString($party->token_encrypted);
    }

    private function open(SaleParty $party): string
    {
        $this->mock(EmailCode::class, function ($m) {
            $m->shouldReceive('check')->andReturn(true);
            $m->shouldReceive('send');
        });
        $this->post($this->url($party).'/verify', ['code' => '123456'])->assertSessionHasNoErrors();

        return $this->url($party);
    }

    private function invite(string $side = 'seller', string $email = 'carla@conveyancing.test'): SaleParty
    {
        $this->actingAs($this->seller)->post("{$this->base}/conveyancers", ['side' => $side, 'name' => 'Carla Conveyancer', 'firm' => 'Harbour Conveyancing', 'email' => $email, 'note' => 'Contract by Friday please'])
            ->assertSessionHasNoErrors();

        return SaleParty::query()->where('side', $side)->whereNull('revoked_at')->latest('id')->firstOrFail();
    }

    private function acceptedOffer(array $terms = ['price' => 1250000, 'deposit' => 62500, 'settlement_days' => 42, 'conditions' => [['type' => 'finance', 'days' => 21]], 'buyer_names' => ['Bea Buyer'], 'conveyancer' => 'Bob from Buyer Law']): Offer
    {
        $offer = app(Offers::class)->submit($this->listing, $terms, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412 345 678'], 'web', null, true);
        app(OfferRoom::class)->accept($offer, 'seller', $this->seller);
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();

        return $offer->refresh();
    }

    private function pdfText(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);

        return implode('', array_map(fn ($x) => (string) @gzuncompress($x), $m[1]));
    }

    public function test_the_sellers_conveyancer_prepares_the_contract_before_listing(): void
    {
        $party = $this->invite();
        $this->assertSame('carla@conveyancing.test', $party->email);
        Notification::assertSentTo(new AnonymousNotifiable, ConveyancerInvited::class, function (ConveyancerInvited $n, $c, AnonymousNotifiable $to) {
            $mail = $n->toMail($to);

            return $to->routes['mail'] === 'carla@conveyancing.test' && str_contains(implode(' ', $mail->introLines), 'prepare the contract and disclosure documents');
        });

        // The link alone shows nothing: the emailed code opens it.
        $url = $this->url($party);
        $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->component('conveyancer/show')->where('verified', false)->has('documents', 0)->where('party.email', 'ca•••@conveyancing.test'));
        $this->post("{$url}/code")->assertSessionHas('status');
        $this->post("{$url}/verify", ['code' => '000000'])->assertSessionHasErrors('code');
        $this->open($party);

        $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->where('verified', true)->where('sale', null)
            ->where('outstanding.0.rule', 'nsw_contract')->where('outstanding.0.problem', 'not uploaded'));
        $item = app(ComplianceChecklist::class)->sync($this->listing)['nsw_contract'];
        $this->post("{$url}/documents", ['file' => UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.7\ncontract"), 'kind' => 'contract', 'item' => $item->id])->assertSessionHasNoErrors();

        $this->assertSame('done', $item->refresh()->status);
        $version = DocumentVersion::query()->sole();
        $this->assertSame('conveyancer', $version->uploaded_role);
        $this->assertSame('Carla Conveyancer, Harbour Conveyancing (seller\'s conveyancer)', $version->uploaded_name);
        $this->assertNotNull($party->refresh()->email_confirmed_at);
    }

    public function test_accepting_an_offer_opens_the_sale_with_the_right_steps(): void
    {
        $party = $this->invite();
        $this->actingAs($this->seller)->post("{$this->base}/conveyancers", ['side' => 'buyer', 'name' => 'Bob', 'email' => 'bob@buyerlaw.test'])->assertSessionHasErrors('side');

        $offer = $this->acceptedOffer();
        $sale = Sale::query()->sole();
        $this->assertSame($offer->id, $sale->offer_id);
        $this->assertSame(125000000, $sale->price_cents);
        $this->assertSame('NSW', $sale->state);
        $this->assertSame(
            ['contract_signed', 'exchanged', 'cooling_off_ends', 'deposit_paid', 'finance_approved', 'unconditional', 'clearance_certificate', 'settlement_booked', 'settled', 'keys'],
            SaleMilestone::query()->where('sale_id', $sale->id)->orderBy('id')->pluck('key')->all(),
        );
        $this->assertSame($sale->id, $party->refresh()->sale_id);

        $this->actingAs($this->seller)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sale.status_label', 'Offer accepted, contract not signed yet') // nothing binds until it is signed (Sprint 26.3)
            ->where('sale.advice.Price', '$1,250,000')
            ->where('sale.advice.Buyer', 'Bea Buyer')
            ->where('sale.advice.Conditions', fn ($v) => str_contains((string) $v, 'finance'))
            ->where('buyerConveyancerHint', 'Bob from Buyer Law')
            ->has('conveyancers', 1));

        $pdf = (string) $this->actingAs($this->seller)->get("{$this->base}/sale/advice.pdf")->assertOk()->getContent();
        $this->assertStringContainsString('$1,250,000', $this->pdfText($pdf));

        // Falling through closes the sale.
        app(OfferRoom::class)->fellThrough($offer, 'seller', $this->seller, 'Finance refused', false);
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();
        $this->assertSame('fell_through', $sale->refresh()->status);
    }

    public function test_conveyancers_update_steps_and_message_the_seller(): void
    {
        $this->acceptedOffer();
        $sellerSide = $this->invite();
        $url = $this->open($sellerSide);

        $this->put("{$url}/milestones/contract_signed", ['done' => true])->assertSessionHasNoErrors();
        $this->put("{$url}/milestones/finance_approved", ['due_at' => '2027-01-20'])->assertSessionHasNoErrors();
        $this->put("{$url}/milestones/keys", ['done' => true, 'done_at' => now()->addDays(2)->toDateString()])->assertSessionHasErrors('done_at');
        $this->put("{$url}/milestones/building_pest", ['done' => true])->assertSessionHasErrors('milestone'); // not a condition of this offer

        $steps = collect(Sale::query()->sole()->milestones()->get())->keyBy('key');
        $this->assertSame('Carla Conveyancer, Harbour Conveyancing', $steps['contract_signed']->done_by);
        $this->assertSame('conveyancer', $steps['finance_approved']->source);
        $this->assertSame('2027-01-20', $steps['finance_approved']->due_at?->setTimezone('Australia/Sydney')->toDateString());

        $this->post("{$url}/messages", ['body' => 'Contracts exchanged at 3pm.'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->seller, ConveyancerWrote::class);
        $this->actingAs($this->seller)->post("{$this->base}/conveyancers/{$sellerSide->id}/messages", ['body' => 'Thanks Carla'])->assertSessionHasNoErrors();
        Notification::assertSentTo(new AnonymousNotifiable, SaleMessageReceived::class);
        $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->has('messages', 2)->where('messages.1.body', 'Thanks Carla')->where('messages.1.role', 'seller'));

        // The seller can tick steps too, and sees the conveyancer's.
        $this->actingAs($this->seller)->put("{$this->base}/sale/milestones/deposit_paid", ['done' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->seller)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sale.milestones.0.done_by', 'Carla Conveyancer, Harbour Conveyancing')
            ->where('sale.milestones.3.done_by', 'Sam Seller'));
    }

    public function test_the_buyers_conveyancer_sees_only_what_the_buyer_may_have(): void
    {
        $vault = app(Vault::class);
        $contract = $vault->store($this->listing, "%PDF-1.7\ncontract", 'contract.pdf', 'contract', null, $this->seller)->document;
        $contract->update(['sharing' => 'buyers']);
        $private = $vault->store($this->listing, "%PDF-1.7\nprivate", 'notes.pdf', 'other', null, $this->seller)->document;
        $this->acceptedOffer();

        $this->actingAs($this->seller)->post("{$this->base}/conveyancers", ['side' => 'buyer', 'name' => 'Bob Buyerlaw', 'email' => 'bob@buyerlaw.test'])->assertSessionHasNoErrors();
        $buyerSide = SaleParty::query()->where('side', 'buyer')->sole();
        $url = $this->open($buyerSide);

        $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->has('documents', 1)->where('documents.0.title', 'Contract of sale')->where('outstanding', []));
        $this->get("{$url}/versions/{$contract->current_version_id}")->assertOk();
        $this->get("{$url}/versions/{$private->current_version_id}")->assertNotFound();

        // Their upload goes to the vault, privately, not against the seller's checklist.
        $this->post("{$url}/documents", ['file' => UploadedFile::fake()->createWithContent('finance.pdf', "%PDF-1.7\napproved"), 'kind' => 'other'])->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->has('documents', 2));

        // Removing them stops the link.
        $this->actingAs($this->seller)->delete("{$this->base}/conveyancers/{$buyerSide->id}")->assertSessionHasNoErrors();
        $this->get($url)->assertNotFound();
    }

    public function test_the_directory_shows_conveyancers_for_the_sellers_state_with_any_referral_fee(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->post('/admin/conveyancers', ['name' => 'Nina', 'firm' => 'NSW Conveyancing Co', 'states' => ['NSW', 'ACT'], 'email' => 'nina@nswc.test', 'referral_note' => '$50 per completed sale'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/conveyancers', ['name' => 'Vic', 'firm' => 'Vic Only', 'states' => ['VIC'], 'email' => 'vic@vic.test'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/admin/conveyancers')->assertInertia(fn (AssertableInertia $p) => $p->component('admin/conveyancers')->has('conveyancers', 2));

        $this->actingAs($this->seller)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p
            ->has('directory', 1)
            ->where('directory.0.firm', 'NSW Conveyancing Co')
            ->where('directory.0.referral_note', '$50 per completed sale'));

        $this->actingAs($admin)->patch('/admin/conveyancers/'.DirectoryConveyancer::query()->where('firm', 'NSW Conveyancing Co')->value('id'))->assertSessionHasNoErrors();
        $this->actingAs($this->seller)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->has('directory', 0));
        $this->actingAs($this->seller)->get('/admin/conveyancers')->assertForbidden();
        $this->assertNotNull(Contact::query()->withoutGlobalScopes()->count());
    }
}
