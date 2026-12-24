<?php

namespace Tests\Feature\Forms;

use App\Enums\ReceiptKind;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;
use Tests\Support\ReadableMessages;
use Tests\Support\TripForm;

/**
 * The messages found unreadable in the manual test of 13. 12. speak the language of the form.
 */
class ReadableValidationMessagesTest extends DatabaseTestCase
{
    public function test_a_missing_institution_is_named_in_slovak(): void
    {
        $this->assertMessage($this->newTrip(['institution' => '']), 'institution', 'Pole inštitúcia je povinné.');
    }

    public function test_an_incomplete_event_link_says_how_to_write_it(): void
    {
        $this->assertMessage(
            $this->newTrip(['event_url' => 'www.konferencia.sk']),
            'event_url',
            'Odkaz na udalosť zadajte celý, napr. https://www.konferencia.sk.'
        );
    }

    public function test_a_missing_sofia_identifier_is_named_in_slovak(): void
    {
        $response = $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.confirm', BusinessTrip::factory()->create()), ['sofia_id' => '']);

        $this->assertMessage($response, 'sofia_id', 'Pole identifikátor SOFIA je povinné.');
    }

    public function test_a_receipt_of_a_wrong_type_is_called_a_receipt(): void
    {
        Storage::fake('uploads');
        $trip = BusinessTrip::factory()->confirmed()->create();

        $response = $this->actingAs($trip->user)->postJson(route('trip.receipts.store', $trip), [
            'kind' => ReceiptKind::OTHER->value, 'files' => [UploadedFile::fake()->create('program.exe', 5)],
        ]);

        $message = $response->json('errors')['files.0'][0];
        $this->assertStringStartsWith('Doklad musí byť súbor s koncovkou', $message);
        ReadableMessages::assertAll([$message]);
    }

    public function test_an_attachment_the_server_did_not_receive_is_reported_in_good_slovak(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'att');
        $lost = new UploadedFile($path, 'pozvanka.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $this->assertMessage($this->newTrip(['event_url' => null, 'upload_name' => $lost]), 'upload_name', 'Prílohu sa nepodarilo nahrať.');
    }

    private function newTrip(array $overrides): TestResponse
    {
        $traveller = User::factory()->employee()->create();

        return $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, $overrides));
    }

    private function assertMessage(TestResponse $response, string $field, string $expected): void
    {
        $response->assertSessionHasErrors([$field => $expected]);
        ReadableMessages::assertAll(session('errors')->all());
    }
}
