<?php

namespace Tests\Feature\Foundation;

use App\Enums\UserType;
use Tests\TestCase;

class UserTypeTest extends TestCase
{
    public function test_a_doctoral_student_is_recognised_by_the_personal_number(): void
    {
        foreach (['10790000' => UserType::PHD_STUDENT, '10799999' => UserType::PHD_STUDENT, '10708637' => UserType::EMPLOYEE, '10800000' => UserType::EMPLOYEE, '1079' => UserType::EMPLOYEE] as $number => $type) {
            $this->assertSame($type, UserType::ofPersonalNumber((string) $number));
        }
    }

    public function test_only_the_staff_travels_without_the_compensation_agreement(): void
    {
        foreach (UserType::cases() as $type) {
            $this->assertSame([$type !== UserType::EMPLOYEE], array_unique([$type->givesAddress(), $type->hasCompensationAgreement(), $type->statesContribution()]));
        }
    }
}
