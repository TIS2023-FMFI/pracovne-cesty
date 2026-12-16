<?php

namespace App\Http\Controllers\Trips;

use App\Enums\TripType;
use App\Exceptions\TripNotSaved;
use App\Http\Controllers\Controller;
use App\Http\Requests\Trips\StoreTripRequest;
use App\Http\Requests\Trips\UpdateTripRequest;
use App\Models\BusinessTrip;
use App\Services\AbsenceSync;
use App\Services\TripWorkflow;
use App\Support\DayCount;
use App\Support\Deadlines;
use App\Support\FormDraft;
use App\Support\TakenDaysWarning;
use DateTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * Saves the trip form: a new trip, and the edit form of an existing one.
 */
class TripController extends Controller
{
    private const CREATED = 'Pracovná cesta bola úspešne vytvorená.';

    private const NOT_CREATED = 'Pracovná cesta nebola kvôli chybe vytvorená. Zopakujte to neskôr, prosím.';

    private const UPDATED = 'Údaje o ceste boli úspešne aktualizované.';

    private const NOT_UPDATED = 'Údaje o ceste neboli kvôli chybe aktualizované. Skúste to neskôr, prosím.';

    private const ABSENCES_NOT_MOVED = 'Doplnenú cestu sa nepodarilo zosynchronizovať s dochádzkovým systémom.';

    public function __construct(private readonly TripWorkflow $workflow) {}

    public function store(StoreTripRequest $request): RedirectResponse
    {
        $traveller = $request->traveller();
        if (! $traveller) {
            Log::error('User not found for ID: '.$request->input('target_user'));

            return redirect()->back()->withErrors(__('Účet sa nenašiel.'));
        }

        try {
            $trip = $this->workflow->create($traveller, $request->submission(), $request->user());
        } catch (TripNotSaved) {
            return redirect()->route('homepage')->with('message', __(self::NOT_CREATED));
        }

        $lateWarning = $this->isSubmittedLate($trip) ? $this->submittedLateWarning() : null;

        return redirect()->route('homepage')
            ->with('warning', $lateWarning)
            ->with('message', $lateWarning === null ? __(self::CREATED) : null)
            ->with(FormDraft::SAVED_FLASH, true);
    }

    public function update(UpdateTripRequest $request, BusinessTrip $trip): RedirectResponse
    {
        try {
            $absences = $this->saveChanges($request, $trip);
        } catch (TripNotSaved) {
            return redirect()->route('trip.edit', ['trip' => $trip])->with('message', __(self::NOT_UPDATED));
        }

        // The trip itself is saved even when only the attendance record is behind
        return redirect()
            ->route('trip.edit', ['trip' => $trip])
            ->with('message', $absences->failed() ? __(self::ABSENCES_NOT_MOVED) : __(self::UPDATED))
            ->with(array_filter(['warning' => TakenDaysWarning::for($absences)]))
            ->with(FormDraft::SAVED_FLASH, true);
    }

    /** @throws TripNotSaved */
    private function saveChanges(UpdateTripRequest $request, BusinessTrip $trip): AbsenceSync
    {
        if ($request->sentBySecretariat()) {
            return $request->filesReport()
                ? $this->workflow->correctAndFileReport($trip, $request->correction())
                : $this->workflow->correct($trip, $request->correction());
        }

        return $trip->state->allowsTravellerEdits()
            ? $this->workflow->edit($trip, $request->travellerEdit())
            : $this->workflow->fileReport($trip, $request->travellerReport());
    }

    private function submittedLateWarning(): string
    {
        return __('Vaša pracovná cesta bude pridaná, ale nie je to v súlade s pravidlami. Cestu vždy pridávajte minimálne :domestic pred jej začiatkom v prípade, že ide o tuzemskú cestu, a :foreign pred začiatkom v prípade zahraničnej cesty.', [
            'domestic' => DayCount::working(Deadlines::noticeWorkingDays(TripType::DOMESTIC)),
            'foreign' => DayCount::working(Deadlines::noticeWorkingDays(TripType::FOREIGN)),
        ]);
    }

    /** A trip is planned at least the configured working days ahead, at home and abroad; on the real clock, as always. */
    private function isSubmittedLate(BusinessTrip $trip): bool
    {
        $startDate = new DateTime($trip->datetime_start);
        $days = Deadlines::noticeWorkingDays($trip->type);

        return $startDate < (new DateTime)->modify('+ '.$days.' weekday');
    }
}
