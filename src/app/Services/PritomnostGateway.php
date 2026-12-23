<?php

namespace App\Services;

use App\Enums\Language;
use App\Enums\PritomnostAbsenceConfirmedStatus;
use App\Enums\PritomnostAbsenceType;
use App\Enums\PritomnostUserStatus;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Exceptions\PritomnostAccountNeedsLinking;
use App\Models\BusinessTrip;
use App\Models\PritomnostAbsence;
use App\Models\PritomnostUser;
use App\Models\User;
use Carbon\CarbonPeriod;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Gateway to Pritomnost, the attendance system of the faculty: the only place that writes to its database (connection
 * `dochadzka`) or takes accounts over from it. Writes are synchronous, so the caller learns at once whether they failed.
 */
class PritomnostGateway
{
    private const CONNECTION = 'dochadzka';

    /** Personal numbers from here up are placeholders the application hands out; such accounts are not taken over. */
    private const FIRST_PLACEHOLDER_PERSONAL_ID = 10790002;

    private const START_OF_DAY = '00:00:00';

    private const END_OF_DAY = '23:59:59';

    /**
     * Brings the account with the given username in line with Pritomnost, or creates it from there.
     *
     * @return bool whether Pritomnost knows the username
     *
     * @throws PritomnostAccountNeedsLinking when the account would be new but its e-mail belongs to another account
     */
    public function syncUser(string $username): bool
    {
        $cestyDatabase = config('database.connections.cesty.database');
        $dochadzkaDatabase = config('database.connections.dochadzka.database');

        // Use LEFT JOIN to check if the user exists in the Cesty database
        $userToSync = PritomnostUser::leftJoin(
            "{$cestyDatabase}.users",
            "{$cestyDatabase}.users.personal_id", '=', "{$dochadzkaDatabase}.users.personal_id"
        )
            ->where("{$dochadzkaDatabase}.users.username", $username)
            ->where("{$dochadzkaDatabase}.users.personal_id", '<', self::FIRST_PLACEHOLDER_PERSONAL_ID)
            ->select("{$dochadzkaDatabase}.users.*", "{$cestyDatabase}.users.id as cesty_user_id")
            ->first();

        if (! $userToSync) {
            return false;
        }

        if ($userToSync->cesty_user_id) {
            $this->updateAccountFrom($userToSync);
        } else {
            $this->createAccountFrom($userToSync);
        }

        return true;
    }

    /** Whether the login takes the name, e-mail and password over from Pritomnost, so that they are changed only there. */
    public function keepsAccountOf(User $person): bool
    {
        return $person->personal_id !== null
            && PritomnostUser::where('personal_id', $person->personal_id)
                ->where('personal_id', '<', self::FIRST_PLACEHOLDER_PERSONAL_ID)->exists();
    }

    /** Whether the personal number is a placeholder of the application, not a number of the staff. */
    public static function isHandedOut(?string $personalNumber): bool
    {
        return (int) $personalNumber >= self::FIRST_PLACEHOLDER_PERSONAL_ID;
    }

    /** Whether the traveller has an account in Pritomnost, so that their absences can be written there. */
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

    /** Removes the absences written for the trip, e.g. after it was cancelled. */
    public function removeTripAbsences(BusinessTrip $trip): AbsenceSync
    {
        $pritomnostUser = $trip->user->pritomnostUser()->first();
        if (! $pritomnostUser) {
            return AbsenceSync::failure();
        }

        return $this->writeOrLog($trip, 'Removing the absence of a business trip from Pritomnost failed',
            function () use ($trip, $pritomnostUser) {
                $this->deleteAbsences($trip, $pritomnostUser);

                return AbsenceSync::removed();
            });
    }

