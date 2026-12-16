<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Tests\DatabaseTestCase;

/** The numbers shared by students and by externs are no link to Pritomnost, where one of them belongs to a real person (2C, P2). */
class ClearPlaceholderPersonalNumbersTest extends DatabaseTestCase
{
    public function test_placeholders_are_cleared_and_come_back_with_the_rollback(): void
    {
        $student = User::factory()->student()->create(['personal_id' => '10790002']);
        $extern = User::factory()->extern()->create(['personal_id' => '10790004']);
        $employee = User::factory()->employee()->create(['personal_id' => '4321']);
        $linkedSince = User::factory()->student()->create(['personal_id' => '10790002']);

        $this->migration()->up();

        $this->assertSame([null, null, '4321'], [$student->fresh()->personal_id, $extern->fresh()->personal_id, $employee->fresh()->personal_id]);

        $linkedSince->update(['personal_id' => '10790031']);
        $this->migration()->down();

        $this->assertSame(['10790002', '10790004', '4321', '10790031'], [$student->fresh()->personal_id, $extern->fresh()->personal_id,
            $employee->fresh()->personal_id, $linkedSince->fresh()->personal_id]);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_17_110000_clear_placeholder_personal_numbers.php');
    }
}
