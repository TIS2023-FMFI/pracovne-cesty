<?php

namespace Tests\Feature\People;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\AuditEntry;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Tests\DatabaseTestCase;

/** The list of people and the card of a person, for the secretariat; the roles for the admin (2B.3). */
class PeopleTest extends DatabaseTestCase
{
    public function test_the_list_finds_people_and_keeps_deactivated_accounts_apart(): void
    {
        $adam = User::factory()->employee()->create(['first_name' => 'Adam', 'last_name' => 'Hľadaný']);
        $left = User::factory()->employee()->inactive()->create(['first_name' => 'Adela', 'last_name' => 'Hľadaná']);
        User::factory()->employee()->create(['first_name' => 'Adam', 'last_name' => 'Iný']);
        $this->actingAs(User::factory()->secretariat()->create());

        $this->assertSame([$adam->id], $this->listed(['search' => 'adam hľad'])->modelKeys());
        $this->assertSame([$left->id], $this->listed(['status' => 'deactivated'])->modelKeys());
        $this->get(route('people.index', ['search' => ['x']]))->assertOk();
    }

    public function test_the_secretariat_changes_the_card(): void
    {
        $person = User::factory()->employee()->create(['personal_id' => null]);
        $inPritomnost = PritomnostUser::factory()->create();

        $this->changeCard($person, ['user_type' => UserType::PHD_STUDENT->value, 'personal_id' => $inPritomnost->personal_id, 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', "Osobné číslo {$inPritomnost->personal_id} patrí v Prítomnosti osobe {$inPritomnost->name} {$inPritomnost->surname}.");

        $person->refresh();
        $this->assertSame([UserType::PHD_STUDENT, 'new@example.com'], [$person->user_type, $person->email]);
        $this->assertTrue($person->pritomnostUser->is($inPritomnost));
    }

    public function test_the_number_must_be_of_somebody_in_pritomnost_without_another_account(): void
    {
        $person = User::factory()->extern()->create(['personal_id' => null]);
        $colleague = User::factory()->employee()->create();
        PritomnostUser::factory()->matching($colleague)->create();

        $this->changeCard($person, ['personal_id' => '99999999'])->assertSessionHasErrors('personal_id');
        $this->changeCard($person, ['personal_id' => $colleague->personal_id])->assertSessionHasErrors('personal_id');

        $this->assertNull($person->fresh()->personal_id);
    }

    public function test_a_number_that_stays_is_not_judged_but_the_link_cannot_be_dropped(): void
    {
        $onlyHere = User::factory()->employee()->create();
        $linked = User::factory()->employee()->create();
        PritomnostUser::factory()->matching($linked)->create();

        $this->changeCard($onlyHere, ['user_type' => UserType::PHD_STUDENT->value])->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->changeCard($linked, ['personal_id' => ''])->assertSessionHasErrors('personal_id');

        $this->assertNotNull($linked->fresh()->pritomnostUser);
    }

    public function test_an_email_of_somebody_in_pritomnost_is_refused(): void
    {
        $colleague = PritomnostUser::factory()->create();
        $extern = User::factory()->extern()->create(['personal_id' => null]);

        $this->changeCard($extern, ['email' => $colleague->email])->assertSessionHasErrors('email');

        $extern->update(['personal_id' => $colleague->personal_id]);
        $this->changeCard($extern->fresh(), ['email' => $colleague->email, 'personal_id' => $colleague->personal_id])
            ->assertSessionHasNoErrors();
    }

    public function test_a_person_is_linked_and_gets_the_email_kept_in_pritomnost_at_once(): void
    {
        $inPritomnost = PritomnostUser::factory()->create();
        $person = User::factory()->extern()->create(['personal_id' => null]);

        $this->changeCard($person, ['personal_id' => $inPritomnost->personal_id, 'email' => $inPritomnost->email])->assertSessionHasNoErrors();

        $this->assertSame($inPritomnost->email, $person->fresh()->email);
    }

    public function test_an_email_of_another_account_is_refused(): void
    {
        $other = User::factory()->extern()->create();

        $this->changeCard(User::factory()->extern()->create(), ['email' => $other->email])->assertSessionHasErrors('email');
    }

    /** Whoever changes the e-mail of an admin may have the password reset and become one. */
    public function test_the_secretariat_cannot_touch_the_account_of_an_admin(): void
    {
        $admin = User::factory()->student()->withRole(Role::ADMIN)->create();

        $this->changeCard($admin, ['email' => 'mine@example.com'])->assertForbidden();
        $this->put(route('people.deactivate', $admin))->assertForbidden();
        $this->get(route('people.edit', $admin))->assertForbidden();

        $this->assertNotSame('mine@example.com', $admin->fresh()->email);
        $this->assertSame(UserStatus::ACTIVE, $admin->fresh()->status);
    }

    public function test_the_admin_assigns_roles_and_the_history_records_it(): void
    {
        $person = User::factory()->employee()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('people.roles', $person), ['roles' => ['secretariat', 'management']])
            ->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([Role::SECRETARIAT, Role::MANAGEMENT], $person->fresh()->accessRoles()->all());

        $this->put(route('people.roles', $person));
        $this->assertEmpty($person->fresh()->accessRoles());

        $history = AuditEntry::whereMorphedTo('auditable', $person)->where('column_name', 'roles')->orderBy('id')->get();
        $this->assertSame([['', 'management, secretariat'], ['management, secretariat', '']],
            $history->map(fn (AuditEntry $entry) => [$entry->old_value, $entry->new_value])->all());
        $this->assertTrue($history->first()->user->is($admin));
    }

    public function test_nobody_but_the_admin_assigns_roles(): void
    {
        $secretariat = User::factory()->secretariat()->create();

        $this->actingAs($secretariat)->put(route('people.roles', $secretariat), ['roles' => ['admin']])->assertForbidden();
        $this->get(route('people.edit', $secretariat))->assertOk()->assertDontSee('Uložiť roly');
    }

    public function test_the_admin_cannot_lock_themself_out_nor_give_an_unknown_role(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('people.roles', $admin), ['roles' => ['secretariat']])->assertSessionHasErrors('roles');
        $this->put(route('people.roles', $admin), ['roles' => ['admin', 'king']])->assertSessionHasErrors('roles.1');

        $this->assertSame([Role::ADMIN], $admin->fresh()->accessRoles()->all());
    }

    /** @return Collection<int, User> */
    private function listed(array $query): Collection
    {
        return $this->get(route('people.index', $query))->assertOk()->viewData('people');
    }

    private function changeCard(User $person, array $changes)
    {
        return $this->actingAs(User::factory()->secretariat()->create())->put(route('people.update', $person), $changes + [
            'first_name' => $person->first_name, 'last_name' => $person->last_name, 'department' => 'KAI',
            'email' => $person->email, 'user_type' => $person->user_type->value, 'personal_id' => $person->personal_id,
        ]);
    }
}
