<?php

namespace Tests\Feature\Access;

use App\Enums\ReceiptKind;
use App\Models\BusinessTrip;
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
    /** Every protected route and the accounts it lets in; a guest is let in nowhere. */
    private const ALLOWED = [
        // route name => [method, accounts let in]
        'trip.index' => ['get', ['owner', 'stranger', 'secretariat']],
        'trip.create' => ['get', ['owner', 'stranger', 'secretariat']],
        'trip.store' => ['post', ['owner', 'stranger', 'secretariat']],
        'trip.edit' => ['get', ['owner', 'secretariat']],
        'trip.update' => ['put', ['owner', 'secretariat']],
        'trip.add-comment' => ['put', ['owner', 'secretariat']],
        'trip.export' => ['get', ['owner', 'secretariat']],
        'trip.attachment' => ['get', ['owner', 'secretariat']],
        'trip.attachment.replace' => ['put', ['owner', 'secretariat']],
        'trip.receipts.store' => ['post', ['owner', 'secretariat']],
        'trip.receipts' => ['get', ['owner', 'secretariat']],
        'trip.receipt' => ['get', ['owner', 'secretariat']],
        'trip.receipt.delete' => ['delete', ['owner', 'secretariat']],
        'trip.request-cancel' => ['put', ['owner']],
        'trip.cancel' => ['put', ['secretariat']],
        'trip.confirm' => ['put', ['secretariat']],
        'trip.close' => ['put', ['secretariat']],
        'user.invite' => ['post', ['secretariat']],
        'user.activate' => ['post', ['secretariat']],
        'user.deactivate' => ['post', ['secretariat']],
        'user.logout' => ['post', ['owner', 'stranger', 'secretariat']],
        'document-settings.edit' => ['get', ['secretariat']],
        'document-settings.update' => ['put', ['secretariat']],
        'spp.manage' => ['get', ['secretariat']],
        'spp.store' => ['post', ['secretariat']],
        'spp.activate' => ['put', ['secretariat']],
        'spp.deactivate' => ['put', ['secretariat']],
        'spp.edit' => ['get', ['secretariat']],
        'spp.update' => ['put', ['secretariat']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    /** Asking for it passes the door and ends with 404, without printing anything. */
    private const UNKNOWN_DOCUMENT = 999;

    private const ACCOUNTS = ['owner', 'stranger', 'secretariat'];

    /** @return iterable<string, array{string, string, string, bool}> */
    public static function doors(): iterable
    {
        foreach (self::ALLOWED as $route => [$method, $allowed]) {
            foreach (self::ACCOUNTS as $account) {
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
            ? $this->assertNotSame(Response::HTTP_FORBIDDEN, $response->getStatusCode())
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

    public function test_no_route_is_left_out(): void
    {
        $public = ['homepage', 'instructions', 'user.login', 'user.register', 'user.register-submit',
            'password.email', 'password.reset', 'password.update'];

        $ours = collect(app('router')->getRoutes())->map->getName()->filter()
            ->filter(static fn (string $name) => preg_match('/^(homepage|instructions|trip|user|password|spp|document-settings)(\.|$)/', $name));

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
            'secretariat' => User::factory()->admin()->create(),
        };
    }

    private function address(string $route, BusinessTrip $trip): string
    {
        $parameters = match (true) {
            in_array($route, ['trip.receipt', 'trip.receipt.delete'], true) => [$trip, $trip->receipts()->sole()],
            in_array($route, ['trip.index', 'trip.create', 'trip.store'], true) => [],
            str_starts_with($route, 'trip.') => [$trip, 'fileType' => self::UNKNOWN_DOCUMENT],
            in_array($route, ['spp.edit', 'spp.update'], true) => ['id' => 1],
            default => [],
        };

        return route($route, $parameters);
    }

    /** What an action needs before it decides who may do it. */
    private function input(string $route): array
    {
        return $route === 'trip.receipts.store'
            ? ['kind' => 'travelling', 'files' => [UploadedFile::fake()->create('listok.pdf', 1, 'application/pdf')]]
            : [];
    }
}
