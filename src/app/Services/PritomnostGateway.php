<?php

namespace App\Services;

use App\Enums\Language;
use App\Enums\PritomnostAbsenceConfirmedStatus;
use App\Enums\PritomnostAbsenceType;
use App\Models\BusinessTrip;
use App\Models\PritomnostAbsence;
use App\Models\PritomnostUser;
use App\Models\User;
use Carbon\CarbonPeriod;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Gateway to Pritomnost, the attendance system of the faculty: the only place that writes to its database (connection
 * `dochadzka`). Writes are synchronous, so the caller learns at once whether they failed.
 */
class PritomnostGateway
{
    private const CONNECTION = 'dochadzka';

    private const START_OF_DAY = '00:00:00';

    private const END_OF_DAY = '23:59:59';

    /** Whether the person is in Pritomnost: their absences are written there and their login, name and e-mail are kept there. */
    public function knows(User $traveller): bool
    {
        return $traveller->pritomnostUser()->exists();
    }

    /**
     * Writes the absence of the traveller for every day of the trip; a vacation on such a day gives way to the trip,
     * any other absence stays and its day is reported as taken.
     */
    public function recordTripAbsences(BusinessTrip $trip, PritomnostAbsenceConfirmedStatus $confirmation): AbsenceSync
    {
        $pritomnostUser = $trip->user->pritomnostUser()->first();
        if (! $pritomnostUser) {
            return AbsenceSync::failure();
        }

        return $this->writeOrLog($trip, 'Writing the absence of a business trip to Pritomnost failed',
            fn () => $this->writeAbsences($trip, $pritomnostUser, $confirmation));
    }

    /** Removes the absences written for the trip, e.g. after it was cancelled, under whichever record of the traveller. */
    public function removeTripAbsences(BusinessTrip $trip): AbsenceSync
    {
        return $this->writeOrLog($trip, 'Removing the absence of a business trip from Pritomnost failed',
            static function () use ($trip) {
                self::absencesOf($trip)->delete();

                return AbsenceSync::removed();
            });
    }

    /** @return list<int> ids of trips */
    public function tripsWithUnapprovedAbsences(): array
    {
        return PritomnostAbsence::whereNotNull('cesty_id')
            ->where('confirmation', PritomnostAbsenceConfirmedStatus::UNCONFIRMED)->distinct()->pluck('cesty_id')->all();
    }

    /** @return bool whether anything was still waiting */
    public function approveTripAbsences(BusinessTrip $trip): bool
    {
        return self::absencesOf($trip)->where('confirmation', PritomnostAbsenceConfirmedStatus::UNCONFIRMED)
            ->update(['confirmation' => PritomnostAbsenceConfirmedStatus::CONFIRMED]) > 0;
    }

    /**
     * Writes the absences of the trip again after its dates or type changed; an approved absence stays approved.
     * All in one transaction: when the new absences cannot be written, the old ones stay.
     */
    public function moveTripAbsences(BusinessTrip $trip): AbsenceSync
    {
        return $this->writeOrLog($trip, 'Moving the absence of a business trip in Pritomnost failed',
            function () use ($trip) {
                $written = self::absencesOf($trip)->first();
                // Somebody not linked (any more) may still have absences written by the trip
                $pritomnostUser = $trip->user->pritomnostUser()->first() ?? PritomnostUser::find($written?->user_id);
                if ($pritomnostUser === null) {
                    return AbsenceSync::notNeeded();
                }

                $confirmation = $written?->confirmation ? PritomnostAbsenceConfirmedStatus::CONFIRMED : PritomnostAbsenceConfirmedStatus::UNCONFIRMED;
                self::absencesOf($trip)->delete();

                return $this->writeAbsences($trip, $pritomnostUser, $confirmation);
            });
    }

    /** By the trip, not by the person: somebody who got a new record in Pritomnost has older absences under the former one. */
    private static function absencesOf(BusinessTrip $trip): Builder
    {
        return PritomnostAbsence::where('cesty_id', $trip->id);
    }

    private function writeAbsences(BusinessTrip $trip, PritomnostUser $pritomnostUser, PritomnostAbsenceConfirmedStatus $confirmation): AbsenceSync
    {
        $startDate = $trip->datetime_start;
        $endDate = $trip->datetime_end;
        $dateRange = CarbonPeriod::create($startDate->copy()->startOfDay(), '1 day', $endDate->copy()->startOfDay());

        $takenDays = [];

        foreach ($dateRange as $date) {
            $existingAbsence = PritomnostAbsence::where([
                'user_id' => $pritomnostUser->id,
                'date_time' => $date->format('Y-m-d'),
            ])->first();

            if ($existingAbsence && $existingAbsence->type == PritomnostAbsenceType::VACATION) {
                $existingAbsence->delete();
                $existingAbsence = null;
            }

            // Changing the dates of a trip not yet confirmed has already written its absences
            if ($existingAbsence?->cesty_id === $trip->id) {
                continue;
            }

            if ($existingAbsence) {
                $takenDays[] = $date;

                continue;
            }

            PritomnostAbsence::create([
                'user_id' => $pritomnostUser->id,
                'date_time' => $date->format('Y-m-d'),
                'from_time' => $date->isSameDay($startDate) ? $startDate->format('H:i:s') : self::START_OF_DAY,
                'to_time' => $date->isSameDay($endDate) ? $endDate->format('H:i:s') : self::END_OF_DAY,
                'description' => Language::SLOVAK->during($trip->type->label(...)).' pracovná cesta '.$trip->place,
                'type' => PritomnostAbsenceType::BUSINESS_TRIP,
                'confirmation' => $confirmation,
                'cesty_id' => $trip->id,
                // Other values are not defined
            ]);
        }

        return AbsenceSync::written($takenDays);
    }

    /**
     * Runs the write in one transaction of Pritomnost; a failure is logged with the trip and reported.
     *
     * @param  callable(): AbsenceSync  $write
     */
    private function writeOrLog(BusinessTrip $trip, string $failureMessage, callable $write): AbsenceSync
    {
        try {
            return DB::connection(self::CONNECTION)->transaction($write);
        } catch (Exception $e) {
            Log::error($failureMessage, ['exception' => $e, 'trip_id' => $trip->id]);

            return AbsenceSync::failure();
        }
    }
}
