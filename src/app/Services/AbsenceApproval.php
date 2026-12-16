<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\TripState;
use App\Models\AuditEntry;
use App\Models\BusinessTrip;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** The absences of trips that wait in Pritomnost for the head of the department (Application Service). */
final readonly class AbsenceApproval
{
    /** The gate of who approves: the person set in the document settings, whatever role they have or have not. */
    public const GATE = 'approve-absences';

    /** Column name of the approval in the history of the trip. */
    public const IN_HISTORY = 'absences_approved';

    /** Older trips left without an approval are not asked for any more. */
    private const ASKED_DAYS_AFTER_TRIP = 30;

    /** A planned trip is not confirmed yet, and one to be cancelled needs no approval. */
    private const STATES = [TripState::CONFIRMED, TripState::COMPLETED, TripState::CLOSED];

    public function __construct(private PritomnostGateway $pritomnost) {}

    public static function isApprover(User $person): bool
    {
        return $person->personal_id !== null && $person->personal_id === Staff::absenceApproverPersonalId();
    }

    /** @return Collection<int, BusinessTrip> the trips that wait, by their start */
    public function waiting(): Collection
    {
        return BusinessTrip::with(['user', 'country'])
            ->whereKey($this->pritomnost->tripsWithUnapprovedAbsences())
            ->whereIn('state', self::STATES)
            ->where('datetime_end', '>=', today()->subDays(self::ASKED_DAYS_AFTER_TRIP))
            ->orderBy('datetime_start')->orderBy('id')->get();
    }

    /**
     * @param  list<int>  $tripIds  those that do not wait (any more) are left alone
     * @return int how many trips were approved
     */
    public function approve(array $tripIds, User $approver): int
    {
        $trips = $this->waiting()->whereIn('id', $tripIds);
        foreach ($trips as $trip) {
            $this->pritomnost->approveTripAbsences($trip);
            AuditEntry::create([
                'auditable_type' => $trip->getMorphClass(), 'auditable_id' => $trip->id, 'user_id' => $approver->id,
                'action' => AuditAction::CHANGED, 'column_name' => self::IN_HISTORY, 'old_value' => '0', 'new_value' => '1',
            ]);
        }

        return $trips->count();
    }
}
