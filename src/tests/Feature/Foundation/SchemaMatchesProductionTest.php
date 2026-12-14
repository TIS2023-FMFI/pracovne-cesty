<?php

namespace Tests\Feature\Foundation;

use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

/**
 * A database built from the migrations has what the production database has (task 0.4).
 *
 * Production was changed by hand over the years (ALTER TABLEs listed in the README of the
 * TIS2024-FMFI/gastro project); its structure was dumped on 14. 11. 2026. These are the
 * differences that dump showed against the migrations, apart from index names.
 */
class SchemaMatchesProductionTest extends DatabaseTestCase
{
    public function test_users_have_the_personal_number_in_the_attendance_system(): void
    {
        $this->assertSame(
            ['DATA_TYPE' => 'int', 'IS_NULLABLE' => 'YES'],
            $this->column('users', 'personal_id_dochadzka')
        );
    }

    public function test_the_agency_and_the_acronym_of_an_spp_symbol_may_be_empty(): void
    {
        $this->assertSame('YES', $this->column('spp_symbols', 'agency')['IS_NULLABLE']);
        $this->assertSame('YES', $this->column('spp_symbols', 'acronym')['IS_NULLABLE']);
    }

    public function test_the_second_and_third_spp_symbol_of_a_trip_must_exist(): void
    {
        $this->assertSame('spp_symbols', $this->foreignKeyOf('business_trips', 'spp_symbol_id_2')['REFERENCED_TABLE_NAME']);
        $this->assertSame('spp_symbols', $this->foreignKeyOf('business_trips', 'spp_symbol_id_3')['REFERENCED_TABLE_NAME']);
    }

    public function test_an_spp_symbol_goes_with_its_grantee_as_in_production(): void
    {
        $this->assertSame(
            [
                'CONSTRAINT_NAME' => 'fk_spp_symbols_grantee',
                'REFERENCED_TABLE_NAME' => 'users',
                'DELETE_RULE' => 'CASCADE',
                'UPDATE_RULE' => 'CASCADE',
            ],
            $this->foreignKeyOf('spp_symbols', 'grantee')
        );
    }

    public function test_aligning_again_changes_nothing_as_on_production(): void
    {
        $alignment = require database_path('migrations/2026_11_14_100000_align_schema_with_production.php');

        $before = $this->alignedStructure();
        $alignment->up();

        $this->assertSame($before, $this->alignedStructure());
    }

    /** Everything the alignment touches: the columns and the foreign keys of the three tables. */
    private function alignedStructure(): array
    {
        $tables = ['users', 'spp_symbols', 'business_trips'];
        $rowsOf = static fn (string $sql): array => array_map(static fn (object $row) => (array) $row, DB::select($sql, $tables));

        return [
            $rowsOf(
                'SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLLATION_NAME FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?, ?) ORDER BY TABLE_NAME, COLUMN_NAME'
            ),
            $rowsOf(
                'SELECT TABLE_NAME, CONSTRAINT_NAME, DELETE_RULE, UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
                  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?, ?) ORDER BY TABLE_NAME, CONSTRAINT_NAME'
            ),
        ];
    }

    /** @return array{DATA_TYPE: string, IS_NULLABLE: string} */
    private function column(string $table, string $column): array
    {
        $row = DB::selectOne(
            'SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
        $this->assertNotNull($row, "Column {$table}.{$column} is missing.");

        return (array) $row;
    }

    /** @return array{CONSTRAINT_NAME: string, REFERENCED_TABLE_NAME: string, DELETE_RULE: string, UPDATE_RULE: string} */
    private function foreignKeyOf(string $table, string $column): array
    {
        $row = DB::selectOne(
            'SELECT k.CONSTRAINT_NAME, k.REFERENCED_TABLE_NAME, r.DELETE_RULE, r.UPDATE_RULE
               FROM information_schema.KEY_COLUMN_USAGE k
               JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                 ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
              WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ? AND k.COLUMN_NAME = ?',
            [$table, $column]
        );
        $this->assertNotNull($row, "Column {$table}.{$column} has no foreign key.");

        return (array) $row;
    }
}
