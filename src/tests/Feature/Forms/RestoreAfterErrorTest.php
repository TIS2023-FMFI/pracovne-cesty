<?php

namespace Tests\Feature\Forms;

use App\Models\BusinessTrip;
use App\Models\Contribution;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
use Tests\DatabaseTestCase;

/**
 * After a failed submission the form comes back as the traveller left it, not as the database or the defaults have it.
 * The old input is simulated the way Laravel flashes it into the session.
 */
class RestoreAfterErrorTest extends DatabaseTestCase
{
    private function createFormWithOldInput(User $traveller, array $oldInput)
    {
        return $this->actingAs($traveller)->withSession(['_old_input' => $oldInput])->get(route('trip.create'));
    }

    public function test_the_ticked_contributions_and_their_details_come_back(): void
    {
        $contribution = Contribution::query()->firstOrFail();
        $key = 'contribution_'.$contribution->id;

        $this->createFormWithOldInput(User::factory()->extern()->create(), [$key => 'on', $key.'_detail' => 'Prednáška'])
            ->assertSee('{ checked: true, value: '.\Illuminate\Support\Js::from('Prednáška')->toHtml().' }', false);
    }

    public function test_untouched_contributions_stay_unticked(): void
    {
        $this->createFormWithOldInput(User::factory()->extern()->create(), ['place' => 'Košice'])
            ->assertSee('{ checked: false, value: '.\Illuminate\Support\Js::from('')->toHtml().' }', false);
    }

    public function test_the_conference_fee_section_comes_back_expanded_and_filled(): void
    {
        $this->createFormWithOldInput(User::factory()->employee()->create(), [
            'conference_fee' => 'conference_fee', 'organiser_name' => 'ACM', 'amount' => '120',
        ])
            ->assertSee('conferenceFeeShow: true', false)
            ->assertSee('value="ACM"', false)
            ->assertSee('value="120"', false);
    }

    public function test_the_reimbursement_section_comes_back_expanded_and_filled(): void
    {
        $this->createFormWithOldInput(User::factory()->employee()->create(), [
            'reimbursement' => 'reimbursement', 'reimbursement_date' => '2026-05-01',
        ])
            ->assertSee('reimbursementShow: true', false)
            ->assertSee('value="2026-05-01"', false);
    }

    public function test_the_store_iban_choice_comes_back(): void
    {
        $this->createFormWithOldInput(User::factory()->employee()->create(), ['storeIban' => 'on'])
            ->assertSee("name='storeIban' checked", false);
    }

    // Report part of the edit form ------------------------------------------------------------

    private function reportFormWithOldInput(array $oldInput)
    {
        $trip = BusinessTrip::factory()->confirmed()
            ->between(Carbon::parse('2026-03-10 08:00'), Carbon::parse('2026-03-12 18:00'))->create();

        // trip_form marks old input as coming from the trip's main form (not the note form etc.)
        return $this->actingAs($trip->user)->withSession(['_old_input' => ['trip_form' => '1'] + $oldInput])->get(route('trip.edit', $trip));
    }

    private function assertMealChecked(string $html, string $name, string $state): void
    {
        $this->assertMatchesRegularExpression('/name="'.$name.'"\s+x-init="\$el\.checked = '.$state.'"/', $html);
    }

    public function test_the_ticked_meals_come_back_and_the_unticked_ones_stay_unticked(): void
    {
        $html = $this->reportFormWithOldInput(['b1' => 'on', 'conclusion' => 'x'])->getContent();

        $this->assertMealChecked($html, 'b1', 'true');
        $this->assertMealChecked($html, 'l1', 'false');
        $this->assertMealChecked($html, 'd1', 'false');
    }

    public function test_no_meals_reimbursed_comes_back_ticked(): void
    {
        $this->reportFormWithOldInput(['no_meals_reimbursed' => 'no_meals_reimbursed'])
            ->assertSee('mealsTableHide: true', false);
    }

    public function test_no_meals_reimbursed_stays_unticked_when_the_traveller_had_unticked_it(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();
        $trip->forceFill(['meals_reimbursement' => false])->save();

        $this->actingAs($trip->user)->withSession(['_old_input' => ['trip_form' => '1', 'conclusion' => 'x']])->get(route('trip.edit', $trip))
            ->assertSee('mealsTableHide: false', false);
    }

    public function test_a_failed_note_on_the_same_page_leaves_the_stored_meals_ticked(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();
        $trip->forceFill(['not_reimbursed_meals' => '100000000'])->save();

        $page = $this->actingAs($trip->user)->from(route('trip.edit', $trip))->followingRedirects()
            ->put(route('trip.add-comment', $trip), ['note' => '']);

        // the note form failed; the meals shown are still the stored ones, not "all unticked"
        $page->assertSee('name="b0"', false);
        $this->assertMatchesRegularExpression('/name="b0"\s+x-init="\$el\.checked = (true|false) \|\| true"/', $page->getContent());
    }

    public function test_a_contribution_detail_with_quotes_and_line_breaks_comes_back_intact(): void
    {
        $traveller = User::factory()->extern()->create();
        $id = Contribution::firstOrFail()->id;

        $response = $this->actingAs($traveller)->withSession(['_old_input' => [
            'contribution_'.$id => 'on', 'contribution_'.$id.'_detail' => "Článok \"Cesty\" a 'iné'\nriadok",
        ]])->get(route('trip.create'));

        $response->assertSee(Js::from("Článok \"Cesty\" a 'iné'\nriadok")->toHtml(), false);
    }
}
