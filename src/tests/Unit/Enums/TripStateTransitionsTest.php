<?php

namespace Tests\Unit\Enums;

use App\Enums\TripState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The whole state machine of a trip: every pair of states, allowed or not.
 */
class TripStateTransitionsTest extends TestCase
{
    /** @var list<array{TripState, TripState}> */
    private const ALLOWED = [
        [TripState::NEW, TripState::CONFIRMED],
        [TripState::NEW, TripState::CANCELLATION_REQUEST],
        [TripState::NEW, TripState::CANCELLED],
        [TripState::CONFIRMED, TripState::COMPLETED],
        [TripState::CONFIRMED, TripState::CANCELLATION_REQUEST],
        [TripState::CONFIRMED, TripState::CANCELLED],
        [TripState::COMPLETED, TripState::CLOSED],
        [TripState::CANCELLATION_REQUEST, TripState::CANCELLED],
    ];

    public static function everyPairOfStates(): array
    {
        $pairs = [];
        foreach (TripState::cases() as $from) {
            foreach (TripState::cases() as $to) {
                $pairs["{$from->name} to {$to->name}"] = [$from, $to, in_array([$from, $to], self::ALLOWED, true)];
            }
        }

        return $pairs;
    }

    #[DataProvider('everyPairOfStates')]
    public function test_a_trip_changes_state_only_along_the_allowed_transitions(TripState $from, TripState $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canBecome($to));
    }

    public function test_the_traveller_edits_only_a_new_trip(): void
    {
        $editable = array_filter(TripState::cases(), fn (TripState $state) => $state->allowsTravellerEdits());

        $this->assertSame([TripState::NEW], array_values($editable));
    }

    public function test_the_secretariat_corrects_every_trip_but_a_cancelled_one(): void
    {
        $refused = array_filter(TripState::cases(), fn (TripState $state) => ! $state->allowsSecretariatCorrections());

        $this->assertSame([TripState::CANCELLED], array_values($refused));
    }
}
