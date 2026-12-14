<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Move\Import\ImportTemplate;
use App\Domain\Agency\Move\Import\MoveImport;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactActivity;
use App\Domain\Contact\Workspace\CallList;
use App\Domain\Contact\Workspace\ContactTimeline;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Import\ListingImport;
use App\Domain\Listing\Models\Listing;
use App\Domain\Performance\LeadBriefs;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use ZipArchive;

/** Sprint 34.2: "Bring your data" from any system, with accuracy first. */
class MoveImportTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'imports.verified_vendors' => ['rex']]);
        Storage::fake('local');
        Storage::fake(config('filesystems.media_disk', 'public'));
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        Http::fake(['*' => Http::response('', 404)]);
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        $this->app->instance(AiClient::class, new NoAiClient);
        $this->agency = Agency::factory()->create(['name' => 'Bay Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Bay', 'slug' => 'bay']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent', 'email' => 'sam@bay.com.au']);
    }

    private function contactsCsv(): string
    {
        return "First Name,Last Name,Email,Mobile,Marketing,Buyer budget\n"
            ."Jane,Citizen,jane@example.com,0412 345 678,Yes,$650k\n"
            ."Tom,Jones,tom@example.com,0413 000 111,No,\n"
            ."No,Contact,,,,\n";
    }

    private function upload(string $vendor, array $files): MoveImport
    {
        $this->actingAs($this->principal)->post('/agency/move/import', ['vendor' => $vendor, 'files' => $files])->assertRedirect('/agency/move/import');

        return MoveImport::query()->latest('id')->firstOrFail();
    }

    private function csv(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function zip(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'z');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return UploadedFile::fake()->createWithContent('export.zip', (string) file_get_contents($path));
    }

    private function xlsx(array $rows): UploadedFile
    {
        $strings = [];
        $sheet = '';
        foreach ($rows as $r => $row) {
            $sheet .= '<row r="'.($r + 1).'">';
            foreach ($row as $c => $value) {
                $ref = chr(65 + $c).($r + 1);
                if (is_int($value)) {
                    $sheet .= '<c r="'.$ref.'"><v>'.$value.'</v></c>';
                } else {
                    $strings[] = $value;
                    $sheet .= '<c r="'.$ref.'" t="s"><v>'.(count($strings) - 1).'</v></c>';
                }
            }
            $sheet .= '</row>';
        }
        $path = tempnam(sys_get_temp_dir(), 'x');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook/>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst>'.implode('', array_map(fn ($s) => '<si><t>'.htmlspecialchars($s).'</t></si>', $strings)).'</sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet><sheetData>'.$sheet.'</sheetData></worksheet>');
        $zip->close();

        return UploadedFile::fake()->createWithContent('contacts.xlsx', (string) file_get_contents($path));
    }

    public function test_a_clean_export_from_a_checked_system_comes_in_and_is_verified_exactly(): void
    {
        $import = $this->upload('rex', [$this->csv('contacts.csv', $this->contactsCsv())]);

        $this->assertSame('contacts', $import->files[0]['kind']);
        $this->assertSame('certain', $import->files[0]['status']['Email']);
        $this->assertSame('kept', $import->files[0]['status']['Buyer budget']);
        $this->assertTrue($import->preview['ready']);
        $contacts = $import->preview['contacts'];
        $this->assertSame(3, $contacts['rows']);
        $this->assertSame($contacts['rows'], $contacts['new'] + $contacts['merge'] + $contacts['skip']); // every row accounted for
        $this->assertSame(1, $contacts['skip']);

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start")->assertRedirect();
        $import->refresh();
        $this->assertSame('done', $import->status);

        $jane = Contact::query()->where('email', 'jane@example.com')->firstOrFail();
        $this->assertSame('Jane Citizen', $jane->name);
        $this->assertSame('+61412345678', $jane->mobile);
        $this->assertStringContainsString('Buyer budget: $650k', (string) $jane->notes); // nothing dropped
        $this->assertSame($this->agency->id, $jane->agency_id);

        $verified = $import->summary['verified'];
        $this->assertSame(2, $verified['contacts']['checked']);
        $this->assertSame(2, $verified['contacts']['matched']);
        $this->assertSame([], $verified['contacts']['differences']);

        $leftOut = $this->actingAs($this->principal)->get("/agency/move/import/{$import->id}/left-out.csv")->streamedContent();
        $this->assertStringContainsString('No Contact', $leftOut);
        $this->assertStringContainsString('No email or mobile', $leftOut);
    }

    public function test_nothing_comes_in_from_an_unchecked_system_until_the_agency_confirms(): void
    {
        $import = $this->upload('eagle', [$this->csv('contacts.csv', $this->contactsCsv())]);

        $this->assertSame('confirm', $import->files[0]['status']['Email']);
        $this->assertFalse($import->preview['ready']);
        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start")->assertSessionHasErrors('import');
        $this->assertSame(0, Contact::query()->count());

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/files/0/confirm")->assertRedirect();
        $import->refresh();
        $this->assertTrue($import->preview['ready']);
        $this->assertSame('email', ImportTemplate::query()->where('vendor', 'eagle')->where('header', 'email')->value('field')); // learned from the agency's confirmation
    }

    public function test_a_column_whose_values_disagree_with_its_name_must_be_confirmed_and_nothing_is_lost(): void
    {
        $rows = "Name,Email,Mobile\n";
        for ($i = 1; $i <= 9; $i++) {
            $rows .= "Person {$i},p{$i}@example.com,04120000{$i}0\n";
        }
        $rows .= "Landline Lee,lee@example.com,(03) 5222 1234\n";
        $rows .= "Typo Tim,tim@example,0412999888\n";
        $import = $this->upload('rex', [$this->csv('contacts.csv', $rows)]);

        $this->assertSame('confirm', $import->files[0]['status']['Mobile']);
        $this->assertSame('confirm', $import->files[0]['status']['Email']);
        $this->assertFalse($import->preview['ready']);

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/files/0/confirm");
        $import->refresh();
        $changes = collect($import->preview['contacts']['changes']);
        $this->assertTrue($changes->contains(fn ($c) => $c['column'] === 'Mobile' && str_contains($c['change'], 'other phone')));
        $this->assertTrue($changes->contains(fn ($c) => $c['column'] === 'Email' && str_contains($c['change'], 'kept in the notes')));

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start");
        $lee = Contact::query()->where('email', 'lee@example.com')->firstOrFail();
        $this->assertNull($lee->mobile);
        $this->assertSame('+61352221234', $lee->phone);
        $tim = Contact::query()->where('mobile', '+61412999888')->firstOrFail();
        $this->assertStringContainsString('Email as written: tim@example', (string) $tim->notes);
    }

    public function test_dates_that_could_be_read_two_ways_are_asked_about(): void
    {
        $import = $this->upload('rex', [$this->csv('contacts.csv', "Email,Date added\na@example.com,03/02/2024\nb@example.com,04/05/2024\n")]);
        $this->assertNull($import->files[0]['date_order']);
        $this->assertFalse($import->preview['ready']);

        $this->actingAs($this->principal)->put("/agency/move/import/{$import->id}/files/0/dates", ['order' => 'mdy']);
        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start");
        $this->assertSame('2024-03-02', Contact::query()->where('email', 'a@example.com')->firstOrFail()->first_contact_at?->timezone('Australia/Sydney')->toDateString()); // stored as midnight in Australia

        $clear = $this->upload('rex', [$this->csv('contacts.csv', "Email,Date added\nc@example.com,25/12/2023\nd@example.com,04/05/2024\n")]);
        $this->assertSame('dmy', $clear->files[0]['date_order']); // 25 can only be a day
    }

    public function test_one_zip_with_contacts_listings_and_notes_comes_in_together_and_undoes_together(): void
    {
        $listings = "Listing ID,Status,Address,Property Type,Price,Beds,Baths,Cars,Sold Price,Sold Date,Agent,Agent Email\n"
            ."L1,Active,12 Smith St Ocean Grove VIC 3226,House,850000,4,2,2,,,Sam Agent,sam@bay.com.au\n"
            ."L2,Sold,3/7 Beach Rd Torquay VIC 3228,Unit,,2,1,1,610000,14/03/2024,Sam Agent,sam@bay.com.au\n"
            ."L3,Withdrawn,9 Hill Ct Geelong VIC 3220,House,700000,3,1,1,,,,\n";
        $notes = "Contact Email,Date,Note,Type\njane@example.com,15/06/2024,Wants a 3 bed near the beach,Call\nnobody@example.com,16/06/2024,Unknown person,Note\n";
        $import = $this->upload('rex', [$this->zip(['Export/contacts.csv' => $this->contactsCsv(), 'listings.csv' => $listings, 'activity-notes.csv' => $notes, '__MACOSX/._x' => 'junk'])]);

        $this->assertSame(['contacts', 'listings', 'notes'], array_column($import->files, 'kind'));
        $preview = $import->preview;
        $this->assertTrue($preview['ready'], json_encode($preview['check']) ?: '');
        $this->assertSame(['rows' => 3, 'current' => 1, 'history' => 1, 'skip' => 1], array_intersect_key($preview['listings'], array_flip(['rows', 'current', 'history', 'skip'])));
        $this->assertSame(1, $preview['notes']['matched']);
        $this->assertSame(1, $preview['notes']['unmatched']); // never attached to a guess

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start");
        $import->refresh();
        $this->assertSame('done', $import->status);

        $draft = Listing::acrossAgencies()->where('agency_id', $this->agency->id)->where('reaxml_unique_id', 'L1')->firstOrFail();
        $this->assertSame(ListingStatus::Draft, $draft->status);
        $this->assertSame('Ocean Grove', $draft->suburb_name);
        $this->assertSame(850000, $draft->price_min);
        $this->assertSame(4, $draft->bedrooms);
        $sold = Listing::acrossAgencies()->where('agency_id', $this->agency->id)->where('reaxml_unique_id', 'L2')->firstOrFail();
        $this->assertSame(ListingStatus::Sold, $sold->status);
        $this->assertSame(610000, $sold->sold_price);
        $this->assertSame('7', $sold->street_number);
        $this->assertSame('3', $sold->unit_number);

        $note = ContactActivity::query()->where('move_import_id', $import->id)->sole();
        $this->assertSame('call', $note->kind);
        $this->assertSame('2024-06-15', $note->happened_at->timezone('Australia/Sydney')->toDateString());
        $this->assertSame(Contact::query()->where('email', 'jane@example.com')->value('id'), $note->contact_id);

        $verified = $import->summary['verified'];
        $this->assertSame(2, $verified['listings']['checked']);
        $this->assertSame(2, $verified['listings']['matched'], json_encode($verified['listings']['differences']) ?: '');
        $this->assertSame(['expected' => 1, 'found' => 1], $verified['notes']);

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/undo")->assertRedirect();
        $this->assertSame(0, Contact::query()->count());
        $this->assertSame(0, ContactActivity::query()->count());
        $this->assertSame(0, Listing::acrossAgencies()->where('agency_id', $this->agency->id)->count());
    }

    public function test_running_the_same_export_again_updates_rather_than_duplicates(): void
    {
        foreach ([1, 2] as $run) {
            $import = $this->upload('rex', [$this->csv('contacts.csv', $this->contactsCsv())]);
            $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start");
        }
        $this->assertSame(2, Contact::query()->count());
    }

    public function test_excel_and_contact_cards_are_read(): void
    {
        $import = $this->upload('rex', [
            $this->xlsx([['Name', 'Email', 'Mobile'], ['Excel Ed', 'ed@example.com', '0412111222']]),
            $this->csv('phone.vcf', "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Card Cara\r\nEMAIL:cara@example.com\r\nTEL;TYPE=CELL:0412 333 444\r\nEND:VCARD\r\n"),
        ]);
        $this->assertSame(['xlsx', 'vcard'], array_column($import->files, 'format'));
        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start");
        $this->assertSame('Excel Ed', Contact::query()->where('email', 'ed@example.com')->value('name'));
        $this->assertSame('+61412333444', Contact::query()->where('email', 'cara@example.com')->value('mobile'));
    }

    public function test_files_we_cannot_use_are_named_and_must_be_left_out_on_purpose(): void
    {
        $import = $this->upload('rex', [
            $this->csv('contacts.csv', $this->contactsCsv()),
            $this->csv('old.xls', "\xD0\xCF\x11\xE0binary"),
            $this->zip(['inner.zip' => 'PK'.chr(3).chr(4).'x', '../../etc/evil.csv' => "Email,Name\nx@example.com,Evil\n"]),
        ]);
        $names = array_column($import->files, 'name');
        $this->assertContains('evil.csv', $names); // the path inside the ZIP is never used
        $problems = array_filter($import->files, fn ($f) => $f['problem'] !== null);
        $this->assertCount(2, $problems);
        $this->assertFalse($import->preview['ready']);

        foreach (array_keys($problems) as $index) {
            $this->actingAs($this->principal)->put("/agency/move/import/{$import->id}/files/{$index}/kind", ['kind' => 'skip'])->assertRedirect();
        }
        $this->assertTrue($import->refresh()->preview['ready']);
    }

    public function test_claude_only_suggests_from_column_names_and_hints_and_the_agency_confirms(): void
    {
        $fake = (new FakeAiClient)->push('{"Cell No": "mobile"}');
        $this->app->instance(AiClient::class, $fake);
        $import = $this->upload('rex', [$this->csv('contacts.csv', "Email,Cell No\nsecret@example.com,0412 555 666\n")]);

        $this->assertSame('mobile', $import->files[0]['map']['Cell No']);
        $this->assertSame('confirm', $import->files[0]['status']['Cell No']);
        $this->assertFalse($import->preview['ready']);
        $sent = json_encode($fake->calls) ?: '';
        $this->assertStringContainsString('Cell No', $sent);
        $this->assertStringNotContainsString('0412', $sent);
        $this->assertStringNotContainsString('secret@example.com', $sent);
    }

    public function test_the_agency_can_correct_a_column_and_the_system_learns_it(): void
    {
        $import = $this->upload('rex', [$this->csv('contacts.csv', "Email,Ph\na@example.com,0412 000 001\n")]);
        $this->assertSame('kept', $import->files[0]['status']['Ph']);

        $this->actingAs($this->principal)->put("/agency/move/import/{$import->id}/files/0/columns", ['map' => ['Ph' => 'mobile']])->assertRedirect();
        $this->assertSame('mobile', ImportTemplate::query()->where('vendor', 'rex')->where('header', 'ph')->value('field'));

        $next = $this->upload('rex', [$this->csv('contacts.csv', "Email,Ph\nb@example.com,0412 000 002\n")]);
        $this->assertSame('mobile', $next->files[0]['map']['Ph']);
        $this->assertSame('certain', $next->files[0]['status']['Ph']);
    }

    public function test_the_page_shows_the_three_screens_and_another_agency_cannot_reach_an_import(): void
    {
        $import = $this->upload('rex', [$this->csv('contacts.csv', $this->contactsCsv())]);
        $this->actingAs($this->principal)->get('/agency/move/import')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/move-import')
                ->has('vendors', 6)->where('import.id', $import->id)->where('import.preview.ready', true));

        $other = Agency::factory()->create();
        $stranger = User::factory()->memberOf($other, AgencyRole::Principal)->create();
        $this->actingAs($stranger)->post("/agency/move/import/{$import->id}/start")->assertNotFound();
        $this->actingAs($stranger)->get("/agency/move/import/{$import->id}/left-out.csv")->assertNotFound();
        $this->actingAs($this->agent)->get('/agency/move/import')->assertForbidden();
    }

    public function test_addresses_we_cannot_split_for_certain_are_checked_and_unreadable_ones_are_listed(): void
    {
        $listings = "ID,Address,Beds,Price\nA1,12 Grove Rd Ocean Grove VIC 3226,3,900000\nA2,no address here,2,500000\n";
        $import = $this->upload('rex', [$this->csv('listings.csv', $listings)]);

        $check = collect($import->preview['check'])->firstWhere('type', 'addresses');
        $this->assertNotNull($check); // "Grove Rd" + "Ocean Grove", or "Grove" + "Rd Ocean Grove"? We ask.
        $this->assertSame(2, $import->preview['listings']['rows']);
        $this->assertSame(1, $import->preview['listings']['skip']);
        $this->assertFalse($import->preview['ready']);

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/files/0/confirm");
        $this->assertTrue($import->refresh()->preview['ready']);
        $this->assertStringContainsString('no address here', $this->actingAs($this->principal)->get("/agency/move/import/{$import->id}/left-out.csv")->streamedContent());
    }

    public function test_an_unclear_marketing_answer_never_becomes_consent(): void
    {
        $import = $this->upload('rex', [$this->csv('contacts.csv', "Email,Marketing\na@example.com,Pending\nb@example.com,Yes\n")]);
        $this->assertSame('confirm', $import->files[0]['status']['Marketing']);
        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/files/0/confirm");
        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start");

        $a = Contact::query()->where('email', 'a@example.com')->firstOrFail();
        $this->assertFalse($a->consents()->where('purpose', 'marketing')->exists());
        $this->assertStringContainsString('Marketing as written: Pending', (string) $a->notes);
        $this->assertTrue(Contact::query()->where('email', 'b@example.com')->firstOrFail()->consents()->where('purpose', 'marketing')->exists());
    }

    public function test_a_failed_import_is_all_or_nothing(): void
    {
        $import = $this->upload('rex', [$this->csv('contacts.csv', $this->contactsCsv()), $this->csv('listings.csv', "ID,Address,Beds\nB1,\"4 Main St, Torquay VIC 3228\",3\n")]);
        $this->assertTrue($import->preview['ready'], json_encode($import->preview['check']) ?: '');
        Storage::disk('local')->delete((string) ListingImport::query()->findOrFail($import->listing_import_id)->file_path); // the listings step will fail

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start");
        $this->assertSame('failed', $import->refresh()->status);
        $this->assertSame(0, Contact::query()->count()); // the contacts that came in first were taken back out
    }

    public function test_rows_that_do_not_line_up_with_the_columns_are_never_read_shifted(): void
    {
        $import = $this->upload('rex', [$this->csv('contacts.csv', "Name,Email,Mobile\nGood Gail,gail@example.com,0412000111\nShifted, Sid,sid@example.com,0412000222\n")]);
        $shape = collect($import->preview['check'])->firstWhere('type', 'shape');
        $this->assertNotNull($shape);
        $this->assertStringContainsString('row 3', $shape['message']);
        $this->assertFalse($import->preview['ready']);

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/files/0/confirm"); // leave those rows out
        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start");
        $this->assertSame(['gail@example.com'], Contact::query()->pluck('email')->all());
        $this->assertStringContainsString('contacts.csv,3,"Whole row"', $this->actingAs($this->principal)->get("/agency/move/import/{$import->id}/left-out.csv")->streamedContent());
    }

    public function test_open_home_and_enquiry_history_goes_on_timelines_silently_and_links_only_exact_homes(): void
    {
        $existing = Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->agent->id,
            'unit_number' => null, 'street_number' => '12', 'street_name' => 'Bay Road', 'suburb_name' => 'Ocean Grove', 'state' => 'VIC', 'postcode' => '3226']);
        $other = Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->agent->id, 'street_number' => '5', 'street_name' => 'Hill Court', 'suburb_name' => 'Geelong']);
        $third = Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->agent->id, 'street_number' => '9', 'street_name' => 'Surf Parade', 'suburb_name' => 'Torquay']);
        $d = fn (int $days) => now('Australia/Sydney')->subDays($days)->format('d/m/Y');
        $openHomes = "Attendee,Email,Mobile,Property,Date,Interest,Comments\n"
            ."Jane Citizen,jane@example.com,,\"12 Bay Rd, Ocean Grove VIC 3226\",{$d(20)},Hot,Loved the kitchen\n"
            ."Jane Citizen,jane@example.com,,5 Hill Ct Geelong,{$d(15)},warm,\n"
            ."New Ned,,0412 777 888,\"40 Nowhere St, Lorne VIC 3232\",{$d(25)},cold,\n"
            ."Dateless Dan,dan@example.com,,\"12 Bay Rd, Ocean Grove VIC 3226\",,hot,\n";
        $enquiries = "Name,Email,Property,Date,Message,Source\n"
            ."Jane Citizen,jane@example.com,9 Surf Pde Torquay,{$d(10)},Is it still available?,realestate.com.au\n";
        $import = $this->upload('rex', [
            $this->csv('contacts.csv', $this->contactsCsv()),
            $this->csv('open-homes.csv', $openHomes),
            $this->csv('enquiries.csv', $enquiries),
        ]);

        $this->assertSame(['contacts', 'open_homes', 'enquiries'], array_column($import->files, 'kind'));
        foreach ($import->files as $i => $file) {
            if ($file['date_order'] === null) { // a date like 4/12 could be read two ways: the agency answers
                $this->actingAs($this->principal)->put("/agency/move/import/{$import->id}/files/{$i}/dates", ['order' => 'dmy']);
            }
        }
        $import->refresh();
        $this->assertTrue($import->preview['ready'], json_encode($import->preview['check']) ?: '');
        $history = $import->preview['history'];
        $this->assertSame(['rows' => 4, 'matched' => 3, 'unmatched' => 1, 'linked' => 2], array_intersect_key($history['open_homes'], array_flip(['rows', 'matched', 'unmatched', 'linked'])));
        $this->assertSame(2, $history['new_people']); // Ned and Dan aren't contacts yet

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/start");
        $import->refresh();
        $this->assertSame(['open_homes' => 3, 'enquiries' => 1, 'linked' => 3], $import->summary['history']);

        $jane = Contact::query()->where('email', 'jane@example.com')->firstOrFail();
        $visits = ContactActivity::query()->where('contact_id', $jane->id)->where('kind', 'open_home')->orderBy('happened_at')->get();
        $this->assertSame([$existing->id, $other->id], $visits->pluck('listing_id')->all());
        $this->assertStringContainsString('Interest: hot', (string) $visits->first()?->body);
        $this->assertSame($third->id, ContactActivity::query()->where('contact_id', $jane->id)->where('kind', 'enquiry')->value('listing_id'));

        $ned = Contact::query()->where('mobile', '+61412777888')->firstOrFail();
        $this->assertNull(ContactActivity::query()->where('contact_id', $ned->id)->value('listing_id')); // not a listing: kept, unlinked
        $this->assertFalse($ned->consents()->where('purpose', 'marketing')->exists());
        $this->assertSame(0, ContactActivity::query()->whereHas('contact', fn ($q) => $q->where('email', 'dan@example.com'))->count());
        $this->assertStringContainsString('No date we can read', $this->actingAs($this->principal)->get("/agency/move/import/{$import->id}/left-out.csv")->streamedContent());

        // Silent: no conversations, nothing sent.
        $this->assertSame(0, DB::table('conversations')->count());
        Notification::assertNothingSent();
        $this->assertSame(['expected' => 4, 'found' => 4], $import->summary['verified']['notes']);

        // Used: timeline, call list, lead brief, and the listing's interest page (not the seller's).
        $timeline = app(ContactTimeline::class)->for($jane, 'agency');
        $this->assertStringContainsString('Came to an open home (from your old system)', json_encode($timeline) ?: '');
        $calls = app(CallList::class)->for($this->agent, $this->agency);
        $this->assertStringContainsString('Looked at 3 homes this month', json_encode($calls) ?: '');
        $this->actingAs($this->agent)->get("/agent/listings/{$existing->public_id}/inspection-report")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('pastInterest', 1)->where('pastInterest.0.who', 'Jane Citizen'));

        $this->actingAs($this->principal)->post("/agency/move/import/{$import->id}/undo");
        $this->assertSame(0, ContactActivity::query()->count());
    }

    public function test_the_lead_brief_mentions_history_from_the_old_system(): void
    {
        $listing = Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->agent->id, 'street_number' => '12', 'street_name' => 'Bay Road', 'suburb_name' => 'Ocean Grove']);
        $contact = Contact::query()->forceCreate(['agency_id' => $this->agency->id, 'name' => 'Jane Citizen', 'email' => 'jane@example.com', 'agent_id' => $this->agent->id]);
        foreach (['2026-03-07', '2026-03-14'] as $day) {
            ContactActivity::query()->forceCreate(['agency_id' => $this->agency->id, 'contact_id' => $contact->id, 'kind' => 'open_home', 'body' => 'Came to the open home at 12 Bay Rd.', 'happened_at' => $day.' 10:00:00', 'listing_id' => $listing->id]);
        }
        $deal = PipelineDeal::query()->withoutGlobalScopes()->forceCreate(['agency_id' => $this->agency->id, 'agent_id' => $this->agent->id, 'contact_id' => $contact->id, 'stage' => 'lead', 'name' => 'Jane Citizen', 'source' => 'manual', 'address' => '1 Elm St', 'stage_changed_at' => now()]);
        $facts = app(LeadBriefs::class)->facts('deal', $deal->id);
        $this->assertSame(['Came to 2 open homes at 12 Bay Road, Ocean Grove (Mar 2026)'], $facts['facts']['earlier, from the agency\'s old system'] ?? null);
    }
}
