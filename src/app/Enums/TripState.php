<?php

namespace App\Enums;

enum TripState: int
{
    // Business trip is submitted
    case NEW = 0;

    // Business trip is confirmed by a secretariat
    case CONFIRMED = 1;

    // The business trip happens

    // Upon returning from the trip,
    // the traveller can update trip details

    // Trip details are updated

    // Trip editing is finalized
    case COMPLETED = 2;

    // A secretariat does an accounting for the trip

    // Trip is closed as processed
    case CLOSED = 3;

    // In case of a cancellation prior to the trip happening

    // The traveller has requested a cancellation of the trip
    case CANCELLATION_REQUEST = 4;

    // Trip cancellation is approved by a secretariat
    case CANCELLED = 5;

    /**
     * The state machine of a trip: the states each state may change to. A state that is no key changes no more.
     *
     * @var array<int, list<TripState>>
     */
    private const TRANSITIONS = [
        self::NEW->value => [self::CONFIRMED, self::CANCELLATION_REQUEST, self::CANCELLED],
        self::CONFIRMED->value => [self::COMPLETED, self::CANCELLATION_REQUEST, self::CANCELLED],
        self::COMPLETED->value => [self::CLOSED],
        self::CANCELLATION_REQUEST->value => [self::CANCELLED],
    ];

    public function inSlovak(): string
    {
        return match ($this) {
            self::NEW => 'Nová',
            self::CONFIRMED => 'Potvrdená',
            self::COMPLETED => 'Ukončená',
            self::CLOSED => 'Spracovaná',
            self::CANCELLATION_REQUEST => 'Žiadosť o stornovanie',
            self::CANCELLED => 'Stornovaná',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::NEW => 'Cesta je v stave Nová. To znamená, že sekretariát ju ešte nepotvrdil.',

            self::CONFIRMED => 'Cesta je v stave Potvrdená.
                                Sekretariát ju potvrdil a zaevidoval, ceste pridelil číselný identifikátor.
                                Teraz je možné aktualizovať niektoré z dávnejšie uvedených údajov. Ak nechcete vykonať žiadne zmeny, údaje iba potvrďte.
                                Vykonajte tak až po absolvovaní cesty, keď si budete istý presnosťou týchto údajov. Zároveň doplňte údaje o výdavkoch a výsledkoch cesty.',

            self::COMPLETED => 'Cesta je v stave Ukončená.
                                Sú pri nej zaevidované všetky potrebné údaje.
                                Čaká sa na kontrolu sekretariátom.',

            self::CLOSED => 'Cesta je v stave Spracovaná.
                             Sekretariát skontroloval a zaevidoval všetky údaje.',

            self::CANCELLATION_REQUEST => 'Pre cestu bola odoslaná žiadosť o stornovanie.
                                           Čaká sa na jej potvrdenie sekretariátom.',

            self::CANCELLED => 'Cesta je v stave Stornovaná. Nedajú sa v nej vykonávať žiadne ďalšie zmeny.',
        };
    }

    /** Whether a trip in this state may change to the given one. */
    public function canBecome(TripState $next): bool
    {
        return in_array($next, self::TRANSITIONS[$this->value] ?? [], true);
    }

    /** The traveller may change the planned trip only until the secretariat confirms it. */
    public function allowsTravellerEdits(): bool
    {
        return $this === self::NEW;
    }

    /** A cancelled trip stays as it was; a closed one only the secretariat may still correct (O21). */
    public function allowsSecretariatCorrections(): bool
    {
        return ! $this->isFinal() || $this === self::CLOSED;
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::NEW, self::CONFIRMED, self::COMPLETED, self::CANCELLATION_REQUEST => false,
            self::CLOSED, self::CANCELLED => true,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            TripState::NEW => 'sun',
            TripState::CONFIRMED => 'file-circle-question',
            TripState::COMPLETED => 'file-circle-check',
            TripState::CLOSED => 'circle-check',
            TripState::CANCELLATION_REQUEST => 'file-circle-xmark',
            TripState::CANCELLED => 'circle-xmark',
        };
    }

    public function iconColor(): string
    {
        return match ($this) {
            TripState::NEW => '#ffb000',
            TripState::CONFIRMED => '#00baff',
            TripState::COMPLETED => '#00a000',
            TripState::CLOSED => '#575757',
            TripState::CANCELLATION_REQUEST => '#FF0000',
            TripState::CANCELLED => '#d9390c',
        };
    }

    /** Black or white, whichever reads better (WCAG contrast of at least 4.5) on iconColor(). */
    public function labelTextColor(): string
    {
        return match ($this) {
            TripState::NEW, TripState::CONFIRMED, TripState::COMPLETED, TripState::CANCELLATION_REQUEST => '#000000',
            TripState::CLOSED, TripState::CANCELLED => '#ffffff',
        };
    }

    public function hasTravellerReturned(): bool
    {
        return match ($this) {
            self::NEW, self::CANCELLATION_REQUEST, self::CANCELLED => false,
            self::CONFIRMED, self::COMPLETED, self::CLOSED => true,
        };
    }
}
