<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

class DeactivatedUserTest extends DatabaseTestCase
{
    public function test_active_user_keeps_access(): void
    {
        $user = User::factory()->employee()->create();

        $this->actingAs($user)->get(route('trip.create'))->assertOk();
    }

    public function test_user_deactivated_after_signing_in_is_signed_out_by_the_next_request(): void
    {
        $user = User::factory()->employee()->create();
        User::deactivateUserWithId($user->id);

        $response = $this->actingAs($user->fresh())->get(route('trip.create'));

        $response->assertRedirect(route('homepage'));
        $response->assertSessionHas('message');
        $this->assertGuest();
    }

    public function test_deactivated_user_cannot_post_anything(): void
    {
        $user = User::factory()->employee()->create();
        User::deactivateUserWithId($user->id);

        $response = $this->actingAs($user->fresh())->post(route('trip.store'), TripForm::filledInFor($user));

        $response->assertRedirect(route('homepage'));
        $response->assertSessionHas('message', EnsureUserIsActive::DEACTIVATED_MESSAGE);
        $this->assertGuest();
        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_guests_are_not_affected(): void
    {
        $this->get(route('homepage'))->assertOk();
    }

    public function test_user_knows_whether_it_is_active(): void
    {
        $this->assertTrue(User::factory()->employee()->make()->isActive());
        $this->assertFalse(User::factory()->inactive()->make()->isActive());
    }
}
