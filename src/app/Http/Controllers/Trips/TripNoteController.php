<?php

namespace App\Http\Controllers\Trips;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trips\AddTripNoteRequest;
use App\Models\BusinessTrip;
use App\Services\TripWorkflow;
use Illuminate\Http\RedirectResponse;

/**
 * The note of the traveller to the secretariat.
 */
class TripNoteController extends Controller
{
    public function __construct(private readonly TripWorkflow $workflow) {}

    public function store(AddTripNoteRequest $request, BusinessTrip $trip): RedirectResponse
    {
        $this->workflow->addNote($trip, $request->note());

        return redirect()->route('trip.edit', $trip)->with('message', __('Poznámka bola pridaná.'));
    }
}
