<?php

namespace Tests\Feature\Console;

use App\Accounts\AccountLinking;
use App\Accounts\AccountReview;
use App\Enums\AccountMatchReason;
use App\Enums\PritomnostUserStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\AccountOperation;
use App\Models\BusinessTrip;
use App\Models\PritomnostUser;
use App\Models\SppSymbol;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\DatabaseTestCase;

/** The commands that link, merge and take back accounts (2C, task H). Without --write they change nothing. */
class AccountCommandsTest extends DatabaseTestCase
{
    private const NUMBER = '10790031';

    public function test_the_review_tells_certain_links_from_doubtful_ones(): void
    {
        $byNumber = $this->account('Adamová', ['personal_id_dochadzka' => $this->person('Adamová')->personal_id]);
        $wrongNumber = $this->account('Benková', ['personal_id_dochadzka' => $this->person('Cudzia')->personal_id]);
        $shared = $this->person('Dudová')->personal_id;
        $sharing = [$this->account('Dudová', ['personal_id_dochadzka' => $shared]), $this->account('Dudová', ['personal_id_dochadzka' => $shared])];
        $byEmail = $this->account('Erdélyi', ['email' => $this->person('Erdelyi')->email]);
        $withRole = $this->account('Fialová', ['email' => $this->person('Fialová')->email]);
        $withRole->assignRole(Role::SECRETARIAT);
        $byName = $this->account('Gálová', ['first_name' => 'Zuzana']);
        $this->person('Gálová', ['name' => 'Zuzana']);
        $linkedWrong = $this->account('Hájek', ['personal_id' => $this->person('Iná')->personal_id]);
        $nobody = $this->account('Jurík', ['personal_id_dochadzka' => 10799999]);
        $linked = $this->account('Kováč', ['personal_id' => $this->person('Kováč')->personal_id]);

        $reasons = app(AccountReview::class)->matches()->mapWithKeys(static fn ($match) => [$match->account->id => $match->reason]);

        $this->assertSame([
            $byNumber->id => AccountMatchReason::ATTENDANCE_NUMBER,
            $wrongNumber->id => AccountMatchReason::NUMBER_OF_OTHER_SURNAME,
            $sharing[0]->id => AccountMatchReason::NUMBER_TAKEN,
            $sharing[1]->id => AccountMatchReason::NUMBER_TAKEN,
            $byEmail->id => AccountMatchReason::SAME_PERSON,
            $withRole->id => AccountMatchReason::HAS_ROLE,
            $byName->id => AccountMatchReason::SAME_NAME,
            $linkedWrong->id => AccountMatchReason::LINKED_OTHER_SURNAME,
        ], $reasons->all());
        $this->assertFalse($reasons->has($nobody->id) || $reasons->has($linked->id));
        $this->assertSame([AccountMatchReason::ATTENDANCE_NUMBER, AccountMatchReason::SAME_PERSON],
            $reasons->filter(static fn (AccountMatchReason $reason) => $reason->isCertain())->values()->all());
    }

    public function test_the_report_names_nobody_unless_asked(): void
    {
        $this->account('Adamová', ['personal_id_dochadzka' => $this->person('Adamová')->personal_id]);

        $this->assertStringNotContainsString('Adamová', $this->outputOf('cesty:accounts-report'));
        $this->assertStringContainsString('Adamová', $this->outputOf('cesty:accounts-report', ['--names' => true]));
    }

    public function test_all_certain_accounts_are_linked_only_with_write_and_only_once(): void
    {
        $student = $this->account('Adamová', ['user_type' => UserType::STUDENT, 'personal_id_dochadzka' => $this->person('Adamová', ['personal_id' => self::NUMBER])->personal_id]);
        $doubtful = $this->account('Benková', ['personal_id_dochadzka' => $this->person('Cudzia')->personal_id]);

        $this->artisan('cesty:accounts-link', ['--all' => true])->assertSuccessful();
        $this->assertSame([null, 0], [$student->fresh()->personal_id, AccountOperation::count()]);

        $this->artisan('cesty:accounts-link', ['--all' => true, '--write' => true])->assertSuccessful();
        $this->artisan('cesty:accounts-link', ['--all' => true, '--write' => true])->assertSuccessful();

        $this->assertSame([self::NUMBER, UserType::PHD_STUDENT], [$student->fresh()->personal_id, $student->fresh()->user_type]);
        $this->assertNull($doubtful->fresh()->personal_id);
        $this->assertSame(1, AccountOperation::count());
    }

    public function test_one_account_is_linked_on_request_but_never_to_a_number_already_taken(): void
    {
        $account = $this->account('Benková');
        $person = $this->person('Po Sobáši');
        $link = ['account' => $account->id, 'number' => $person->personal_id];

        $this->artisan('cesty:accounts-link', $link)->assertSuccessful();
        $this->assertNull($account->fresh()->personal_id);

        $this->artisan('cesty:accounts-link', $link + ['--write' => true])->assertSuccessful();
        $this->assertSame($person->personal_id, $account->fresh()->personal_id);

        $other = $this->account('Iný');
        $this->artisan('cesty:accounts-link', ['account' => $other->id, 'number' => $person->personal_id, '--write' => true])->assertFailed();
        $this->artisan('cesty:accounts-link', ['account' => $other->id, 'number' => '99999999', '--write' => true])->assertFailed();
        $this->artisan('cesty:accounts-link', ['--write' => true])->assertFailed();
        $this->assertNull($other->fresh()->personal_id);
    }

