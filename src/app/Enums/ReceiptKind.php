<?php

namespace App\Enums;

/**
 * The expenses a receipt can be attached to (Peter, 23. 11. 2026): not the advance, which has no receipt.
 * Values are the expense names the trip form already uses. The invoice for a conference fee paid in advance
 * (O49) is kept the same way, but before the trip, so it has its own permission.
 */
enum ReceiptKind: string
{
    case TRAVELLING = 'travelling';
    case ACCOMMODATION = 'accommodation';
    case PARTICIPATION = 'participation';
    case INSURANCE = 'insurance';
    case OTHER = 'other';
    case FEE_INVOICE = 'fee_invoice';

    public function label(): string
    {
        return match ($this) {
            self::TRAVELLING => __('Cestovné'),
            self::ACCOMMODATION => __('Ubytovanie'),
            self::PARTICIPATION => __('Vložné'),
            self::INSURANCE => __('Poistenie'),
            self::OTHER => __('Iné'),
            self::FEE_INVOICE => __('Faktúra k vložnému'),
        };
    }

    /** The BusinessTripPolicy ability that decides who adds and removes files of this kind. */
    public function managingAbility(): string
    {
        return $this === self::FEE_INVOICE ? 'manageFeeInvoice' : 'manageReceipts';
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
