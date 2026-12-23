<?php

namespace Tests\Feature\Trips;

use App\Enums\ReceiptKind;
use App\Models\BusinessTrip;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;

/**
 * The main Apache rewrites http://localhost:8097 into the public address only in the links and forms of a page,
 * not in data-* attributes and JSON (December 2026: receipts and attachments could not be uploaded, the browser
 * sent them to its own localhost). Addresses that JavaScript reads therefore start with the public address.
 */
class UploadsBehindProxyTest extends DatabaseTestCase
{
    private const PUBLIC_URL = 'https://kempelen.example.org/cesty';

    private BusinessTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cesty.public_url' => self::PUBLIC_URL]);
        Storage::fake('uploads');
        $this->trip = BusinessTrip::factory()->confirmed()->create();
        $this->actingAs($this->trip->user);
    }

    public function test_the_trip_page_gives_javascript_only_public_addresses(): void
    {
        $this->uploadReceipt();

        $page = $this->get(route('trip.edit', $this->trip))->assertOk()->getContent();

        $tripUrl = self::PUBLIC_URL."/trips/{$this->trip->id}";
        $this->assertStringContainsString('data-upload-url="'.$tripUrl.'/receipts"', $page);
        $this->assertStringContainsString('data-attachment-url="'.$tripUrl.'/attachment"', $page);
        $this->assertStringContainsString('data-delete-url="'.$tripUrl.'/receipts/', $page);
        $this->assertDoesNotMatchRegularExpression('~\sdata-[\w-]+="'.preg_quote(url('/'), '~').'~', $page);
    }

    public function test_the_answer_to_an_uploaded_receipt_has_public_addresses(): void
    {
        $receipt = $this->uploadReceipt()->json('receipts.0');

        $this->assertStringStartsWith(self::PUBLIC_URL.'/', $receipt['url']);
        $this->assertStringStartsWith(self::PUBLIC_URL.'/', $receipt['deleteUrl']);
    }

    public function test_the_answer_to_an_uploaded_attachment_has_a_public_address(): void
    {
        $this->put(route('trip.attachment.replace', $this->trip), ['upload_name' => $this->pdf()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('url', self::PUBLIC_URL."/trips/{$this->trip->id}/attachment");
    }

    private function uploadReceipt(): TestResponse
    {
        return $this->postJson(route('trip.receipts.store', $this->trip), [
            'kind' => ReceiptKind::PARTICIPATION->value,
            'files' => [$this->pdf()],
        ])->assertCreated();
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->create('doklad.pdf', 12, 'application/pdf');
    }
}
