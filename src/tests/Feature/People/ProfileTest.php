<?php

namespace Tests\Feature\People;

use App\Enums\SppStatus;
use App\Models\PritomnostUser;
use App\Models\SppSymbol;
use App\Models\Transport;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\DatabaseTestCase;

/** Everybody changes their own data, the defaults of their trips and, unless Pritomnost keeps it, the login (2B.4). */
class ProfileTest extends DatabaseTestCase
{
    private const IBAN = 'SK3112000000198742637541';

    public function test_a_person_changes_their_data(): void
    {
        $person = User::factory()->extern()->create();

        $this->actingAs($person)->put(route('profile.update'), self::data(['address' => 'Nová 5, Trnava', 'iban' => 'SK31 1200 0000 1987 4263 7541']))
            ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

        $person->refresh();
        $this->assertSame(['Jana', 'Nová 5, Trnava', self::IBAN], [$person->first_name, $person->address, $person->iban]);
    }

    public function test_the_profile_cannot_change_the_type_the_number_or_the_state_of_the_account(): void
    {
        $person = User::factory()->extern()->create();
        $before = $person->fresh()->only(['user_type', 'personal_id', 'personal_id_dochadzka', 'status', 'email', 'username']);

        $this->actingAs($person)->put(route('profile.update'), self::data([
            'user_type' => 0, 'personal_id' => '1', 'personal_id_dochadzka' => '1', 'status' => 0, 'email' => 'x@example.com', 'username' => 'x',
        ]));

        $this->assertSame($before, $person->fresh()->only(array_keys($before)));
    }

    public function test_the_name_of_an_account_kept_by_pritomnost_stays(): void
    {
        $person = User::factory()->employee()->create(['first_name' => 'Eva']);
        PritomnostUser::factory()->matching($person)->create();

        $this->actingAs($person)->put(route('profile.update'), self::data(['first_name' => 'Jana', 'department' => 'KI']))
            ->assertSessionHasNoErrors();

        $this->assertSame(['Eva', 'KI'], [$person->fresh()->first_name, $person->fresh()->department]);
        $this->get(route('profile.edit'))->assertSee('menia sa tam')->assertDontSee('Súčasné heslo');
    }

    public function test_the_defaults_fill_in_the_new_trip(): void
    {
        $person = User::factory()->employee()->create();
        $transport = Transport::where('user_visible', 1)->orderByDesc('id')->firstOrFail();
        $spp = SppSymbol::factory()->active()->create();

        $this->actingAs($person)->put(route('profile.update'), self::data([
            'place_start' => 'Trnava', 'place_end' => 'Nitra', 'time_start' => '06:30', 'time_end' => '20:15',
            'transport_id' => $transport->id, 'spp_symbol_id' => $spp->id,
        ]))->assertSessionHasNoErrors();

        $this->assertNewTripStartsWith($person, $transport, $spp);
        $this->actingAs(User::factory()->secretariat()->create());
        $this->assertNewTripStartsWith($person, $transport, $spp);
    }

    public function test_a_default_nobody_may_choose_is_refused(): void
    {
        $this->actingAs(User::factory()->employee()->create())
            ->put(route('profile.update'), self::data([
                'time_start' => '25:00', 'spp_symbol_id' => SppSymbol::factory()->create(['status' => SppStatus::DEACTIVATED])->id,
            ]))
            ->assertSessionHasErrors(['time_start', 'spp_symbol_id']);
    }

    public function test_the_password_and_the_email_change_with_the_current_password(): void
    {
        $person = User::factory()->extern()->create();

        $this->actingAs($person)->put(route('profile.login'), self::login(['current_password' => 'password']))
            ->assertSessionHasNoErrors();

        $this->assertSame('new@example.com', $person->fresh()->email);
        $this->assertTrue(Hash::check('brand-new-secret', $person->fresh()->password));
    }

    public function test_an_empty_new_password_keeps_the_old_one(): void
    {
        $person = User::factory()->extern()->create();

        $this->actingAs($person)->put(route('profile.login'),
            self::login(['current_password' => 'password', 'password' => '', 'password_confirmation' => '']))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('password', $person->fresh()->password));
    }

    public function test_a_wrong_current_password_changes_nothing(): void
    {
        $person = User::factory()->extern()->create();

        $this->actingAs($person)->put(route('profile.login'), self::login(['current_password' => 'guess']))
            ->assertSessionHasErrors('current_password');

        $this->assertNotSame('new@example.com', $person->fresh()->email);
    }

    public function test_guessing_the_current_password_is_limited(): void
    {
        $this->actingAs(User::factory()->extern()->create());
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->put(route('profile.login'), self::login(['current_password' => 'guess']));
        }

        $this->put(route('profile.login'), self::login(['current_password' => 'password']))->assertSessionHas('warning');
    }

    public function test_the_login_of_an_account_kept_by_pritomnost_is_not_changed_here(): void
    {
        $person = User::factory()->employee()->create();
        PritomnostUser::factory()->matching($person)->create();

        $this->actingAs($person)->put(route('profile.login'), self::login(['current_password' => 'password']))->assertForbidden();
    }

    private function assertNewTripStartsWith(User $traveller, Transport $transport, SppSymbol $spp): void
    {
        $this->get(route('trip.create', ['user' => $traveller->id]))->assertOk()
            ->assertSeeInOrder(['name="place_start"', 'value="Trnava"'], false)
            ->assertSeeInOrder(['name="datetime_start_time"', 'value="06:30"'], false)
            ->assertSeeInOrder(['name="place_end"', 'value="Nitra"'], false)
            ->assertSeeInOrder(['name="datetime_end_time"', 'value="20:15"'], false)
            ->assertSee('<option value="'.$transport->id.'" selected', false)
            ->assertSee('<option value="'.$spp->id.'" selected', false);
    }

    private static function data(array $overrides = []): array
    {
        return $overrides + ['first_name' => 'Jana', 'last_name' => 'Nová', 'department' => 'KAI', 'address' => 'Stará 1'];
    }

    private static function login(array $overrides): array
    {
        return $overrides + [
            'email' => 'new@example.com', 'password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret',
        ];
    }
}
