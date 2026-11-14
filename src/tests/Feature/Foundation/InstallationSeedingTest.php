<?php

namespace Tests\Feature\Foundation;

use App\Models\SppSymbol;
use App\Models\User;
use Database\Seeders\CodebookSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Seeder;
use Tests\DatabaseTestCase;

/**
 * `php artisan migrate --seed` on an empty database (a new installation) works and adds only
 * the reference data, no made-up SPP symbols (finding C7, task 0.4).
 */
class InstallationSeedingTest extends DatabaseTestCase
{
    public function test_seeding_a_new_installation_needs_no_user_and_adds_no_spp_symbols(): void
    {
        $this->assertSame(0, User::count());
        $this->codebooksAreAlreadyThere();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, SppSymbol::count());
    }

    /** The test database has the codebooks already; seeding them twice would only hit their unique names. */
    private function codebooksAreAlreadyThere(): void
    {
        $this->instance(CodebookSeeder::class, new class extends Seeder
        {
            public function run(): void
            {
            }
        });
    }
}
