<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Brings a database built from the migrations to the structure production has (task 0.4).
 *
 * Production was changed by hand (ALTER TABLEs in the README of the TIS2024-FMFI/gastro project),
 * so these structures exist there already: every step first looks whether it is needed, and on
 * production the whole migration changes nothing.
 *
 * Production names some unique indexes of business_trips differently (left over from renamed columns);
 * the indexes themselves are the same, so the names are left as they are.
 *
 * down() does nothing on purpose: on production the structures predate this migration, and removing
 * them would delete data (personal_id_dochadzka) that the application uses.
 *
 * MySQL commits every ALTER on its own, so the grantee key is replaced in two steps; if the second one
 * fails, the key is missing until the migration is run again, which then only adds it.
 */
return new class extends Migration
{
    private const SPP_SYMBOL_COLUMNS_BESIDES_THE_FIRST = ['spp_symbol_id_2', 'spp_symbol_id_3'];

    private const PRODUCTION_GRANTEE_FOREIGN_KEY = 'fk_spp_symbols_grantee';

    public function up(): void
    {
        $this->addAttendancePersonalNumberToUsers();
        $this->allowSppSymbolsWithoutAgencyAndAcronym();
        $this->requireExistingSecondAndThirdSppSymbol();
        $this->deleteSppSymbolsWithTheirGrantee();
    }

    public function down(): void
    {
        // Intentionally empty, see the class comment.
    }

    private function addAttendancePersonalNumberToUsers(): void
    {
        if (! $this->columnExists('users', 'personal_id_dochadzka')) {
            DB::statement('ALTER TABLE users ADD COLUMN personal_id_dochadzka INT NULL AFTER updated_at');
        }
    }

    private function allowSppSymbolsWithoutAgencyAndAcronym(): void
    {
        if ($this->columnIsRequired('spp_symbols', 'agency') || $this->columnIsRequired('spp_symbols', 'acronym')) {
            DB::statement(
                'ALTER TABLE spp_symbols
                    MODIFY agency VARCHAR(100) COLLATE utf8mb4_unicode_ci NULL,
                    MODIFY acronym VARCHAR(10) COLLATE utf8mb4_unicode_ci NULL'
            );
        }
    }

    private function requireExistingSecondAndThirdSppSymbol(): void
    {
        foreach (self::SPP_SYMBOL_COLUMNS_BESIDES_THE_FIRST as $column) {
            if ($this->foreignKeyName('business_trips', $column) === null) {
                DB::statement(
                    "ALTER TABLE business_trips ADD CONSTRAINT business_trips_{$column}_foreign
                        FOREIGN KEY ({$column}) REFERENCES spp_symbols (id)"
                );
            }
        }
    }

    private function deleteSppSymbolsWithTheirGrantee(): void
    {
        $productionName = self::PRODUCTION_GRANTEE_FOREIGN_KEY;
        $current = $this->foreignKeyName('spp_symbols', 'grantee');

        if ($current === $productionName) {
            return;
        }
        if ($current !== null) {
            DB::statement("ALTER TABLE spp_symbols DROP FOREIGN KEY {$current}");
        }
        DB::statement(
            "ALTER TABLE spp_symbols ADD CONSTRAINT {$productionName}
                FOREIGN KEY (grantee) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE"
        );
    }

    private function columnExists(string $table, string $column): bool
    {
        return $this->columnInfo($table, $column) !== null;
    }

    private function columnIsRequired(string $table, string $column): bool
    {
        return $this->columnInfo($table, $column)?->IS_NULLABLE === 'NO';
    }

    private function columnInfo(string $table, string $column): ?object
    {
        return DB::selectOne(
            'SELECT IS_NULLABLE FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
    }

    private function foreignKeyName(string $table, string $column): ?string
    {
        return DB::selectOne(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
                AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $column]
        )?->CONSTRAINT_NAME;
    }
};
