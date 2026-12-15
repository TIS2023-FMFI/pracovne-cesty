<?php

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Models\User;
use Tests\DatabaseTestCase;

/**
 * The secretariat switches accounts on and off.
 */
class AccountActivationTest extends DatabaseTestCase
{
    public function test_secretariat_deactivates_and_reactivates_an_account(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $traveller = User::factory()->employee()->create();

        $this->actingAs($secretariat)->put(route('people.deactivate', $traveller))->assertRedirect();
        $this->assertSame(UserStatus::INACTIVE, $traveller->fresh()->status);

        $this->actingAs($secretariat)->put(route('people.activate', $traveller))->assertRedirect();
        $this->assertSame(UserStatus::ACTIVE, $traveller->fresh()->status);
    }

    public function test_the_secretariat_cannot_deactivate_its_own_account(): void
    {
        $secretariat = User::factory()->secretariat()->create();

        $response = $this->actingAs($secretariat)->put(route('people.deactivate', $secretariat));

        $response->assertSessionHas('message', 'Nemôžete deaktivovať svoj vlastný účet.');
        $this->assertSame(UserStatus::ACTIVE, $secretariat->fresh()->status);
    }

    public function test_a_traveller_cannot_switch_accounts(): void
    {
        $traveller = User::factory()->employee()->create();
        $colleague = User::factory()->employee()->create();

        $this->actingAs($traveller)->put(route('people.deactivate', $colleague))->assertForbidden();

        $this->assertSame(UserStatus::ACTIVE, $colleague->fresh()->status);
    }
}