    /**
     * Writes the absences of the trip again after its dates or type changed; an approved absence stays approved.
     * All in one transaction: when the new absences cannot be written, the old ones stay.
     */
    public function moveTripAbsences(BusinessTrip $trip): AbsenceSync
    {
        $pritomnostUser = $trip->user->pritomnostUser()->first();
        if (! $pritomnostUser) {
            return AbsenceSync::failure();
        }

        $existingAbsence = PritomnostAbsence::where([
            'user_id' => $pritomnostUser->id,
            'cesty_id' => $trip->id,
        ])->first();

        $confirmation = $existingAbsence?->confirmation
            ? PritomnostAbsenceConfirmedStatus::CONFIRMED
            : PritomnostAbsenceConfirmedStatus::UNCONFIRMED;

        return $this->writeOrLog($trip, 'Moving the absence of a business trip in Pritomnost failed',
            function () use ($trip, $pritomnostUser, $confirmation) {
                $this->deleteAbsences($trip, $pritomnostUser);

                return $this->writeAbsences($trip, $pritomnostUser, $confirmation);
            });
    }

    private function updateAccountFrom(PritomnostUser $userToSync): void
    {
        // Through the model, so that a changed name or e-mail is recorded in the history
        User::findOrFail($userToSync->cesty_user_id)->forceFill([
            'personal_id' => $userToSync->personal_id,
            'username' => $userToSync->username,
            'password' => $userToSync->password,
            'first_name' => $userToSync->name,
            'last_name' => $userToSync->surname,
            'email' => $userToSync->email,
            'last_login' => $userToSync->last_login,
            // Other values are not defined
        ])->save();
    }

    /** @throws PritomnostAccountNeedsLinking */
    private function createAccountFrom(PritomnostUser $userToSync): void
    {
        $this->refuseSecondAccountForEmail($userToSync->email, $userToSync->personal_id);

        $newUser = User::create([
            'personal_id' => $userToSync->personal_id,
            'username' => $userToSync->username,
            'password' => $userToSync->password,
            'first_name' => $userToSync->name,
            'last_name' => $userToSync->surname,
            'email' => $userToSync->email,
            'status' => $userToSync->status->value > PritomnostUserStatus::DISABLED->value ? UserStatus::ACTIVE : UserStatus::INACTIVE,
            'last_login' => $userToSync->last_login,
            // Other values are not defined
        ]);

        $newUser->user_type = UserType::EMPLOYEE;
        $newUser->save();
    }

    /**
     * The unique key on users.email ignores case, so the lookup does too: "Radovan.Gregor@" from Pritomnost
     * finds the invited account "radovan.gregor@", which would otherwise end in a duplicate-key error.
     *
     * @throws PritomnostAccountNeedsLinking
     */
    private function refuseSecondAccountForEmail(string $email, string $pritomnostPersonalId): void
    {
        $existingAccountId = User::where('email', $email)->value('id');

        if ($existingAccountId !== null) {
            throw new PritomnostAccountNeedsLinking($pritomnostPersonalId, (int) $existingAccountId);
        }
    }

    private function deleteAbsences(BusinessTrip $trip, PritomnostUser $pritomnostUser): void
    {
        PritomnostAbsence::where('user_id', $pritomnostUser->id)
            ->whereNotNull('cesty_id')
            ->where('cesty_id', $trip->id)
            ->delete();
    }

    private function writeAbsences(BusinessTrip $trip, PritomnostUser $pritomnostUser, PritomnostAbsenceConfirmedStatus $confirmation): AbsenceSync
    {
        $startDate = $trip->datetime_start;
        $endDate = $trip->datetime_end;
        $dateRange = CarbonPeriod::create($startDate->copy()->startOfDay(), '1 day', $endDate->copy()->startOfDay());

        $recordedDays = [];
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
                $recordedDays[] = $date;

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
            $recordedDays[] = $date;
        }

        return AbsenceSync::written($recordedDays, $takenDays);
    }

    /**
     * Runs the write in one transaction of Pritomnost; a failure is logged with the trip and reported.
     *
     * @param  callable(): AbsenceSync  $write
     */
    private function writeOrLog(BusinessTrip $trip, string $failureMessage, callable $write): AbsenceSync
    {
        $connection = DB::connection(self::CONNECTION);
        $connection->beginTransaction();

        try {
            $absences = $write();
            $connection->commit();
        } catch (Exception $e) {
            $connection->rollBack();
            Log::error($failureMessage, ['exception' => $e, 'trip_id' => $trip->id]);

            return AbsenceSync::failure();
        }

        return $absences;
    }
}
