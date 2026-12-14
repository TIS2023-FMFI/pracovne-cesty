<?php

namespace App\Documents;

use App\Enums\ReceiptKind;
use App\Enums\TripType;
use App\Models\BusinessTrip;
use App\Models\Expense;
use App\Models\ExpenseReceipt;
use App\Models\User;
use App\Support\DocumentSettings;
use App\Support\PrintableText;
use App\Support\SlovakDate;

/**
 * Builds the content of the "Formulár cesty" document (1.6.4): every piece of data of a trip as labelled rows
 * grouped in sections, as the trip page shows them. The template only lays the rows out (Builder).
 */
final class TripFormContent
{
    private const NOT_FILLED = '—';

    private const NOT_CLAIMED = 'nenárokujem si';

    /** Expenses of the report in the order of the trip page (see offersExpense). */
    private const EXPENSES = [
        'travelling' => 'Cestovné',
        'accommodation' => 'Ubytovanie',
        'participation' => 'Vložné',
        'insurance' => 'Poistenie',
        'advance' => 'Záloha za cestu',
        'other' => 'Iné',
    ];

    private function __construct(private readonly BusinessTrip $trip, private readonly DocumentSettings $settings)
    {
    }

    public static function of(BusinessTrip $trip, DocumentSettings $settings): self
    {
        return new self($trip, $settings);
    }

    /** @return array<string, array<string, string>> section title => [label => value] */
    public function sections(): array
    {
        $sections = [
            'Cestujúci' => $this->traveller(),
            'Cesta' => $this->journey(),
            'Cieľ cesty' => $this->destination(),
            'Financovanie' => $this->financing(),
        ];
        if ($this->trip->state->hasTravellerReturned()) {
            $sections['Správa z cesty'] = $this->report();
        }

        return array_map(static fn (array $rows) => array_map(
            static fn (?string $value) => PrintableText::clean($value === null || $value === '' ? self::NOT_FILLED : $value),
            $rows
        ), $sections);
    }

    /**
     * Texts that may run longer than a page: printed as paragraphs below the tables, because a table row
     * cannot break across pages and a long conclusion would be cut off.
     *
     * @return array<string, string> title => text, only the filled ones
     */
    public function longTexts(): array
    {
        $texts = [
            'Záver správy z cesty' => $this->trip->state->hasTravellerReturned() ? $this->trip->conclusion : null,
            'Poznámka' => $this->trip->note,
        ];

        return array_map(
            static fn (string $text) => PrintableText::clean($text),
            array_filter($texts, static fn (?string $text) => $text !== null && trim($text) !== '')
        );
    }

    private function traveller(): array
    {
        $user = $this->trip->user;

        return [
            'Meno' => $user->nameWithDegrees(),
            'Osobné číslo' => PersonalNumber::on($this->trip, $this->settings),
            'Pracovisko' => $user->department,
            'Adresa' => $user->address,
        ];
    }

    private function journey(): array
    {
        $trip = $this->trip;
        $rows = [
            'Identifikátor' => $trip->sofia_id,
            'Stav' => $trip->state->inSlovak(),
            'Druh' => $trip->type->inSlovak().' cesta',
            'Začiatok' => SlovakDate::dateTime($trip->datetime_start).', '.$trip->place_start,
            'Koniec' => SlovakDate::dateTime($trip->datetime_end).', '.$trip->place_end,
            'Dopravný prostriedok' => $trip->transport?->name,
        ];
        if ($trip->type === TripType::FOREIGN) {
            $rows['Prechod hraníc tam'] = SlovakDate::dateTime($trip->datetime_border_crossing_start);
            $rows['Prechod hraníc späť'] = SlovakDate::dateTime($trip->datetime_border_crossing_end);
        }

        return $rows;
    }

    private function destination(): array
    {
        $trip = $this->trip;

        return [
            'Štát' => $trip->country?->name,
            'Miesto' => $trip->place,
            'Inštitúcia' => $trip->institution,
            'Účel' => $trip->tripPurpose?->name,
            'Špecifikácia účelu' => $trip->purpose_details,
            'Odkaz na udalosť' => $trip->event_url,
            'Príloha' => $trip->upload_name ? 'nahraná' : null,
            'Spolucestujúci' => $trip->companions->map(fn (User $user) => $user->first_name.' '.$user->last_name)->implode(', '),
        ];
    }

    private function financing(): array
    {
        $trip = $this->trip;
        if ($trip->without_reimbursement) {
            return ['Financovanie' => 'Bez náhrady'];
        }

        $rows = [
            'ŠPP prvok' => $trip->sppSymbol?->spp_symbol,
            'Číslo účtu (IBAN)' => $trip->iban,
        ];
        if ($trip->conferenceFee) {
            $rows['Vložné vopred – organizátor'] = $trip->conferenceFee->organiser_name;
            $rows['Vložné vopred – IBAN'] = $trip->conferenceFee->iban;
            $rows['Vložné vopred – suma'] = $trip->conferenceFee->amount;
        }

        return $rows;
    }

    private function report(): array
    {
        $trip = $this->trip;
        $rows = [];
        if (! $trip->without_reimbursement) {
            foreach (self::EXPENSES as $name => $label) {
                if ($this->offersExpense($name)) {
                    $rows[$label] = self::amount($trip->{$name.'Expense'});
                }
            }
            $rows['Stravné'] = $trip->meals_reimbursement ? 'nárokujem si' : self::NOT_CLAIMED;
        }
        $rows['Odhad výdavkov'] = $trip->expense_estimation;
        $rows['Doklady'] = $this->receipts();

        return $rows;
    }

    /** The same expenses the trip page offers: a prepaid fee is no expense, insurance and advance only abroad. */
    private function offersExpense(string $name): bool
    {
        return match ($name) {
            'participation' => $this->trip->conferenceFee === null,
            'insurance', 'advance' => $this->trip->type === TripType::FOREIGN,
            default => true,
        };
    }

    private static function amount(?Expense $expense): string
    {
        if ($expense === null || ! $expense->reimburse) {
            return self::NOT_CLAIMED;
        }
        $amounts = array_filter([
            $expense->amount_eur !== null && $expense->amount_eur !== '' ? $expense->amount_eur.' EUR' : null,
            $expense->amount_foreign ?: null,
        ]);

        return $amounts === [] ? self::NOT_FILLED : implode(' + ', $amounts);
    }

    private function receipts(): string
    {
        return $this->trip->receipts
            ->groupBy(fn (ExpenseReceipt $receipt) => $receipt->kind->value)
            ->map(fn ($receipts, string $kind) => ReceiptKind::from($kind)->inSlovak().': '
                .$receipts->pluck('original_name')->implode(', '))
            ->implode('; ');
    }
}
