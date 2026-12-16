<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Reference data the application cannot work without: codebooks, signatories and access roles.
 * Depends on no other data, so it is also what the automated tests start from.
 */
class CodebookSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            CountrySeeder::class,
            TransportSeeder::class,
            ContributionSeeder::class,
            TripPurposeSeeder::class,
            StaffSeeder::class,
            RoleAndPermissionSeeder::class,
        ]);
        $this->addEnglishNames();
    }

    private function addEnglishNames(): void
    {
        foreach (require database_path('data/english_codebook_names.php') as $codebook => $names) {
            foreach ($names as $name => $nameEn) {
                DB::table($codebook)->where('name', $name)->update(['name_en' => $nameEn]);
            }
        }
    }
}
