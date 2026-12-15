<?php

namespace Tests\Feature\History;

use App\Enums\AuditAction;
use App\Enums\SppStatus;
use App\Models\AuditEntry;
use App\Models\BusinessTrip;
use App\Models\PritomnostUser;
use App\Models\SppSymbol;
use App\Models\Staff;
use App\Models\User;
use App\Support\DocumentSettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/** Who, when and what: every way these records change leaves an entry (2B.7). */
class RecordsChangesTest extends DatabaseTestCase
{
    public function test_a_change_is_recorded_per_column_with_its_author(): void
    {
        $trip = BusinessTrip::factory()->create(['place' => 'Brno', 'institution' => 'MUNI']);
        $author = User::factory()->secretariat()->create();
        $this->actingAs($author);

        $trip->update(['place' => 'Praha', 'institution' => 'MUNI']);

        $entry = $this->changesOf($trip)->sole();
        $this->assertSame(['place', 'Brno', 'Praha'], [$entry->column_name, $entry->old_value, $entry->new_value]);
        $this->assertTrue($entry->user->is($author));
    }

    public function test_a_new_record_is_one_entry(): void
    {
        $symbol = SppSymbol::factory()->create();

        $this->assertSame([AuditAction::CREATED], $this->entriesOf($symbol)->pluck('action')->all());
    }

    public function test_a_change_that_cannot_be_recorded_is_not_made(): void
    {
        $trip = BusinessTrip::factory()->create(['place' => 'Brno']);
        AuditEntry::creating(static fn () => throw new RuntimeException('No history.'));

        try {
            $trip->update(['place' => 'Praha']);
            $this->fail('The change was saved without its record.');
        } catch (RuntimeException) {
            $this->assertSame('Brno', $trip->fresh()->place);
        }
    }

    public function test_switching_an_account_off_and_on_is_recorded(): void
    {
        $traveller = User::factory()->employee()->create();
        $this->actingAs(User::factory()->secretariat()->create());

        $this->post(route('user.deactivate'), ['user' => $traveller->id]);
        $this->post(route('user.activate'), ['user' => $traveller->id]);

        $this->assertSame(['status', 'status'], $this->changesOf($traveller)->pluck('column_name')->all());
    }

    public function test_the_iban_saved_with_a_trip_is_recorded_in_the_profile(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'),
            TripForm::filledInFor($traveller, ['iban' => 'SK31 1200 0000 1987 4263 7541', 'storeIban' => 'on']));

        $this->assertSame('SK3112000000198742637541', $traveller->fresh()->iban);
        $this->assertSame('SK3112000000198742637541', $this->changesOf($traveller)->firstWhere('column_name', 'iban')->new_value);
    }

    public function test_what_the_login_takes_over_from_pritomnost_is_recorded_without_the_password(): void
    {
        $user = User::factory()->employee()->create(['last_name' => 'Nováková']);
        PritomnostUser::factory()->matching($user)->create([
            'surname' => 'Kováčová', 'password' => Hash::make('new-secret'), 'last_login' => now(),
        ]);

        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'new-secret']);

        $changes = $this->changesOf($user);
        $this->assertSame('Kováčová', $changes->firstWhere('column_name', 'last_name')?->new_value);
        $this->assertNull($changes->first()->user_id);
        $this->assertEmpty($changes->whereIn('column_name', ['password', 'last_login', 'remember_token']));
    }

    public function test_a_reset_password_never_gets_into_the_history(): void
    {
        $student = User::factory()->student()->create();

        $this->post(route('password.update'), [
            'token' => Password::createToken($student), 'email' => $student->email,
            'password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('brand-new-secret', $student->fresh()->password));
        $this->assertEmpty($this->changesOf($student));
    }

    public function test_settings_functionaries_and_spp_symbols_are_recorded(): void
    {
        DocumentSettings::store(['vat_rate' => '23']);
        DocumentSettings::store(['vat_rate' => '25']);
        $person = Staff::firstOrFail();
        $person->update(['incumbent_name' => 'doc. Nová Osoba']);
        $symbol = SppSymbol::factory()->active()->create();
        $this->actingAs(User::factory()->secretariat()->create())->put(route('spp.deactivate'), ['spp' => $symbol->id]);

        $this->assertSame('25', AuditEntry::where('column_name', 'value')->sole()->new_value);
        $this->assertSame('doc. Nová Osoba', $this->changesOf($person)->sole()->new_value);
        $this->assertSame((string) SppStatus::DEACTIVATED->value, $this->changesOf($symbol)->sole()->new_value);
    }

    /** @return Collection<int, AuditEntry> */
    private function changesOf(Model $model): Collection
    {
        return $this->entriesOf($model)->where('action', AuditAction::CHANGED);
    }

    /** @return Collection<int, AuditEntry> */
    private function entriesOf(Model $model): Collection
    {
        return AuditEntry::whereMorphedTo('auditable', $model)->orderBy('id')->get();
    }
}
