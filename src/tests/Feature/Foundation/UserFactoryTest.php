<?php

namespace Tests\Feature\Foundation;

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class UserFactoryTest extends DatabaseTestCase
{
    public static function accountsWithRoles(): array
    {
        return [
            'employee' => ['employee', UserType::EMPLOYEE, []],
            'PhD student' => ['phdStudent', UserType::PHD_STUDENT, []],
            'student' => ['student', UserType::STUDENT, []],
            'extern' => ['extern', UserType::EXTERN, []],
            'secretariat' => ['secretariat', UserType::EMPLOYEE, ['secretariat']],
            'management' => ['management', UserType::EMPLOYEE, ['management']],
            'admin' => ['admin', UserType::EMPLOYEE, ['admin']],
        ];
    }

    #[DataProvider('accountsWithRoles')]
    public function test_type_state_creates_an_active_user_with_its_roles(
        string $state, UserType $expectedType, array $expectedRoles
    ): void {
        $user = User::factory()->{$state}()->create()->fresh();

        $this->assertSame($expectedType, $user->user_type);
        $this->assertSame(UserStatus::ACTIVE, $user->status);
        $this->assertSame($expectedRoles, $user->getRoleNames()->all());
    }

    public function test_inactive_state_deactivates_the_user(): void
    {
        $user = User::factory()->employee()->inactive()->create()->fresh();

        $this->assertSame(UserStatus::INACTIVE, $user->status);
    }
}
