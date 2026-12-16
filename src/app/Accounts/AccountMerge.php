<?php

namespace App\Accounts;

use App\Enums\AccountOperationType;
use App\Enums\UserStatus;
use App\Models\AccountOperation;
use App\Models\BusinessTrip;
use App\Models\SppSymbol;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Gives everything of the old account of a person to their new one and deactivates the old one. Who did what in the
 * history, the receipts and the documents keeps naming the old account. Everything moved is kept, so that it can be taken back.
 */
final class AccountMerge
{
    /** Copied when the new account has none. */
    private const FILLED_IN = ['address', 'iban', 'academic_degrees', 'academic_degrees_after'];

    public function merge(User $old, User $new): AccountOperation
    {
        return DB::transaction(static function () use ($old, $new) {
            $trips = self::changeEach(BusinessTrip::where('user_id', $old->id), 'user_id', $new->id);
            $symbols = self::changeEach(SppSymbol::where('grantee', $old->id), 'grantee', $new->id);

            $accompanied = self::tripsAccompaniedBy($old);
            // Nobody accompanies twice, nor their own trip
            $taken = self::tripsAccompaniedBy($new)->merge($new->businessTrips()->pluck('id'));
            self::changeCompanion($accompanied->diff($taken)->all(), $old->id, $new->id);
            self::removeCompanion($accompanied->intersect($taken)->all(), $old->id);

            $newAccompanied = self::tripsAccompaniedBy($new)->intersect($trips)->values()->all();
            self::removeCompanion($newAccompanied, $new->id);

            $filled = array_filter($old->only(self::FILLED_IN), static fn (mixed $value, string $column) => filled($value) && blank($new->{$column}), ARRAY_FILTER_USE_BOTH);
            $filledBefore = array_intersect_key($new->getAttributes(), $filled);
            $new->update($filled);

            $operation = AccountOperation::create([
                'type' => AccountOperationType::MERGE,
                'account_id' => $new->id,
                'details' => [
                    'old_account' => $old->id, 'old_status' => $old->status->value, 'trips' => $trips, 'spp_symbols' => $symbols,
                    'accompanied_moved' => $accompanied->diff($taken)->values()->all(),
                    'accompanied_removed' => $accompanied->intersect($taken)->values()->all(), 'filled_before' => $filledBefore,
                    'accompanied_by_new_removed' => $newAccompanied,
                ],
            ]);
            $old->update(['status' => UserStatus::INACTIVE]);

            return $operation;
        });
    }

    public function undo(AccountOperation $operation): void
    {
        $details = $operation->details;
        $newId = $operation->account_id;
        $oldId = $details['old_account'];

        self::changeEach(BusinessTrip::where('user_id', $newId)->whereKey($details['trips']), 'user_id', $oldId);
        self::changeEach(SppSymbol::where('grantee', $newId)->whereKey($details['spp_symbols']), 'grantee', $oldId);
        self::changeCompanion($details['accompanied_moved'], $newId, $oldId);
        self::addCompanion($details['accompanied_removed'], $oldId);
        self::addCompanion($details['accompanied_by_new_removed'], $newId);

        $old = User::findOrFail($oldId);
        // What the person has changed since the merge stays
        $operation->account->update(array_filter($details['filled_before'],
            static fn (string $column) => $operation->account->{$column} === $old->{$column}, ARRAY_FILTER_USE_KEY));
        $old->update(['status' => $details['old_status']]);
    }

    /** One by one, so that the history records it. @return list<int> the changed records */
    private static function changeEach($query, string $column, int $value): array
    {
        return $query->get()->each(static fn ($record) => $record->update([$column => $value]))->modelKeys();
    }

    private static function tripsAccompaniedBy(User $person)
    {
        return DB::table('business_trip_companions')->where('user_id', $person->id)->pluck('business_trip_id');
    }

    private static function changeCompanion(array $trips, int $from, int $to): void
    {
        DB::table('business_trip_companions')->whereIn('business_trip_id', $trips)->where('user_id', $from)->update(['user_id' => $to]);
    }

    private static function addCompanion(array $trips, int $person): void
    {
        BusinessTrip::whereKey($trips)->get()->each(static fn (BusinessTrip $trip) => $trip->companions()->syncWithoutDetaching([$person]));
    }

    private static function removeCompanion(array $trips, int $person): void
    {
        DB::table('business_trip_companions')->whereIn('business_trip_id', $trips)->where('user_id', $person)->delete();
    }
}
