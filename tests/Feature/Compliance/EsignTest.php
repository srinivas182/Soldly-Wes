<?php

namespace Tests\Feature\Compliance;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Contact\Models\Contact;
use App\Domain\Esign\EsignUsage;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Esign\Models\EnvelopeEvent;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Esign\Notifications\EnvelopeFinished;
use App\Domain\Esign\Notifications\SignRequest;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\Offers;
use App\Domain\Pdf\PdfDict;
use App\Domain\Pdf\PdfReader;
use App\Domain\Pdf\PdfRef;
use App\Domain\Sale\Models\Sale;
use App\Domain\Vault\Disclosure;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Vault;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class EsignTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->seed([SellerPackageSeeder::class, AgencyPlanSeeder::class]);
        $this->seller = User::factory()->create(['name' => 'Sam Seller', 'email' => 'sam@seller.test', 'phone' => '0411 222 333']);
    }

    private function listing(string $state = 'NSW', string $package = 'plus'): Listing
    {
        return Listing::factory()->create([
            'agency_id' => null, 'seller_id' => $this->seller->id, 'state' => $state, 'status' => ListingStatus::Active, 'listed_at' => now(),
            'seller_package_id' => SellerPackage::query()->whereNull('storefront_id')->where('slug', $package)->value('id'),
        ]);
    }

    private function pdf(Listing $listing, string $kind = 'contract'): Document
    {
        return app(Vault::class)->store($listing, (string) file_get_contents(base_path('tests/fixtures/pdf/classic.pdf')), 'contract.pdf', $kind, null, $this->seller)->document;
    }

    /** An accepted offer from Bea, so there is a sale and a buyer contact. */
    private function sale(Listing $listing): Contact
    {
        $offer = app(Offers::class)->submit($listing, ['price' => 900000], ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412 345 678'], 'web', null, true);
        app(OfferRoom::class)->accept($offer, 'seller', $this->seller);
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();

        return $offer->refresh()->contact()->firstOrFail();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function signers(Contact $buyer): array
    {
        return [
            ['role' => 'buyer', 'name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'mobile' => '0412 345 678', 'contact_id' => $buyer->id],
            ['role' => 'seller', 'name' => 'Sam Seller', 'email' => 'sam@seller.test', 'mobile' => '0411 222 333'],
        ];
    }

    private function signerUrl(EnvelopeSigner $signer): string
    {
        return '/sign/'.Crypt::decryptString($signer->token_encrypted);
    }

    private function openAs(EnvelopeSigner $signer): string
    {
        $this->mock(MobileVerification::class, fn ($m) => $m->shouldReceive('check')->andReturn(true));
        $url = $this->signerUrl($signer);
        $this->post("{$url}/verify", ['code' => '123456'])->assertSessionHasNoErrors();

        return $url;
    }

    private static function drawn(): string
    {
        $image = imagecreatetruecolor(300, 90);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        imageline($image, 10, 60, 290, 30, (int) imagecolorallocate($image, 0, 0, 0));
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    public function test_signing_needs_plus_assisted_or_the_add_on(): void
    {
        $listing = $this->listing('NSW', 'essentials');
        $buyer = $this->sale($listing);
        $base = "/seller/listings/{$listing->public_id}/legal";
        $doc = $this->pdf($listing);

        $this->actingAs($this->seller)->get($base)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('esign.allowed', false)
            ->where('esign.upgrade', "/seller/listings/{$listing->public_id}/package")
            ->where('esign.defaults.0.name', 'Bea Buyer')
            ->where('esign.defaults.1.role', 'seller'));
        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $doc->id, 'kind' => 'contract', 'signers' => $this->signers($buyer)])->assertSessionHasErrors('esign');

        // The add-on, paid for this listing, allows it.
        $addon = SellerPackage::query()->whereNull('storefront_id')->where('slug', 'e-signing')->firstOrFail();
        $orderId = DB::table('orders')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'kind' => 'seller_package', 'status' => 'paid', 'user_id' => $this->seller->id, 'listing_id' => $listing->id,
            'buyer_name' => 'Sam Seller', 'buyer_email' => 'sam@seller.test', 'subtotal_cents' => 4900, 'total_cents' => 4900, 'gst_cents' => 445, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_items')->insert(['order_id' => $orderId, 'seller_package_id' => $addon->id, 'description' => 'Electronic signing', 'unit_price_cents' => 4900, 'total_cents' => 4900, 'is_addon' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $doc->id, 'kind' => 'contract', 'signers' => $this->signers($buyer)])->assertSessionHasNoErrors();
    }

    public function test_signers_sign_in_order_and_everyone_gets_the_sealed_copy(): void
    {
        $listing = $this->listing();
        $buyer = $this->sale($listing);
        $doc = $this->pdf($listing);
        $base = "/seller/listings/{$listing->public_id}/legal";

        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $doc->id, 'kind' => 'contract', 'initial_pages' => true, 'signers' => $this->signers($buyer)])
            ->assertSessionHas('status', 'Sent for signing. Bea Buyer has been emailed first.');
        $envelope = Envelope::query()->sole();
        [$bea, $sam] = $envelope->signers()->get()->all();
        Notification::assertSentTo(new AnonymousNotifiable, SignRequest::class, fn (SignRequest $n) => $n->signer->is($bea));
        Notification::assertNotSentTo(new AnonymousNotifiable, SignRequest::class, fn (SignRequest $n) => $n->signer->is($sam));
        $this->assertSame(1, (int) DB::table('message_usage')->where('channel', EsignUsage::CHANNEL)->where('listing_id', $listing->id)->sum('segments'));

        // Sam can't sign before Bea, and nobody sees anything without the code.
        $this->get($this->signerUrl($bea).'/document.pdf')->assertForbidden();
        $samUrl = $this->openAs($sam);
        $this->post($samUrl, ['consent' => true, 'type' => 'typed', 'text' => 'Sam Seller'])->assertSessionHasErrors('signature');

        $url = $this->openAs($bea);
        $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->component('sign/show')->where('turn', true)->where('viewed', false)->has('signers', 2));
        $this->post($url, ['consent' => true, 'type' => 'typed', 'text' => 'Bea Buyer'])->assertSessionHasErrors('signature'); // must open it first
        $this->assertSame((string) file_get_contents(base_path('tests/fixtures/pdf/classic.pdf')), $this->get("{$url}/document.pdf")->assertOk()->getContent());
        $this->post($url, ['type' => 'typed', 'text' => 'Bea Buyer'])->assertSessionHasErrors('consent');
        $this->post($url, ['consent' => true, 'type' => 'typed', 'text' => 'Bea Buyer'])->assertSessionHasNoErrors();
        $this->assertNotNull($bea->refresh()->signed_at);
        $this->assertSame($doc->current?->sha256, $bea->document_sha256);
        Notification::assertSentTo(new AnonymousNotifiable, SignRequest::class, fn (SignRequest $n) => $n->signer->is($sam));

        // Sam draws his signature; that completes it.
        $samUrl = $this->openAs($sam);
        $this->get("{$samUrl}/document.pdf")->assertOk();
        $this->post($samUrl, ['consent' => true, 'type' => 'drawn', 'image' => 'not an image'])->assertSessionHasErrors('image');
        $this->post($samUrl, ['consent' => true, 'type' => 'drawn', 'image' => self::drawn()])->assertSessionHasNoErrors();

        $envelope->refresh();
        $this->assertSame('completed', $envelope->status);
        $signed = app(Vault::class)->read($envelope->signedVersion()->firstOrFail());
        $original = (string) file_get_contents(base_path('tests/fixtures/pdf/classic.pdf'));
        $this->assertStringStartsWith($original, $signed);
        $this->assertCount(5, (new PdfReader($signed))->pages()); // 3 pages + signatures + certificate
        $this->assertSame(hash('sha256', $signed), $envelope->sealed_sha256);
        $this->assertSealValid($signed);
        $this->assertSealBroken(substr_replace($signed, 'X', 200, 1));
        $text = $this->pdfText($signed);
        $this->assertStringContainsString('Signing certificate', $text);
        $this->assertStringContainsString('Initialled: BB', $text);
        $this->assertStringContainsString('(Bea Buyer) Tj', $text);

        Notification::assertSentTimes(EnvelopeFinished::class, 3); // both signers and the seller
        Notification::assertSentTo($this->seller, EnvelopeFinished::class, fn (EnvelopeFinished $n) => $n->what === 'completed');
        $this->get("{$samUrl}/signed.pdf")->assertOk();
        $this->assertNotNull(Sale::query()->sole()->milestones()->where('key', 'contract_signed')->value('done_at'));
        $this->assertSame('Signed: Contract of sale', Document::query()->latest('id')->value('title'));
        $this->assertTrue(EnvelopeEvent::query()->where('event', 'opened_document')->exists());
    }

    public function test_a_queensland_contract_waits_for_the_buyer_to_confirm_the_disclosure(): void
    {
        $listing = $this->listing('QLD');
        $buyer = $this->sale($listing);
        $contract = $this->pdf($listing);
        $base = "/seller/listings/{$listing->public_id}/legal";

        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $contract->id, 'kind' => 'contract', 'signers' => $this->signers($buyer)])
            ->assertSessionHasErrors(['signers.0.contact_id' => 'The contract can\'t go to Bea Buyer yet. Form 2 seller disclosure statement: not in the vault yet. Prescribed certificates: not in the vault yet.']);

        $checklist = app(ComplianceChecklist::class);
        $items = $checklist->sync($listing);
        $form2 = $this->pdf($listing, 'form_2');
        $certs = $this->pdf($listing, 'certificate');
        $checklist->attach($items['qld_form_2'], $form2->current()->firstOrFail(), $this->seller);
        $checklist->attach($items['qld_certificates'], $certs->current()->firstOrFail(), $this->seller);
        $link = app(Disclosure::class)->share($listing, $buyer, [$form2, $certs]);
        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $contract->id, 'kind' => 'contract', 'signers' => $this->signers($buyer)])->assertSessionHasErrors('signers.0.contact_id');

        app(Disclosure::class)->acknowledge($link, null, null);
        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $contract->id, 'kind' => 'contract', 'signers' => $this->signers($buyer)])->assertSessionHasNoErrors();

        // The Form 2 itself, signed by the seller alone, needs no buyer gate.
        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $form2->id, 'kind' => 'disclosure', 'signers' => [$this->signers($buyer)[1]]])->assertSessionHasNoErrors();
    }

    public function test_declining_cancelling_and_reminders(): void
    {
        $listing = $this->listing();
        $buyer = $this->sale($listing);
        $doc = $this->pdf($listing);
        $base = "/seller/listings/{$listing->public_id}/legal";
        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $doc->id, 'kind' => 'contract', 'signers' => $this->signers($buyer)])->assertSessionHasNoErrors();
        $first = Envelope::query()->sole();
        $bea = $first->signers()->firstOrFail();

        $this->travel(49)->hours();
        $this->artisan('soldly:esign:remind')->expectsOutput('1 signers reminded.')->assertSuccessful();
        $this->artisan('soldly:esign:remind')->expectsOutput('0 signers reminded.')->assertSuccessful();
        Notification::assertSentTo(new AnonymousNotifiable, SignRequest::class, fn (SignRequest $n) => $n->reminder);

        $url = $this->openAs($bea);
        $this->post("{$url}/decline", ['reason' => 'Price is wrong'])->assertSessionHasNoErrors();
        $this->assertSame('declined', $first->refresh()->status);
        Notification::assertSentTo($this->seller, EnvelopeFinished::class, fn (EnvelopeFinished $n) => $n->what === 'declined' && str_contains((string) $n->note, 'Price is wrong'));

        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $doc->id, 'kind' => 'contract', 'signers' => $this->signers($buyer)])->assertSessionHasNoErrors();
        $second = Envelope::query()->latest('id')->firstOrFail();
        $this->actingAs($this->seller)->post("{$base}/envelopes/{$second->id}/void", ['reason' => 'Wrong version'])->assertSessionHasNoErrors();
        $this->assertSame('voided', $second->refresh()->status);
        Notification::assertSentTo(new AnonymousNotifiable, EnvelopeFinished::class, fn (EnvelopeFinished $n) => $n->what === 'voided');
        $this->actingAs($this->seller)->post("{$base}/envelopes/{$second->id}/void", ['reason' => 'Again'])->assertSessionHasErrors('envelope');
    }

    public function test_a_wa_offer_and_acceptance_shows_the_agreed_terms_and_tells_the_buyer(): void
    {
        $listing = $this->listing('WA');
        $buyer = $this->sale($listing);
        $oa = $this->pdf($listing, 'offer_acceptance');
        $base = "/seller/listings/{$listing->public_id}/legal";
        $nsw = $this->listing('NSW');
        $this->actingAs($this->seller)->post("/seller/listings/{$nsw->public_id}/legal/envelopes", ['document_id' => $this->pdf($nsw)->id, 'kind' => 'offer_acceptance', 'signers' => $this->signers($buyer)])->assertSessionHasErrors('kind');

        $this->actingAs($this->seller)->post("{$base}/envelopes", ['document_id' => $oa->id, 'kind' => 'offer_acceptance', 'signers' => $this->signers($buyer)])->assertSessionHasNoErrors();
        $envelope = Envelope::query()->sole();
        foreach ($envelope->signers()->get() as $signer) {
            $url = $this->openAs($signer);
            $this->get("{$url}/document.pdf")->assertOk();
            $this->post($url, ['consent' => true, 'type' => 'typed', 'text' => $signer->name])->assertSessionHasNoErrors();
        }
        $envelope->refresh();
        $this->assertSame('completed', $envelope->status);
        $this->assertStringContainsString('Agreed terms \\(from the accepted offer on SoldSolo\\)', $this->pdfText(app(Vault::class)->read($envelope->signedVersion()->firstOrFail())));
        $this->assertTrue(EnvelopeEvent::query()->where('event', 'acceptance_communicated')->exists());
    }

    public function test_agencies_on_starter_can_send_and_pay_per_document(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'starter')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'state' => 'SA', 'status' => ListingStatus::Active]);
        $doc = $this->pdf($listing);

        $this->actingAs($principal)->post("/agency/listings/{$listing->public_id}/legal/envelopes", ['document_id' => $doc->id, 'kind' => 'other', 'signers' => [
            ['role' => 'vendor', 'name' => 'Vera Vendor', 'email' => 'vera@vendor.test', 'mobile' => '0400 000 111'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['period' => now()->setTimezone('Australia/Sydney')->format('Y-m'), 'allowance' => 0, 'used' => 1, 'over' => 1, 'price_cents' => 990], app(EsignUsage::class)->summary($agency));
        $this->assertSame(EnvelopeSigner::query()->sole()->envelope_id, Envelope::query()->sole()->id);

        // Mobiles are checked.
        $this->actingAs($principal)->post("/agency/listings/{$listing->public_id}/legal/envelopes", ['document_id' => $doc->id, 'kind' => 'other', 'signers' => [
            ['role' => 'vendor', 'name' => 'Vera Vendor', 'email' => 'vera@vendor.test', 'mobile' => '02 9999 0000'],
        ]])->assertSessionHasErrors('signers.0.mobile');
        $this->get('/sign/'.str_repeat('x', 40))->assertNotFound();
    }

    private function pdfText(string $pdf): string
    {
        $reader = new PdfReader($pdf);
        $text = '';
        foreach ($reader->pages() as [$num, $page]) {
            $contents = $page->get('Contents');
            foreach (is_array($contents) ? $contents : [$contents] as $ref) {
                if ($ref instanceof PdfRef) {
                    ['value' => $dict, 'stream' => $raw] = $reader->object($ref->num);
                    $text .= $dict instanceof PdfDict && $raw !== null ? $reader->decode($dict, $raw) : '';
                }
            }
        }

        return $text;
    }

    private function assertSealValid(string $pdf, bool $expected = true): void
    {
        $this->assertSame(1, preg_match_all('/ByteRange \[0 (\d+) (\d+) (\d+)\]/', $pdf, $m, PREG_SET_ORDER));
        [, $a, $b] = array_map('intval', $m[0]);
        $hex = substr($pdf, $a + 1, $b - $a - 2);
        $bin = (string) hex2bin($hex);
        $lengthBytes = ord($bin[1]) & 0x7F;
        $length = 0;
        for ($i = 0; $i < $lengthBytes; $i++) {
            $length = ($length << 8) | ord($bin[2 + $i]);
        }
        $sig = (string) tempnam(sys_get_temp_dir(), 'sig');
        $data = (string) tempnam(sys_get_temp_dir(), 'dat');
        file_put_contents($sig, substr($bin, 0, 2 + $lengthBytes + $length));
        file_put_contents($data, substr($pdf, 0, $a).substr($pdf, $b));
        $ok = openssl_cms_verify($data, OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, null, [], null, null, null, $sig, OPENSSL_ENCODING_DER);
        @unlink($sig);
        @unlink($data);
        $this->assertSame($expected, $ok);
    }

    private function assertSealBroken(string $pdf): void
    {
        $this->assertSealValid($pdf, false);
    }
}
