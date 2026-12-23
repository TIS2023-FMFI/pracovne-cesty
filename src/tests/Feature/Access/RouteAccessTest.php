<?php

namespace Tests\Feature\Access;

use App\Enums\Codebook;
use App\Enums\DocumentType;
use App\Enums\ReceiptKind;
use App\Models\BusinessTrip;
use App\Models\IssuedDocument;
use App\Models\Transport;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * Who reaches which page and action: every protected route against every kind of account. Only the door is
 * checked; what happens behind it (a validation error, a missing file) belongs to the tests of the feature.
 */
class RouteAccessTest extends DatabaseTestCase
{
    private const EVERYBODY = ['owner', 'stranger', 'secretariat', 'admin', 'management'];

    private const PROCESSING_TRIPS = ['secretariat', 'admin'];

    /** Every protected route and the accounts it lets in; a guest is let in nowhere. */
    private const ALLOWED = [
        // route name => [method, accounts let in]
        'trip.index' => ['get', self::EVERYBODY],
        'trip.create' => ['get', self::EVERYBODY],
        'trip.store' => ['post', self::EVERYBODY],
        'trip.edit' => ['get', ['owner', 'secretariat', 'admin', 'management']],
        'trip.update' => ['put', ['owner', 'secretariat', 'admin']],
        'trip.add-comment' => ['put', ['owner', 'secretariat', 'admin']],
        'trip.form' => ['get', ['owner', 'secretariat', 'admin', 'management']],
        'trip.documents.issue' => ['post', ['owner', 'secretariat', 'admin']],
        'trip.documents.download' => ['get', ['owner', 'secretariat', 'admin', 'management']],
        'trip.attachment' => ['get', ['owner', 'secretariat', 'admin', 'management']],
        'trip.attachment.replace' => ['put', ['owner', 'secretariat', 'admin']],
        'trip.receipts.store' => ['post', ['owner', 'secretariat', 'admin']],
        'trip.receipts' => ['get', ['owner', 'secretariat', 'admin', 'management']],
        'trip.receipt' => ['get', ['owner', 'secretariat', 'admin', 'management']],
        'trip.receipt.delete' => ['delete', ['owner', 'secretariat', 'admin']],
        'trip.request-cancel' => ['put', ['owner']],
        'trip.cancel' => ['put', self::PROCESSING_TRIPS],
        'trip.confirm' => ['put', self::PROCESSING_TRIPS],
        'trip.close' => ['put', self::PROCESSING_TRIPS],
        'user.invite' => ['post', self::PROCESSING_TRIPS],
        'people.index' => ['get', self::PROCESSING_TRIPS],
        'people.edit' => ['get', self::PROCESSING_TRIPS],
        'people.update' => ['put', self::PROCESSING_TRIPS],
        'people.activate' => ['put', self::PROCESSING_TRIPS],
        'people.deactivate' => ['put', self::PROCESSING_TRIPS],
        'people.roles' => ['put', ['admin']],
        'profile.edit' => ['get', self::EVERYBODY],
        'profile.update' => ['put', self::EVERYBODY],
        'profile.login' => ['put', self::EVERYBODY],
        // Only the approver set in the document settings (AbsenceApprovalTest)
        'absences.index' => ['get', []],
        'absences.approve' => ['put', []],
        'user.logout' => ['post', self::EVERYBODY],
        'document-settings.edit' => ['get', self::PROCESSING_TRIPS],
        'document-settings.update' => ['put', self::PROCESSING_TRIPS],
        'codebooks.index' => ['get', self::PROCESSING_TRIPS],
        'codebooks.deadlines' => ['put', self::PROCESSING_TRIPS],
        'codebooks.store' => ['post', self::PROCESSING_TRIPS],
        'codebooks.update' => ['put', self::PROCESSING_TRIPS],
        'spp.manage' => ['get', self::PROCESSING_TRIPS],
        'spp.store' => ['post', self::PROCESSING_TRIPS],
        'spp.activate' => ['put', self::PROCESSING_TRIPS],
        'spp.deactivate' => ['put', self::PROCESSING_TRIPS],
        'spp.edit' => ['get', self::PROCESSING_TRIPS],
        'spp.update' => ['put', self::PROCESSING_TRIPS],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    /** Asking for it passes the door and ends with 404, without printing anything. */
    private const UNKNOWN_DOCUMENT = 999;

    /** @return iterable<string, array{string, string, string, bool}> */
    public static function doors(): iterable
    {
        foreach (self::ALLOWED as $route => [$method, $allowed]) {
            foreach (self::EVERYBODY as $account) {
                $letIn = in_array($account, $allowed, true);
                yield $route.' '.($letIn ? 'lets in ' : 'refuses ').$account => [$route, $method, $account, $letIn];
            }
        }
    }

    #[DataProvider('doors')]
    public function test_door(string $route, string $method, string $account, bool $letIn): void
    {
        $trip = $this->tripWithReceipt();

        $response = $this->actingAs($this->account($account, $trip))->{$method}($this->address($route, $trip), $this->input($route));

        $letIn
            ? $this->assertTrue($response->getStatusCode() !== Response::HTTP_FORBIDDEN && ! $response->isServerError(), 'Status '.$response->getStatusCode())
            : $response->assertForbidden();
    }

    /** @return iterable<string, array{string, string}> */
    public static function protectedRoutes(): iterable
    {
        foreach (self::ALLOWED as $route => [$method]) {
            yield $route => [$route, $method];
        }
    }

    #[DataProvider('protectedRoutes')]
    public function test_a_guest_is_sent_to_log_in(string $route, string $method): void
    {
        $this->{$method}($this->address($route, $this->tripWithReceipt()))
            ->assertRedirect(route('homepage'))
            ->assertSessionHas('warning');
    }

    public function test_a_guest_uploading_from_the_page_is_told_the_login_expired(): void
    {
        $this->postJson(route('trip.receipts.store', $this->tripWithReceipt()))->assertUnauthorized();
    }

    public function test_no_route_is_left_out(): void
    {
        $public = ['homepage', 'instructions', 'user.login', 'user.register', 'user.register-submit',
            'password.email', 'password.reset', 'password.update'];

        $ours = collect(app('router')->getRoutes())->map->getName()->filter()
            ->filter(static fn (string $name) => preg_match('/^(homepage|instructions|absences|trip|user|people|profile|password|codebooks|spp|document-settings)(\.|$)/', $name));

        $this->assertEqualsCanonicalizing([...$public, ...array_keys(self::ALLOWED)], $ours->values()->all());
    }

    /** A confirmed trip: the owner may act on it in every way a traveller ever may. */
    private function tripWithReceipt(): BusinessTrip
    {
        $trip = BusinessTrip::factory()->for(User::factory()->employee()->create())->confirmed()->create();
        $trip->receipts()->create([
            'kind' => ReceiptKind::TRAVELLING, 'original_name' => 'listok.pdf', 'stored_path' => 'receipts/listok.pdf',
            'size_bytes' => 1, 'uploaded_by' => $trip->user_id,
        ]);

        return $trip;
    }

    private function account(string $account, BusinessTrip $trip): User
    {
        return match ($account) {
            'owner' => $trip->user,
            'stranger' => User::factory()->employee()->create(),
            default => User::factory()->{$account}()->create(),
        };
    }

    private function address(string $route, BusinessTrip $trip): string
    {
        $parameters = match (true) {
            $route === 'trip.documents.download' => [$trip, $this->documentOf($trip)],
            in_array($route, ['trip.receipt', 'trip.receipt.delete'], true) => [$trip, $trip->receipts()->sole()],
            in_array($route, ['trip.index', 'trip.create', 'trip.store'], true) => [],
            str_starts_with($route, 'trip.') => [$trip, 'fileType' => self::UNKNOWN_DOCUMENT],
            str_starts_with($route, 'people.') && $route !== 'people.index' => [$trip->user],
            $route === 'codebooks.store' => [Codebook::TRANSPORTS],
            $route === 'codebooks.update' => [Codebook::TRANSPORTS, Transport::value('id')],
            in_array($route, ['spp.edit', 'spp.update'], true) => ['id' => 1],
            default => [],
        };

        return route($route, $parameters);
    }

    /** Its file is lost, which the door does not mind. */
    private function documentOf(BusinessTrip $trip): IssuedDocument
    {
        return IssuedDocument::create([
            'business_trip_id' => $trip->id, 'document_type' => DocumentType::CONTROL_SHEET, 'file_name' => 'x.docx',
            'content_type' => 'x', 'stored_path' => 'documents/lost.docx', 'issued_by' => $trip->user_id,
        ]);
    }

    /** What an action needs before it decides who may do it. */
    private function input(string $route): array
    {
        return $route === 'trip.receipts.store'
            ? ['kind' => 'travelling', 'files' => [UploadedFile::fake()->create('listok.pdf', 1, 'application/pdf')]]
            : [];
    }
}
