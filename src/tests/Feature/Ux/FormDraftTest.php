<?php

namespace Tests\Feature\Ux;

use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * A half-filled trip form survives in the browser (UX 7.2, finding F8). The pages give the script
 * what it needs: which form to remember under which key, and whether the last submission was saved.
 */
class FormDraftTest extends DatabaseTestCase
{
    private const SCRIPT = 'js/form-draft.js';

    private const SAVED_MARKER = 'data-form-draft-saved';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_new_trip_form_is_remembered_per_user(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->get(route('trip.create'))
            ->assertOk()
            ->assertSee('data-form-draft="trip-new-' . $traveller->id . '-' . $traveller->id . '"', false)
            ->assertSee(self::SCRIPT, false);
    }

    public function test_secretariat_keeps_a_separate_new_trip_draft_for_each_traveller(): void
    {
        $secretariat = User::factory()->admin()->create();
        $traveller = User::factory()->employee()->create();

        $this->actingAs($secretariat)->get(route('trip.create', ['user' => $traveller->id]))
            ->assertOk()
            ->assertSee('data-form-draft="trip-new-' . $secretariat->id . '-' . $traveller->id . '"', false);
    }

    public function test_trip_form_is_remembered_per_trip_and_user_but_side_forms_are_not(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $page = $this->actingAs($trip->user)->get(route('trip.edit', $trip))->assertOk();

        $page->assertSee('data-form-draft="trip-' . $trip->id . '-' . $trip->user->id . '"', false);
        $this->assertSame(1, substr_count($page->getContent(), 'data-form-draft="'));
    }

    public function test_page_after_a_saved_new_trip_tells_the_script_to_forget_the_draft(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->followingRedirects()
            ->post(route('trip.store'), TripForm::filledInFor($traveller))
            ->assertSee(self::SAVED_MARKER, false);
    }

    public function test_page_after_a_rejected_new_trip_keeps_the_draft(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->from(route('trip.create'))->followingRedirects()
            ->post(route('trip.store'), TripForm::filledInFor($traveller, ['place' => '']))
            ->assertDontSee(self::SAVED_MARKER, false);
    }

    public function test_page_after_a_saved_trip_report_tells_the_script_to_forget_the_draft(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->followingRedirects()
            ->put(route('trip.update', $trip), TripForm::reportFor($trip))
            ->assertSee(self::SAVED_MARKER, false);
    }

    public function test_page_after_a_note_keeps_the_trip_draft(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->followingRedirects()
            ->put(route('trip.add-comment', $trip), ['note' => 'Poznámka.'])
            ->assertDontSee(self::SAVED_MARKER, false);
    }

    public function test_logout_form_is_marked_for_the_script_to_forget_all_drafts(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->get(route('homepage'))
            ->assertSee('data-form-draft-logout', false);
    }
}
