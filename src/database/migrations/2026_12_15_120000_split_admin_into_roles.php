<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "Admin" used to mean the secretariat, told by the role (access) and again by the type of the account (mails).
 * Now the type says only who travels, and the roles secretariat, management and admin add permissions (2B.1).
 *
 * An account of the type "admin" becomes an employee with the role secretariat. The role admin of any other
 * account stays: that is the technical administrator. The role traveller ends, everybody may travel.
 *
 * The values are written out on purpose: the enums may change later, this migration must not.
 */
return new class extends Migration
{
    private const TYPE_EMPLOYEE = 0;

    private const TYPE_ADMIN = 4;

    private const USER_MODEL = 'App\Models\User';

    /** Numbers from here up are no staff numbers; some are shared, and in Pritomnost belong to somebody else. */
    private const FIRST_NUMBER_OUTSIDE_THE_STAFF = 10790002;

    public function up(): void
    {
        $this->refuseDoubtfulAccounts();

        DB::transaction(function () {
            $admin = $this->roleNamed('admin');
            $secretariat = $this->roleNamed('secretariat');
            $this->roleNamed('management');

            $accounts = DB::table('users')->where('user_type', self::TYPE_ADMIN)->pluck('id');
            $this->holdersOf($admin)->whereIn('model_id', $accounts)->update(['role_id' => $secretariat]);
            DB::table('users')->whereIn('id', $accounts)->update(['user_type' => self::TYPE_EMPLOYEE]);

            $this->deleteRole('traveller');
        });
    }

    /**
     * The secretariat gets the type and the role "admin" back, everybody else the role traveller. The type an account
     * had before it joined the secretariat is not known: who joined after the migration gets the type "admin" too.
     */
    public function down(): void
    {
        DB::transaction(function () {
            $admin = $this->roleNamed('admin');
            $secretariat = $this->roleNamed('secretariat');
            $traveller = $this->roleNamed('traveller');

            $accounts = $this->holdersOf($secretariat)->pluck('model_id');
            DB::table('users')->whereIn('id', $accounts)->update(['user_type' => self::TYPE_ADMIN]);
            $this->give($admin, $accounts->all());
            $this->give($traveller, DB::table('users')->whereNotIn('id', $accounts)->pluck('id')->all());

            $this->deleteRole('secretariat');
            $this->deleteRole('management');
        });
    }

    /**
     * An employee is looked up in Pritomnost by personal_id, every other type by personal_id_dochadzka. Where the
     * two lead to different people, the absences of the trips would be written to somebody else. An account of the
     * type "admin" without the role gets the mails of the secretariat but not its access: a person has to decide.
     */
    private function refuseDoubtfulAccounts(): void
    {
        $holdersOfAdmin = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'role_id')
            ->where('name', 'admin')->where('model_type', self::USER_MODEL)->select('model_id');

        $accounts = DB::table('users')->where('user_type', self::TYPE_ADMIN)
            ->where(static fn (Builder $doubt) => $doubt
                ->whereRaw('CAST(personal_id AS UNSIGNED) >= ?', [self::FIRST_NUMBER_OUTSIDE_THE_STAFF])
                ->orWhereRaw('(personal_id_dochadzka IS NOT NULL AND NOT (personal_id <=> personal_id_dochadzka))')
                ->orWhereNotIn('id', $holdersOfAdmin))
            ->orderBy('id')->pluck('id');

        if ($accounts->isNotEmpty()) {
            throw new RuntimeException('Accounts of the type "admin" with a number that is not their own or without the role "admin": '
                .$accounts->join(', ').'. Correct them first; nothing was changed.');
        }
    }

    private function roleNamed(string $name): int
    {
        $role = ['name' => $name, 'guard_name' => 'web'];

        return DB::table('roles')->where($role)->value('id')
            ?? DB::table('roles')->insertGetId($role + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function holdersOf(int $role): Builder
    {
        return DB::table('model_has_roles')->where('role_id', $role)->where('model_type', self::USER_MODEL);
    }

    /** @param  list<int>  $accounts */
    private function give(int $role, array $accounts): void
    {
        DB::table('model_has_roles')->insertOrIgnore(array_map(
            static fn (int $account) => ['role_id' => $role, 'model_type' => self::USER_MODEL, 'model_id' => $account],
            $accounts
        ));
    }

    /** The rows of its holders go with it (foreign key). */
    private function deleteRole(string $name): void
    {
        DB::table('roles')->where('name', $name)->delete();
    }
};
