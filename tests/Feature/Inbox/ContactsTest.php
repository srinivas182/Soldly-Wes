<?php

namespace Tests\Feature\Inbox;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Import\ContactImport;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Inbox\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ContactsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');
        Notification::fake();
        $this->agency = Agency::factory()->create();
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    private function owner(): array
    {
        return ['agency_id' => $this->agency->id, 'owner_user_id' => null];
    }

    private function csv(): string
    {
        return "\xEF\xBB\xBFFirst Name,Last Name,Email,Mobile Phone,Contact Type,Subscribed,Notes\n"
            ."Bea,Buyer,BEA@buyer.test,0412 345 678,Buyer,Yes,Wants 3 bedrooms\n"
            ."Vic,Vendor,vic@vendor.test,,Vendor,No,\n"
            ."Nobody,Here,,,Buyer,Yes,\n"
            ."Bea,Again,bea@buyer.test,,Buyer,No,Duplicate row\n"
            ."Old,Friend,old@friend.test,,Prospect,,\n";
    }

    public function test_phone_numbers_are_kept_in_one_format(): void
    {
        $this->assertSame('+61412345678', Phone::normalise('0412 345 678'));
        $this->assertSame('+61412345678', Phone::normalise('+61 412 345 678'));
        $this->assertSame('+61412345678', Phone::normalise('0061412345678'));
        $this->assertSame('+61298765432', Phone::normalise('(02) 9876 5432'));
        $this->assertSame('0412 345 678', Phone::display('+61412345678'));
        $this->assertNull(Phone::normalise('12'));
    }

    public function test_contacts_are_matched_by_email_or_mobile_within_their_owner(): void
    {
        $contacts = app(Contacts::class);
        $a = $contacts->match($this->owner(), 'Bea', 'Bea@Buyer.test', null);
        $b = $contacts->match($this->owner(), null, null, '0412345678');
        $c = $contacts->match($this->owner(), 'Bea Buyer', 'bea@buyer.test', '0412 345 678');
        $this->assertTrue($a->is($c));
        $this->assertFalse($a->is($b));
        $this->assertSame('+61412345678', $c->fresh()?->mobile);
        $other = $contacts->match(['agency_id' => Agency::factory()->create()->id, 'owner_user_id' => null], 'Bea', 'bea@buyer.test', null);
        $this->assertFalse($a->is($other));

        $contacts->merge($a->fresh() ?? $a, $b);
        $this->assertSame(1, Contacts::owned($this->owner())->count());
    }

    public function test_a_crm_export_imports_with_a_dry_run_merging_consent_and_undo(): void
    {
        $existing = Contact::query()->create([...$this->owner(), 'name' => 'Old Friend', 'email' => 'old@friend.test']);
        Conversation::query()->create([...$this->owner(), 'contact_id' => $existing->id, 'reply_token' => str_repeat('b', 24)]);

        $this->actingAs($this->principal)->post('/agency/contact-imports', ['file' => UploadedFile::fake()->createWithContent('rex-contacts.csv', $this->csv())])->assertSessionHasNoErrors();
        $import = ContactImport::query()->sole();
        $this->assertSame(['new' => 2, 'merge' => 2, 'skip' => 1, 'marketing' => 1], $import->preview['counts']);
        $this->assertSame('Mobile Phone', $import->columns['mobile']);
        $this->assertSame(1, Contact::query()->count()); // dry run: nothing changed

        $this->actingAs($this->principal)->post("/agency/contact-imports/{$import->id}/run")->assertSessionHas('status');
        $bea = Contact::query()->where('email', 'bea@buyer.test')->sole();
        $this->assertSame(['Bea Buyer', '+61412345678', 'buyer'], [$bea->name, $bea->mobile, $bea->kind]);
        $this->assertTrue($bea->canMarket());
        $this->assertSame('vendor', Contact::query()->where('email', 'vic@vendor.test')->sole()->kind);
        $this->assertFalse(Contact::query()->where('email', 'vic@vendor.test')->sole()->canMarket());
        $this->assertSame(['created' => 2, 'updated' => 1, 'skipped' => 1, 'consents' => 1], $import->fresh()?->summary);

        $this->actingAs($this->principal)->post("/agency/contact-imports/{$import->id}/undo")->assertSessionHas('status');
        $this->assertSame(['old@friend.test'], Contact::query()->pluck('email')->all());
    }

    public function test_column_matching_can_be_changed_before_importing(): void
    {
        $csv = "Who,Addr,Other\nBea Buyer,bea@buyer.test,0412345678\n";
        $this->actingAs($this->principal)->post('/agency/contact-imports', ['file' => UploadedFile::fake()->createWithContent('c.csv', $csv)])->assertSessionHasErrors('file');

        $csv = "Who,Email,Cell\nBea Buyer,bea@buyer.test,0412345678\n";
        $this->actingAs($this->principal)->post('/agency/contact-imports', ['file' => UploadedFile::fake()->createWithContent('c.csv', $csv)]);
        $import = ContactImport::query()->sole();
        $this->actingAs($this->principal)->put("/agency/contact-imports/{$import->id}/columns", ['columns' => ['name' => 'Who', 'email' => 'Email', 'mobile' => 'Cell']]);
        $this->actingAs($this->principal)->post("/agency/contact-imports/{$import->id}/run");
        $this->assertSame(['Bea Buyer', '+61412345678'], [Contact::query()->sole()->name, Contact::query()->sole()->mobile]);
    }

    public function test_the_contacts_pages_consent_export_and_permissions(): void
    {
        $c = Contact::query()->create([...$this->owner(), 'name' => 'Bea Buyer', 'email' => 'bea@buyer.test']);
        $this->actingAs($this->principal)->get('/agency/contacts?q=bea')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/contacts')->where('contacts.total', 1)
            ->where('contacts.data.0.added', fn ($v) => is_string($v))->has('kind_counts')); // Sprint 55.4
        $this->actingAs($this->principal)->get("/agency/contacts/{$c->id}")->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/contact')->where('contact.email', 'bea@buyer.test'));

        $this->actingAs($this->principal)->post("/agency/contacts/{$c->id}/consent", ['marketing' => true])->assertSessionHasErrors('confirm');
        $this->actingAs($this->principal)->post("/agency/contacts/{$c->id}/consent", ['marketing' => true, 'confirm' => 1]);
        $this->assertTrue($c->fresh()?->canMarket());
        $this->actingAs($this->principal)->post("/agency/contacts/{$c->id}/consent", ['marketing' => false]);
        $this->assertFalse($c->fresh()?->canMarket());
        $this->assertNotNull($c->fresh()?->opted_out_at);

        $csv = $this->actingAs($this->principal)->get('/agency/contacts/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Bea Buyer",bea@buyer.test', $csv);

        $theirs = Contact::query()->create(['agency_id' => Agency::factory()->create()->id, 'name' => 'X']);
        $this->actingAs($this->principal)->get("/agency/contacts/{$theirs->id}")->assertNotFound();
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agency/contacts')->assertForbidden();
    }
}
