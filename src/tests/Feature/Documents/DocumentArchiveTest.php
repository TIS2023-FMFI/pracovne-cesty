<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\IssuedDocument;
use App\Models\User;
use App\Support\DocumentSettings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\DatabaseTestCase;

/** Every official document made for a trip stays with it exactly as it was (2B.6). Uses the Word one, which needs no TeX. */
class DocumentArchiveTest extends DatabaseTestCase
{
    private BusinessTrip $trip;

    private User $secretariat;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');

        $this->trip = BusinessTrip::factory()->confirmed()->create([
            'sofia_id' => '2026/0457', 'conference_fee_id' => ConferenceFee::factory()->create(['organiser_name' => 'ACM']),
        ]);
        $this->secretariat = User::factory()->secretariat()->create(['first_name' => 'Sára', 'last_name' => 'Vzorná']);
    }

    public function test_a_made_document_is_kept_with_who_and_when_and_its_download_starts(): void
    {
        $this->actingAs($this->secretariat)->followingRedirects()->post(...$this->controlSheet())
            ->assertOk()
            ->assertSeeInOrder(['Kontrolný list', 'Sára Vzorná', 'sťahuje sa', 'window.location.assign']);

        $document = IssuedDocument::sole();
        $this->assertSame(DocumentType::CONTROL_SHEET, $document->document_type);
        $this->assertTrue($document->issuer->is($this->secretariat));
        Storage::disk('uploads')->assertExists($document->stored_path);
        $this->assertStringStartsWith('2026-0457_', $document->file_name);
    }

    public function test_a_later_change_of_the_trip_leaves_the_made_document_as_it_was(): void
    {
        $this->actingAs($this->secretariat)->post(...$this->controlSheet());
        $first = IssuedDocument::sole();
        $bytes = Storage::disk('uploads')->get($first->stored_path);

        $this->trip->conferenceFee->update(['organiser_name' => 'IEEE']);
        $this->post(...$this->controlSheet());

        $this->assertSame(2, IssuedDocument::count());
        $download = $this->get(route('trip.documents.download', [$this->trip, $first]))->assertOk();
        $this->assertSame($bytes, File::get($download->baseResponse->getFile()->getPathname()));
    }

    public function test_the_management_downloads_what_was_made_and_makes_nothing(): void
    {
        $this->actingAs($this->secretariat)->post(...$this->controlSheet());
        $this->actingAs(User::factory()->management()->create());

        $this->get(route('trip.edit', $this->trip))->assertSee('Vytvorený dokument')->assertDontSee('Vytvoriť: ');
        $this->get(route('trip.documents.download', [$this->trip, IssuedDocument::sole()]))->assertOk();
        $this->post(...$this->controlSheet())->assertForbidden();
    }

    public function test_a_document_is_reached_only_through_its_own_trip(): void
    {
        $this->actingAs($this->secretariat)->post(...$this->controlSheet());
        $other = BusinessTrip::factory()->create();

        $this->actingAs($other->user)->get(route('trip.documents.download', [$other, IssuedDocument::sole()]))->assertNotFound();
        $this->get(route('trip.documents.download', [$this->trip, IssuedDocument::sole()]))->assertForbidden();
    }

    public function test_a_document_that_cannot_be_recorded_leaves_no_file_and_says_so(): void
    {
        IssuedDocument::creating(static fn () => throw new RuntimeException('No record.'));

        $this->actingAs($this->secretariat)->post(...$this->controlSheet())
            ->assertRedirect(route('trip.edit', $this->trip).'#dokumenty')
            ->assertSessionHas('warning');

        $this->assertSame([], Storage::disk('uploads')->allFiles());
    }

    public function test_a_trip_not_confirmed_yet_gets_no_document(): void
    {
        $new = BusinessTrip::factory()->create(['conference_fee_id' => ConferenceFee::factory()]);

        $this->actingAs($new->user)
            ->post(route('trip.documents.issue', $new), ['fileType' => DocumentType::CONTROL_SHEET->value])
            ->assertForbidden();

        $this->assertSame(0, IssuedDocument::count());
    }

    public function test_a_lost_file_is_not_found(): void
    {
        $this->actingAs($this->secretariat)->post(...$this->controlSheet());
        Storage::disk('uploads')->delete(IssuedDocument::sole()->stored_path);

        $this->get(route('trip.documents.download', [$this->trip, IssuedDocument::sole()]))->assertNotFound();
    }

    public function test_the_trip_form_is_never_kept(): void
    {
        $this->actingAs($this->secretariat)
            ->post(route('trip.documents.issue', $this->trip), ['fileType' => DocumentType::TRIP_FORM->value])
            ->assertNotFound();
    }

    public function test_the_page_offers_exactly_the_documents_the_trip_has(): void
    {
        $settings = DocumentSettings::current();

        $this->assertSame([DocumentType::CONTROL_SHEET, DocumentType::PAYMENT_ORDER], DocumentType::offeredFor($this->trip, $settings));
        $this->assertSame([], DocumentType::offeredFor(BusinessTrip::factory()->foreign()->create(), $settings));
        $this->assertSame([DocumentType::FOREIGN_TRIP_AFFIDAVIT, DocumentType::FOREIGN_REPORT],
            DocumentType::offeredFor(BusinessTrip::factory()->foreign()->completed()->create(), $settings));
    }

    /** @return array{string, array<string, int>} */
    private function controlSheet(): array
    {
        return [route('trip.documents.issue', $this->trip), ['fileType' => DocumentType::CONTROL_SHEET->value]];
    }
}
