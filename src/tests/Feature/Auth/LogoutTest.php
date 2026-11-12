<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Tests\DatabaseTestCase;

class LogoutTest extends DatabaseTestCase
{
    public function test_signing_out_makes_the_user_a_guest_and_redirects_home(): void
    {
        $user = User::factory()->extern()->create();

        $response = $this->actingAs($user)->post(route('user.logout'));

        $this->assertGuest();
        $response->assertRedirect(route('homepage'));
        $response->assertSessionHas('message');
    }

    public function test_signing_out_discards_the_session_data(): void
    {
        $user = User::factory()->extern()->create();

        $response = $this->actingAs($user)->withSession(['kept' => 'secret'])->post(route('user.logout'));

        $response->assertSessionMissing('kept');
    }
}
