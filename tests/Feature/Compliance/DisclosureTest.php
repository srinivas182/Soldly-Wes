<?php

namespace Tests\Feature\Compliance;

use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Offer\Offers;
use App\Domain\Pdf\PdfReader;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Vault\Disclosure;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentShare;
use App\Domain\Vault\Notifications\DocumentsShared;
use App\Domain\Vault\Vault;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DisclosureTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        Mail::fake();
        $this->seller = User::factory()->create();
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'QLD', 'status' => ListingStatus::Active, 'listed_at' => now()]);
    }

    private function buyer(string $name = 'Bea Buyer', ?string $mobile = '0412 345 678'): Contact
    {
        return Contact::query()->withoutGlobalScopes()->create(['owner_user_id' => $this->seller->id, 'name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@buyer.test', 'mobile' => $mobile, 'kind' => 'buyer', 'source' => 'test']);
    }

    private function document(string $kind = 'form_2', string $body = 'form two'): Document
    {
        $pdf = (string) file_get_contents(base_path('tests/fixtures/pdf/classic.pdf'));

        return app(Vault::class)->store($this->listing, $pdf."% {$body}\n", "{$kind}.pdf", $kind, null, $this->seller)->document;
    }

    private function token(DisclosureLink $link): string
    {
        return Crypt::decryptString($link->token_encrypted);
    }

    private function verified(DisclosureLink $link): void
    {
        $this->mock(MobileVerification::class, fn ($m) => $m->shouldReceive('check')->andReturn(true));
        $this->post('/disclosure/'.$this->token($link).'/verify', ['code' => '123456'])->assertSessionHasNoErrors();
    }

    public function test_sharing_needs_a_mobile_and_emails_the_buyer_a_private_link(): void
    {
        $form2 = $this->document();

        try {
            app(Disclosure::class)->share($this->listing, $this->buyer('No Mobile', null), [$form2]);
            $this->fail('Sharing needs a mobile.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('has no Australian mobile number', $e->getMessage());
        }

        $link = app(Disclosure::class)->share($this->listing, $this->buyer(), [$form2], null, $this->seller);
        $this->assertSame('+61412345678', $link->mobile);
        $this->assertSame(1, DocumentShare::query()->where('disclosure_link_id', $link->id)->count());
        Notification::assertSentTo(new AnonymousNotifiable, DocumentsShared::class, fn (DocumentsShared $n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'bea.buyer@buyer.test' && $n->titles === ['Form 2 seller disclosure statement']);
        $this->assertNotSame($this->token($link), $link->token_hash);
        $this->assertSame(hash('sha256', $this->token($link)), $link->token_hash);

        // Sharing again gives nothing new and sends nothing.
        app(Disclosure::class)->share($this->listing, $link->contact()->firstOrFail(), [$form2]);
        Notification::assertSentTimes(DocumentsShared::class, 1);
    }

    public function test_the_buyer_opens_with_a_code_downloads_a_stamped_copy_and_confirms_receipt(): void
    {
        $form2 = $this->document();
        $link = app(Disclosure::class)->share($this->listing, $this->buyer(), [$form2], null, $this->seller);
        $url = '/disclosure/'.$this->token($link);

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->component('disclosure/show')->where('verified', false)->has('documents', 0)->where('mobile', '••• ••• 678'));
        $share = DocumentShare::query()->sole();
        $this->get("{$url}/documents/{$share->id}")->assertForbidden();

        $this->post("{$url}/code")->assertSessionHas('status', 'We have emailed you a code.'); // no SMS set up in tests
        $this->post("{$url}/verify", ['code' => '000000'])->assertSessionHasErrors('code');
        $this->verified($link);
        $this->assertNotNull($link->refresh()->first_opened_at);

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('verified', true)->has('documents', 1)->where('to_acknowledge', 1));

        $copy = (string) $this->get("{$url}/documents/{$share->id}")->assertOk()->getContent();
        $original = app(Vault::class)->read($form2->current()->firstOrFail());
        $this->assertTrue(str_starts_with($copy, $original), 'The original bytes sit unchanged under the stamp.');
        $this->assertGreaterThan(strlen($original), strlen($copy));
        $this->assertCount(3, (new PdfReader($copy))->pages());
        $this->assertNotNull($share->refresh()->downloaded_at);

        $this->post("{$url}/acknowledge")->assertSessionHasErrors('confirm');
        $this->post("{$url}/acknowledge", ['confirm' => true])->assertSessionHas('status');
        $this->assertNotNull($share->refresh()->acknowledged_at);
        $this->assertTrue(AuditLog::query()->where('event', 'document.acknowledged')->exists());

        // The seller sees it, and downloads the disclosure record.
        $base = "/seller/listings/{$this->listing->public_id}/legal";
        $this->actingAs($this->seller)->get($base)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('buyers.0.name', 'Bea Buyer')
            ->where('buyers.0.shares.0.acknowledged_at', fn ($v) => $v !== null));
        $record = $this->actingAs($this->seller)->get("{$base}/links/{$link->id}/record.pdf")->assertOk();
        $this->assertSame('application/pdf', $record->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $record->getContent());

        // Stopping the link ends access; the record is kept.
        $this->actingAs($this->seller)->delete("{$base}/links/{$link->id}")->assertSessionHasNoErrors();
        $this->get($url)->assertNotFound();
        $this->assertSame(1, DocumentShare::query()->count());
    }

    public function test_a_new_version_goes_to_every_buyer_who_had_the_old_one(): void
    {
        $form2 = $this->document();
        $bea = app(Disclosure::class)->share($this->listing, $this->buyer(), [$form2]);
        app(Disclosure::class)->acknowledge($bea, '1.2.3.4', 'test');
        Notification::fake();

        $this->actingAs($this->seller)->post("/seller/listings/{$this->listing->public_id}/legal/documents", [
            'file' => UploadedFile::fake()->createWithContent('form2-fixed.pdf', (string) file_get_contents(base_path('tests/fixtures/pdf/classic.pdf'))),
            'kind' => 'form_2', 'document' => $form2->id,
        ])->assertSessionHas('status', 'New version saved and sent to 1 buyer to acknowledge again.');

        $shares = DocumentShare::query()->where('disclosure_link_id', $bea->id)->orderBy('id')->get();
        $this->assertCount(2, $shares);
        $this->assertNotNull($shares[0]->superseded_at);
        $this->assertNull($shares[1]->superseded_at);
        $this->assertNull($shares[1]->acknowledged_at);
        Notification::assertSentTimes(DocumentsShared::class, 1);
    }

    public function test_a_contract_can_go_to_a_queensland_buyer_only_after_they_confirm_the_form_2_and_certificates(): void
    {
        $buyer = $this->buyer();
        $disclosure = app(Disclosure::class);
        $this->assertSame(['qld_form_2', 'qld_certificates'], array_column($disclosure->missingFor($this->listing, $buyer), 'rule'));

        $checklist = app(ComplianceChecklist::class);
        $items = $checklist->sync($this->listing);
        $form2 = $this->document();
        $certs = $this->document('certificate', 'title search');
        $checklist->attach($items['qld_form_2'], $form2->current()->firstOrFail(), $this->seller);
        $checklist->attach($items['qld_certificates'], $certs->current()->firstOrFail(), $this->seller);
        $this->assertSame('not given to this buyer', $disclosure->missingFor($this->listing, $buyer)[0]['problem']);

        $link = $disclosure->share($this->listing, $buyer, [$form2, $certs]);
        $this->assertSame('not acknowledged by this buyer yet', $disclosure->missingFor($this->listing, $buyer)[0]['problem']);
        $disclosure->acknowledge($link, null, null);
        $this->assertSame([], $disclosure->missingFor($this->listing, $buyer));
    }

    public function test_documents_for_every_buyer_go_to_buyers_who_offer_or_ask(): void
    {
        $form2 = $this->document();
        $form2->update(['sharing' => 'buyers']);
        $this->document('building_report', 'private report'); // stays private

        app(Offers::class)->submit($this->listing, ['price' => 900000], ['name' => 'Ola Offer', 'email' => 'ola@buyer.test', 'phone' => '0400 111 222'], 'web', null, true);
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();
        $ola = DisclosureLink::query()->where('name', 'Ola Offer')->sole();
        $this->assertNotNull($ola->offer_id);
        $this->assertSame([$form2->id], DocumentShare::query()->where('disclosure_link_id', $ola->id)->pluck('document_id')->all());

        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $path = 'http://homes.soldly.test'.app(PublicListings::class)->path($this->listing);
        $this->get($path)->assertInertia(fn (AssertableInertia $page) => $page->where('listing.documents', ['Form 2 seller disclosure statement']));
        $this->post($path.'/enquiries', ['name' => 'Ask Ing', 'email' => 'ask@buyer.test', 'phone' => '0400 333 444', 'message' => 'Contract please', 'documents' => true])->assertSessionHasNoErrors();
        $this->assertTrue(DisclosureLink::query()->where('name', 'Ask Ing')->exists());

        // Someone asking without a mobile waits for the seller.
        $this->post($path.'/enquiries', ['name' => 'No Phone', 'email' => 'np@buyer.test', 'message' => 'Contract please', 'documents' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/legal")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.0.name', 'No Phone')
            ->where('requests.0.has_mobile', false)
            ->has('candidates', 3));
    }

    public function test_the_seller_shares_by_hand_and_switching_to_every_buyer_reaches_existing_links(): void
    {
        $form2 = $this->document();
        $report = $this->document('building_report', 'report');
        $buyer = $this->buyer();
        app(Offers::class)->submit($this->listing, ['price' => 900000], ['name' => 'Bea Buyer', 'email' => 'bea.buyer@buyer.test', 'phone' => '0412 345 678'], 'web', null, true);
        $contact = Contact::query()->withoutGlobalScopes()->where('email', 'bea.buyer@buyer.test')->firstOrFail();
        $base = "/seller/listings/{$this->listing->public_id}/legal";

        $this->actingAs($this->seller)->post("{$base}/share", ['contact_id' => $contact->id, 'documents' => [$form2->id]])->assertSessionHasNoErrors();
        $link = DisclosureLink::query()->sole();
        $this->actingAs($this->seller)->put("{$base}/documents/{$report->id}/sharing", ['sharing' => 'buyers'])->assertSessionHasNoErrors();
        $this->assertSame([$form2->id, $report->id], DocumentShare::query()->where('disclosure_link_id', $link->id)->orderBy('id')->pluck('document_id')->all());

        $this->actingAs($this->seller)->post("{$base}/links/{$link->id}/resend")->assertSessionHas('status');
        $this->assertNotNull($buyer->id);
        $this->actingAs(User::factory()->create())->post("{$base}/share", ['contact_id' => $contact->id, 'documents' => [$form2->id]])->assertForbidden();
    }
}
