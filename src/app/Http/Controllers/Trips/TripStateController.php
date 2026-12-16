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

    private const NOT_IN_PRITOMNOST = 'Cestujúci nie je prepojený s Prítomnosťou, neprítomnosť počas cesty sa do nej nezapíše.';

    private const DISABLED_IN_PRITOMNOST = 'Účet cestujúceho je v Prítomnosti vypnutý, neprítomnosť sa vo výkaze stravného neprejaví.';

    public function __construct(private readonly TripWorkflow $workflow) {}

    public function confirm(ConfirmTripRequest $request, BusinessTrip $trip): RedirectResponse
    {
        $absences = $this->workflow->confirm($trip, $request->identifier());
        $warnings = array_filter([$this->noteOnLink($trip->user->pritomnostUser), TakenDaysWarning::for($absences)]);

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

    private function noteOnLink(?PritomnostUser $traveller): ?string
    {
        return match (true) {
            $traveller === null => __(self::NOT_IN_PRITOMNOST),
            $traveller->status === PritomnostUserStatus::DISABLED => __(self::DISABLED_IN_PRITOMNOST),
            default => null,
        };
    }
}
