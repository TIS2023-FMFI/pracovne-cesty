<?php

namespace App\Enums;

enum UserType: int
{
    case EMPLOYEE = 0;
    case PHD_STUDENT = 1;
    case STUDENT = 2;
    case EXTERN = 3;

    public function label(): string
    {
        return match ($this) {
            self::EMPLOYEE => __('Zamestnanec'),
            self::PHD_STUDENT => __('Doktorand'),
            self::STUDENT => __('Študent'),
            self::EXTERN => __('Externista'),
        };
    }

    /** The traveller fills in their address, which the Compensation Agreement prints. */
    public function givesAddress(): bool
    {
        return $this->isFromOutside();
    }

    /** The trip is covered by the Compensation Agreement. */
    public function hasCompensationAgreement(): bool
    {
        return $this->isFromOutside();
    }

    /** The traveller states what the trip brings to the faculty. */
    public function statesContribution(): bool
    {
        return $this->isFromOutside();
    }

    /** The password is kept here; everybody else changes it in Pritomnost. */
    public function resetsPasswordHere(): bool
    {
        return $this->isFromOutside();
    }

    /** People from outside the staff. The questions above share the answer for now, not the reason. */
    private function isFromOutside(): bool
    {
        return match ($this) {
            self::EMPLOYEE, self::PHD_STUDENT => false,
            self::STUDENT, self::EXTERN => true,
        };
    }
}
