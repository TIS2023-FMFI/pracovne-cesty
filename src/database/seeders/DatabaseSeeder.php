<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Run in the hierarchical order
        $this->call([
            // Factory-less. Only reference data: the sample SPP symbols of SppSymbolSeeder need a grantee
            // (a user) and belong to made-up data, not to a new installation (finding C7).
            CodebookSeeder::class,

            // For development only

            // With factories
            // Without foreign references

            // InvitationLinkSeeder::class,
            // ConferenceFeeSeeder::class,
            // ExpenseSeeder::class,
            // UserSeeder::class,

            // With foreign references

            // ReimbursementSeeder::class,
            // BusinessTripSeeder::class,
            // TripContributionSeeder::class
        ]);
    }
}
