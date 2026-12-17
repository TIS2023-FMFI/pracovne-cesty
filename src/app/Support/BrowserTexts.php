<?php

namespace App\Support;

/** The texts of the scripts in public/js (read there by translate.js); they are Slovak in the code like everywhere. */
final class BrowserTexts
{
    private const TEXTS = [
        'Súbor je príliš veľký.',
        'Platnosť prihlásenia vypršala. Obnovte stránku a skúste to znova.',
        'Nahrávam…',
        'Prílohu k tejto ceste už meniť nemôžete.',
        'Prílohu sa nepodarilo uložiť. Skúste to znova.',
        'Príloha bola uložená.',
        'Nový súbor nahradí doterajšiu prílohu. Pokračovať?',
        'Doklady k tejto ceste už meniť nemôžete.',
        'Doklad sa nepodarilo uložiť. Skúste to znova.',
        'Odstrániť doklad :name',
        'Odstrániť',
        'Odstrániť doklad?',
        'Máte tu rozpísané neuložené údaje z :when. Prílohu bude treba vybrať znova.',
        'Obnoviť rozpísané údaje',
        'Zahodiť',
    ];

    /** @return array<string, string> Slovak text => text in the language of the screen */
    public static function translated(): array
    {
        return array_combine(self::TEXTS, array_map(__(...), self::TEXTS));
    }
}
