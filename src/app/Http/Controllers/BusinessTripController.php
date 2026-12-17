<?php

namespace App\Http\Controllers;

use App\Documents\PersonalNumber;
use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Models\BusinessTrip;
use App\Models\TripPreferences;
use App\Models\User;
use App\Support\DocumentSettings;
use App\Support\TripListPeriod;
use App\ViewModels\TripFormOptions;
use App\ViewModels\TripHistory;
use App\ViewModels\TripPageAccess;
use App\ViewModels\WorkSummary;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class BusinessTripController extends Controller
{
    /** Session key under which the query string of the last shown trip list is remembered. */
    public const LIST_QUERY_SESSION_KEY = 'trips.list_query';

    public const YEAR_PARAMETER = 'year';

    /** Filters of the secretariat's lists of trips that still need work. */
    private const WORK_QUEUES = ['unconfirmed', 'cancellations', 'unaccounted'];

    /** Filter of a person who sees everybody's trips: only the ones they travel on themselves. */
    public const OWN_TRIPS = 'mine';

    /** What the list offers to who sees everybody's trips: filter => label. */
    private const FILTERS = [
        'all' => 'Cesty v každom stave',
        self::OWN_TRIPS => 'Moje cesty',
        'unconfirmed' => 'Čaká na potvrdenie',
        'cancellations' => 'Žiadosti o storno',
        'unaccounted' => 'Čaká na vyúčtovanie',
    ];

    /**
     * Returning view with details from all trips
     *
     * @throws Exception
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        if (! $user) {
            throw new Exception;
        }

        session([self::LIST_QUERY_SESSION_KEY => (string) $request->getQueryString()]);

        // Get sort parameter, default to 'date_created'
        $sort = $request->query('sort', 'date_created');

        $seesAllTrips = $user->can(Permission::VIEW_ALL_TRIPS);
        if ($seesAllTrips) {
            // Get filter parameters
            $filter = $request->query('filter');
            $selectedUser = $request->query('user');

            $validator = Validator::make(
                ['filter' => $filter, 'user' => $selectedUser],
                [
                    'filter' => 'string|nullable',
                    'user' => 'integer|nullable',
                ]
            );

            $trips = BusinessTrip::query();

            // If the filter parameters are correct
            if (! $validator->fails()) {
                $selectedUser = User::find($selectedUser);

                if ($filter) {
                    $trips = match ($filter) {
                        'all' => BusinessTrip::getAll(),
                        self::OWN_TRIPS => $user->businessTrips(),
                        'unconfirmed' => BusinessTrip::unconfirmed(),
                        'cancellations' => BusinessTrip::withCancellationRequested(),
                        'unaccounted' => BusinessTrip::unaccounted(),
                        default => BusinessTrip::query(),
                    };
                }
                if ($selectedUser) {
                    $trips = $trips->where('user_id', $selectedUser->id);
                }
            }

            // Retrieve filtered trips and all people for who sees all trips
            $users = User::getSortedByLastName();
        } else {
            // Retrieve only user's trips for regular users
            $trips = $user->businessTrips();
            // No need for a list of users
            $users = null;
        }

        // The current trips unless a year or all of them are chosen (1.7.9, O29, QA 13. 12.)
        $period = TripListPeriod::fromQuery(
            $request->query(self::YEAR_PARAMETER),
            in_array($request->query('filter'), self::WORK_QUEUES, true)
        );
        $years = $this->yearsToChoose($seesAllTrips ? BusinessTrip::query() : $user->businessTrips(), $period->year());
        $trips = $period->applyTo($trips);

        // Apply sorting based on the 'sort' parameter
        $trips = match ($sort) {
            'date_start' => $trips->orderBy('datetime_start', 'asc'),
            'place' => $trips->orderBy('place', 'asc'),
            'sofia_id' => $trips->orderByRaw('CAST(sofia_id AS UNSIGNED) DESC'),
            default => $trips->orderBy('created_at', 'desc'), // 'date_created' and any unknown value
        };

        // Paginate the results
        $trips = $trips->paginate(10)->withQueryString();

        $selectedUserId = $this->personIn($request);

        return view('dashboard', [
            'trips' => $trips,
            'users' => $users,
            'years' => $years,
            'period' => $period,
            'seesAllTrips' => $seesAllTrips,
            'work' => WorkSummary::for($user),
            'selectedUserId' => $selectedUserId,
            'selectedUser' => $selectedUserId ? User::find($selectedUserId) : null,
            'filters' => array_map(__(...), self::FILTERS),
        ]);
    }

    /**
     * Years in which some of the given trips start, this year and the chosen one even without trips, newest first.
     *
     * @return list<int>
     */
    private function yearsToChoose(Builder|HasMany $trips, ?int $selectedYear): array
    {
        return $trips->toBase()->selectRaw('DISTINCT YEAR(datetime_start) AS year')->whereNotNull('datetime_start')
            ->pluck('year')->map(static fn ($year) => (int) $year)
            ->push(now()->year, $selectedYear)->filter()->unique()->sortDesc()->values()->all();
    }

    /**
     * Returning view with the form for adding of the new trip
     */
    public function create(Request $request)
    {
        $plansForOthers = Auth::user()->can(Permission::PROCESS_TRIPS);
        $selectedUser = null;
        if ($request->has('user') && $plansForOthers) {
            $selectedUser = User::find($this->personIn($request));
            if (! $selectedUser) {
                return redirect()->route('homepage')->withErrors(__('Účet sa nenašiel.'));
            }
        }

        $traveller = $selectedUser ?? Auth::user();

        return view('business-trips.create', [
            'user' => $traveller,
            'travellers' => $plansForOthers ? TripFormOptions::travellers($traveller) : null,
            'options' => TripFormOptions::forNewTrip($traveller),
            'preferences' => $traveller->tripPreferences ?? new TripPreferences,
            'personalNumber' => PersonalNumber::usualFor($traveller, DocumentSettings::current()),
        ]);
    }

    /** The person named in the address (?user=ID); null when the value is no number. */
    private function personIn(Request $request): ?int
    {
        $value = $request->query('user');

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }

    /**
     * Returning the view with the trip editing form
     *
     * @throws Exception
     */
    public function edit(BusinessTrip $trip)
    {
        $days = $trip->durationInDays();

        return view('business-trips.edit', [
            'trip' => $trip,
            'access' => TripPageAccess::of($trip, Auth::user()),
            'changes' => Auth::user()->can(Permission::PROCESS_TRIPS) ? TripHistory::of($trip) : null,
            'options' => TripFormOptions::forTripSeenBy($trip, Auth::user()),
            'days' => $days,
            'personalNumber' => PersonalNumber::on($trip, DocumentSettings::current()),
            'documentTypes' => DocumentType::offeredFor($trip, DocumentSettings::current()),
            'listUrl' => $this->rememberedListUrl(),
        ]);
    }

    /** The trip list with the filter and sort the user last had on it. */
    private function rememberedListUrl(): string
    {
        $query = session(self::LIST_QUERY_SESSION_KEY, '');

        return route('homepage').($query === '' ? '' : '?'.$query);
    }
}