    public function test_a_merge_moves_everything_to_the_other_account_and_back(): void
    {
        $old = $this->account('Malý', ['address' => 'Stará 1', 'iban' => 'SK3112000000198742637541']);
        $new = $this->account('Malý', ['address' => null, 'iban' => 'SK8975000000000012345671']);
        $trips = BusinessTrip::factory()->count(2)->for($old)->create();
        $spp = SppSymbol::factory()->create(['grantee' => $old->id]);
        [$onlyOld, $both, $ofNew] = [BusinessTrip::factory()->create(), BusinessTrip::factory()->create(), BusinessTrip::factory()->for($new)->create()];
        $onlyOld->companions()->attach($old);
        $both->companions()->attach([$old->id, $new->id]);
        $ofNew->companions()->attach($old);
        $companions = static fn (): array => array_map(static fn (BusinessTrip $trip) => $trip->companions()->pluck('users.id')->sort()->values()->all(), [$onlyOld, $both, $ofNew]);
        $companionsBefore = $companions();

        $this->artisan('cesty:accounts-merge', ['old' => $old->id, 'new' => $new->id])->assertSuccessful();
        $this->assertSame(2, $old->businessTrips()->count());

        $this->artisan('cesty:accounts-merge', ['old' => $old->id, 'new' => $new->id, '--write' => true])->assertSuccessful();

        $this->assertSame([0, 3], [$old->businessTrips()->count(), $new->businessTrips()->count()]);
        $this->assertSame($new->id, $spp->fresh()->grantee);
        $this->assertSame([[$new->id], [$new->id], []], $companions());
        $this->assertSame(['Stará 1', 'SK8975000000000012345671'], [$new->fresh()->address, $new->fresh()->iban]);
        $this->assertSame(UserStatus::INACTIVE, $old->fresh()->status);

        $this->artisan('cesty:accounts-undo', ['operation' => AccountOperation::sole()->id, '--write' => true])->assertSuccessful();

        $this->assertEqualsCanonicalizing($trips->modelKeys(), $old->businessTrips()->pluck('id')->all());
        $this->assertSame([$old->id, $companionsBefore], [$spp->fresh()->grantee, $companions()]);
        $this->assertSame([null, UserStatus::ACTIVE], [$new->fresh()->address, $old->fresh()->status]);
    }

    public function test_a_merge_that_would_lose_the_link_to_pritomnost_is_refused(): void
    {
        $linked = $this->account('Malý', ['personal_id' => $this->person('Malý')->personal_id]);
        $unlinked = $this->account('Malý');

        $this->artisan('cesty:accounts-merge', ['old' => $linked->id, 'new' => $unlinked->id, '--write' => true])->assertFailed();
        $this->artisan('cesty:accounts-merge', ['old' => $linked->id, 'new' => $linked->id, '--write' => true])->assertFailed();
        $this->artisan('cesty:accounts-merge', ['old' => $linked->id, 'new' => 999999, '--write' => true])->assertFailed();

        $this->assertTrue($linked->fresh()->isActive());
    }

    public function test_a_link_is_taken_back_with_the_former_login(): void
    {
        $account = $this->account('Malý', ['user_type' => UserType::STUDENT, 'username' => 'maly-invited']);
        app(AccountLinking::class)->link($account, $this->person('Malý', ['personal_id' => self::NUMBER]));
        // What the first login takes over
        $account->update(['username' => 'maly', 'email' => 'maly@example.com']);
        $undo = ['operation' => AccountOperation::sole()->id];

        $this->artisan('cesty:accounts-undo', $undo)->assertSuccessful();
        $this->assertSame(self::NUMBER, $account->fresh()->personal_id);

        $this->artisan('cesty:accounts-undo', $undo + ['--write' => true])->assertSuccessful();
        $this->artisan('cesty:accounts-undo', $undo + ['--write' => true])->assertFailed();

        $account->refresh();
        $this->assertSame([null, UserType::STUDENT, 'maly-invited'], [$account->personal_id, $account->user_type, $account->username]);
        $this->assertNotNull(AccountOperation::sole()->undone_at);
    }

    public function test_everything_is_taken_back_from_the_newest_before_a_return_to_the_former_version(): void
    {
        $account = $this->account('Malý');
        $former = $this->person('Malý', ['status' => PritomnostUserStatus::DISABLED]);
        app(AccountLinking::class)->link($account, $former);
        app(AccountLinking::class)->link($account->fresh(), $this->person('Malý'));

        $this->artisan('cesty:accounts-undo', ['--all' => true, '--write' => true])->assertSuccessful();

        $this->assertNull($account->fresh()->personal_id);
        $this->assertSame(0, AccountOperation::whereNull('undone_at')->count());
    }

    private function account(string $surname, array $data = []): User
    {
        return User::factory()->extern()->create($data + ['last_name' => $surname, 'personal_id' => null]);
    }

    private function person(string $surname, array $data = []): PritomnostUser
    {
        return PritomnostUser::factory()->create($data + ['surname' => $surname]);
    }

    private function outputOf(string $command, array $arguments = []): string
    {
        Artisan::call($command, $arguments);

        return Artisan::output();
    }
}
