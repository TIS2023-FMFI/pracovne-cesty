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

        $this->actingAs($secretariat)->post(route('user.deactivate'), ['user' => $traveller->id])->assertRedirect();
        $this->assertSame(UserStatus::INACTIVE, $traveller->fresh()->status);

        $this->actingAs($secretariat)->post(route('user.activate'), ['user' => $traveller->id])->assertRedirect();
        $this->assertSame(UserStatus::ACTIVE, $traveller->fresh()->status);
    }

    public function test_the_secretariat_cannot_deactivate_its_own_account(): void
    {
        $secretariat = User::factory()->secretariat()->create();

        $response = $this->actingAs($secretariat)->post(route('user.deactivate'), ['user' => $secretariat->id]);

        $response->assertSessionHas('message', 'Nemôžete deaktivovať svoj vlastný účet.');
        $this->assertSame(UserStatus::ACTIVE, $secretariat->fresh()->status);
    }

    public function test_an_unknown_account_is_reported(): void
    {
        $secretariat = User::factory()->secretariat()->create();

        $this->actingAs($secretariat)->post(route('user.activate'), ['user' => 999999])
            ->assertSessionHas('message', 'Vybraný používteľ neexistuje.');
        $this->actingAs($secretariat)->post(route('user.deactivate'), ['user' => 999999])
            ->assertSessionHas('message', 'Vybraný používteľ neexistuje.');
    }

    public function test_the_list_filter_and_sort_survive_the_action(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($secretariat)
            ->post(route('user.deactivate'), ['user' => $traveller->id, 'inactive' => '1', 'sort' => 'place']);

        $response->assertRedirect(route('homepage', ['inactive' => '1', 'sort' => 'place']));
    }

    public function test_a_traveller_cannot_switch_accounts(): void
    {
        $traveller = User::factory()->employee()->create();
        $colleague = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('user.deactivate'), ['user' => $colleague->id])->assertForbidden();

        $this->assertSame(UserStatus::ACTIVE, $colleague->fresh()->status);
    }
}
