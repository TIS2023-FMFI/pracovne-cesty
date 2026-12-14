<?php

namespace Tests\Feature\Forms;

use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\DatabaseTestCase;

/**
 * A request that is too large or a form left open too long ends on a page that says what to do (F2, F7).
 */
class FriendlyErrorPagesTest extends DatabaseTestCase
{
    private const BYTES_PER_UNIT = ['K' => 1024, 'M' => 1024 ** 2, 'G' => 1024 ** 3];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
    }

    private function bytesAbovePostMaxSize(): int
    {
        $limit = trim(ini_get('post_max_size'));
        $unit = strtoupper(substr($limit, -1));

        return (int) $limit * (self::BYTES_PER_UNIT[$unit] ?? 1) + 1;
    }

    public function test_a_request_over_the_post_limit_explains_that_the_files_are_too_large(): void
    {
        $response = $this->actingAs(User::factory()->employee()->create())
            ->call('POST', route('trip.store'), [], [], [], ['CONTENT_LENGTH' => $this->bytesAbovePostMaxSize()]);

        $response->assertStatus(413)
            ->assertSee('Odoslané súbory sú príliš veľké.')
            ->assertSee('Príloha môže mať najviac 10 MB.')
            ->assertSee('Späť');
    }

    /**
     * The size check used to run before the session: the page then drew the guest header, whose
     * forgot-password form has no $errors yet, and failed with a server error instead of explaining.
     */
    public function test_a_guest_over_the_post_limit_also_gets_the_explanation(): void
    {
        $response = $this->call('POST', route('trip.store'), [], [], [], ['CONTENT_LENGTH' => $this->bytesAbovePostMaxSize()]);

        $response->assertStatus(413)
            ->assertSee('Odoslané súbory sú príliš veľké.');
    }

    /**
     * Laravel skips the CSRF check under test, so the mismatch is raised by a route behind the same handler.
     */
    public function test_an_expired_page_explains_what_to_do(): void
    {
        Route::middleware('web')->post('/test-expired-form', fn () => throw new TokenMismatchException);

        $this->post('/test-expired-form')
            ->assertStatus(419)
            ->assertSee('Stránka bola otvorená príliš dlho')
            ->assertSee('Späť');
    }
}
