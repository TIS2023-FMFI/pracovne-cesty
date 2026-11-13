<?php

namespace Tests\Feature\Console;

use App\Models\InvitationLink;
use Tests\DatabaseTestCase;

/**
 * invitation-links:cleanup removes the links nobody can use any more: used or expired ones.
 */
class InvitationLinkCleanupTest extends DatabaseTestCase
{
    private const COMMAND = 'invitation-links:cleanup';

    public function test_expired_links_are_deleted(): void
    {
        $expired = InvitationLink::factory()->expired()->create();
        $pending = InvitationLink::factory()->pending()->create();

        $this->artisan(self::COMMAND)->assertSuccessful();

        $this->assertModelMissing($expired);
        $this->assertModelExists($pending);
    }

    public function test_used_links_are_deleted_even_when_they_have_not_expired(): void
    {
        $used = InvitationLink::factory()->used()->create();
        $pending = InvitationLink::factory()->pending()->create();

        $this->artisan(self::COMMAND)->assertSuccessful();

        $this->assertModelMissing($used);
        $this->assertModelExists($pending);
    }

    public function test_links_that_are_both_used_and_expired_are_deleted(): void
    {
        $link = InvitationLink::factory()->expired()->create(['used' => true]);
        $pending = InvitationLink::factory()->pending()->create();

        $this->artisan(self::COMMAND)->assertSuccessful();

        $this->assertModelMissing($link);
        $this->assertModelExists($pending);
    }

    public function test_pending_links_stay(): void
    {
        $pending = InvitationLink::factory()->pending()->count(2)->create();

        $this->artisan(self::COMMAND)->assertSuccessful();

        $this->assertSame(2, InvitationLink::count());
        $pending->each(fn (InvitationLink $link) => $this->assertModelExists($link));
    }

    public function test_command_reports_the_number_of_deleted_links(): void
    {
        InvitationLink::factory()->expired()->count(2)->create();
        InvitationLink::factory()->used()->create();
        InvitationLink::factory()->pending()->create();

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted 3 expired or used invitation links.')
            ->assertSuccessful();
    }

    public function test_command_reports_zero_when_there_is_nothing_to_delete(): void
    {
        InvitationLink::factory()->pending()->create();

        $this->artisan(self::COMMAND)
            ->expectsOutput('Deleted 0 expired or used invitation links.')
            ->assertSuccessful();
    }
}
