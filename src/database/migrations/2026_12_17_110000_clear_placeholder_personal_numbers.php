<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Accounts from an invitation used to share a placeholder instead of a personal number. The number is the link to
 * Pritomnost, where one of the placeholders belongs to a real person, so the placeholders must be gone before anybody
 * logs in. The official forms print the shared numbers from the document settings.
 */
return new class extends Migration
{
    private const PLACEHOLDERS = ['10790002', '10790004'];

    private const OPERATION = 'clear-placeholders';

    public function up(): void
    {
        DB::transaction(static function () {
            $accounts = DB::table('users')->whereIn('personal_id', self::PLACEHOLDERS)->pluck('personal_id', 'id');
            if ($accounts->isEmpty()) {
                return;
            }

            DB::table('account_operations')->insert(['type' => self::OPERATION, 'details' => json_encode(['numbers' => (object) $accounts->all()])]);
            DB::table('users')->whereIn('id', $accounts->keys())->update(['personal_id' => null]);
        });
    }

    public function down(): void
    {
        // The next step of the rollback drops the table, and with it the only way to take the links back
        if (DB::table('account_operations')->where('type', '!=', self::OPERATION)->whereNull('undone_at')->exists()) {
            throw new RuntimeException('First run: php artisan cesty:accounts-undo --all --write');
        }

        DB::transaction(static function () {
            foreach (DB::table('account_operations')->where('type', self::OPERATION)->get() as $operation) {
                foreach (json_decode($operation->details, true)['numbers'] as $id => $number) {
                    // Who got a real number since then keeps it
                    DB::table('users')->where('id', $id)->whereNull('personal_id')->update(['personal_id' => $number]);
                }
                DB::table('account_operations')->delete($operation->id);
            }
        });
    }
};
