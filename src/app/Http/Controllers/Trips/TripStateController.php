<?php

namespace App\Http\Controllers\Trips;

use App\Enums\PritomnostUserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Trips\CancelTripRequest;
use App\Http\Requests\Trips\ConfirmTripRequest;
use App\Http\Requests\Trips\RequestTripCancellationRequest;
use App\Models\BusinessTrip;
use App\Models\PritomnostUser;
use App\Services\TripWorkflow;
use App\Support\TakenDaysWarning;
use Illuminate\Http\RedirectResponse;

/**
 * Moves a trip through its states: the secretariat confirms, cancels and closes it, the traveller asks to cancel it.
 */
class TripStateController extends Controller
{
    private const CONFIRMED = 'Cesta bola potvrdená, identifikátor zo systému SOFIA bol priradený.';

    private const ABSENCES_NOT_RECORDED = 'Cestu sa nepodarilo zosynchronizovať s dochádzkovým systémom.';

    private const CANCELLED = 'Cesta bola úspešne stornovaná.';

    private const ABSENCES_NOT_REMOVED = 'Stornovanú cestu sa nepodarilo odstrániť z dochádzkového systému.';

    private const CANCELLATION_REQUESTED = 'Žiadosť o storno bola úspešne odoslaná.';

    private const CLOSED = 'Stav cesty bol zmenený na Spracovaná. Na ceste už nie je možné vykonať žiadne zmeny.';

    private const NOT_LINKED_TO_ATTENDANCE = 'Cestujúci nie je prepojený s Dochádzkou, neprítomnosť počas cesty sa do nej nezapíše.';

    public function __construct(private readonly TripWorkflow $workflow) {}

    public function confirm(ConfirmTripRequest $request, BusinessTrip $trip): RedirectResponse
    {
        if ($request->linksAttendanceAccount()) {
            $absences = $this->workflow->confirmLinkingAttendance($trip, $request->identifier(), $request->attendanceNumber());
            $attendanceAccountNote = $this->attendanceAccountNote($request->attendanceNumber());
        } else {
            $absences = $this->workflow->confirm($trip, $request->identifier());
            $attendanceAccountNote = null;
        }

        $warnings = array_filter([$attendanceAccountNote, TakenDaysWarning::for($absences)]);

        return redirect()
            ->route('trip.edit', $trip)
            ->with('message', $absences->failed() ? __(self::ABSENCES_NOT_RECORDED) : __(self::CONFIRMED))
            ->with($warnings === [] ? [] : ['warning' => implode("\n", $warnings)]);
    }

    public function cancel(CancelTripRequest $request, BusinessTrip $trip): RedirectResponse
    {
        $absences = $this->workflow->cancel($trip, $request->reasonFor($trip));

        return redirect()
            ->route('trip.edit', $trip)
            ->with('message', $absences->failed() ? __(self::ABSENCES_NOT_REMOVED) : __(self::CANCELLED));
    }

    public function requestCancellation(RequestTripCancellationRequest $request, BusinessTrip $trip): RedirectResponse
    {
        $this->workflow->requestCancellation($trip, $request->reason());

        return redirect()->route('trip.edit', $trip)->with('message', __(self::CANCELLATION_REQUESTED));
    }

    public function close(BusinessTrip $trip): RedirectResponse
    {
        $this->workflow->close($trip);

        return redirect()->route('trip.edit', $trip)->with('message', __(self::CLOSED));
    }

    /**
     * Whether the traveller is linked to Pritomnost. The secretariat types the number by hand: naming its owner
     * lets a typo that hits somebody else be seen at once (task 1.3.16). Shown as a warning, which stays until
     * it is read. Until the accounts are paired in stage 2.
     */
    private function attendanceAccountNote(?string $personalNumber): string
    {
        if ($personalNumber === null) {
            return __(self::NOT_LINKED_TO_ATTENDANCE);
        }

        $owner = PritomnostUser::where('personal_id', $personalNumber)->firstOrFail();
        $note = __('Osobné číslo :number patrí v Dochádzke osobe :name.', ['number' => $personalNumber, 'name' => $owner->name.' '.$owner->surname]);

        if ($owner->status === PritomnostUserStatus::DISABLED) {
            $note .= ' '.__('Pozor: tento účet je v Dochádzke vypnutý, neprítomnosť sa vo výkaze stravného neprejaví.');
        }

        return $note;
    }
}
