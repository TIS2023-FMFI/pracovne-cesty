<?php

namespace App\Enums;

/**
 * The expenses a receipt can be attached to (Peter, 23. 11. 2026): not the advance, which has no receipt.
 * Values are the expense names the trip form already uses.
 */
enum ReceiptKind: string
{
    case TRAVELLING = 'travelling';
    case ACCOMMODATION = 'accommodation';
    case PARTICIPATION = 'participation';
    case INSURANCE = 'insurance';
    case OTHER = 'other';

    public function inSlovak(): string
    {
        return match ($this) {
            self::TRAVELLING => 'Cestovné',
            self::ACCOMMODATION => 'Ubytovanie',
            self::PARTICIPATION => 'Vložné',
            self::INSURANCE => 'Poistenie',
            self::OTHER => 'Iné',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
