<?php

namespace App\Support;

use App\Documents\PersonalNumber;
use App\Models\DocumentSetting;
use Illuminate\Support\Str;

/**
 * Organisation details printed on the documents (audit 9.4). Every detail has a name, a label for the
 * secretariat's screen and the value the templates had built in, which applies until somebody changes it,
 * so production needs no data migration. Templates get the values under camelCase names (universityName …).
 */
final class DocumentSettings
{
    /** key => [label, built-in value] */
    public const FIELDS = [
        'university_name' => ['Univerzita', 'Univerzita Komenského v Bratislave'],
        'faculty_name' => ['Fakulta', 'Fakulta matematiky, fyziky a informatiky'],
        'address_street' => ['Adresa – ulica', 'Mlynská dolina'],
        'address_city' => ['Adresa – PSČ a obec', '842 48 Bratislava'],
        'internal_regulation' => ['Vnútorný predpis (Kontrolný list)', '1/2023'],
        'account_domestic' => ['Účet – tuzemská cesta (Dohoda)', '631001'],
        'account_foreign' => ['Účet – zahraničná cesta (Dohoda)', '631002'],
        'funding_source' => ['Zdroj financovania (ak ho ŠPP prvok nemá vlastný)', '111'],
        'vat_rate' => ['Sadzba DPH v % (Kontrolný list)', '23'],
        'organisational_unit' => ['Organizačný útvar (Platobný príkaz)', 'Katedra aplikovanej informatiky'],
        'personal_number_student' => ['Osobné číslo – študenti a doktorandi', '10790002'],
        'personal_number_extern' => ['Osobné číslo – externisti', '10790004'],
    ];

    private const TEXT_RULE = 'required|string|max:255';

    /** As long as the field of the trip form. */
    private const PERSONAL_NUMBER_RULE = 'required|string|max:'.PersonalNumber::MAX_LENGTH;

    /** Settings that are not free text; a VAT rate typed as "23 %" would print "23 % % DPH". */
    private const RULES = [
        'vat_rate' => 'required|numeric|between:0,100',
        'personal_number_student' => self::PERSONAL_NUMBER_RULE,
        'personal_number_extern' => self::PERSONAL_NUMBER_RULE,
    ];

    private const LABEL = 0;

    private const BUILT_IN = 1;

    /** @param array<string, string> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function current(): self
    {
        $stored = DocumentSetting::whereIn('key', array_keys(self::FIELDS))->pluck('value', 'key')->all();
        $builtIn = array_map(static fn (array $field) => $field[self::BUILT_IN], self::FIELDS);

        return new self(array_replace($builtIn, $stored));
    }

    /** @param array<string, string> $values validated, keyed like FIELDS */
    public static function store(array $values): void
    {
        foreach (array_intersect_key($values, self::FIELDS) as $key => $value) {
            DocumentSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    public static function rule(string $key): string
    {
        return self::RULES[$key] ?? self::TEXT_RULE;
    }

    public static function label(string $key): string
    {
        return self::FIELDS[$key][self::LABEL];
    }

    public function value(string $key): string
    {
        return $this->values[$key];
    }

    /** @return array<string, string> universityName => …, for the LaTeX templates */
    public function forTemplates(): array
    {
        $named = [];
        foreach ($this->values as $key => $value) {
            $named[Str::camel($key)] = $value;
        }

        return $named;
    }
}
