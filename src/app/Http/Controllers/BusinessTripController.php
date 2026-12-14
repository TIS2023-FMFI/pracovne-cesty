<?php

namespace App\Http\Controllers;

use App\Documents\ControlSheetContent;
use App\Documents\FillableTemplate;
use App\Documents\PaymentOrderContent;
use App\Documents\PersonalNumber;
use App\Documents\SpreadsheetTemplate;
use App\Documents\TripFormContent;
use App\Documents\WordTemplate;
use App\Enums\DocumentType;
use App\Enums\PositionTitle;
use App\Enums\TripState;
use App\Enums\TripType;
use App\Models\BusinessTrip;
use App\Models\Staff;
use App\Models\User;
use App\Support\DocumentSettings;
use App\Support\PrintableText;
use App\Support\SlovakDate;
use App\Support\TripListPeriod;
use App\ValueObjects\MealDeductions;
use Closure;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Ismaelw\LaraTeX\LaraTeX;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class BusinessTripController extends Controller
{
    /** Session key under which the query string of the last shown trip list is remembered. */
    public const LIST_QUERY_SESSION_KEY = 'trips.list_query';

    private const PRINTING_FAILED_MESSAGE = 'Dokument sa nepodarilo vytvoriť.';

    private const FILE_NAME_SEPARATORS = ['/', '\\'];

    private const FILE_NAME_REPLACEMENT = '-';

    private const PREPAID_MARK = ' (PR)';

    public const YEAR_PARAMETER = 'year';

    /** Filters of the secretariat's lists of trips that still need work. */
    private const WORK_QUEUES = ['unconfirmed', 'unaccounted'];

    /**
     * Returning view with details from all trips
     *
     * @throws Exception
     */
    public static function index(Request $request)
    {
        $user = Auth::user();

        if (! $user) {
            throw new Exception;
        }

        session([self::LIST_QUERY_SESSION_KEY => (string) $request->getQueryString()]);

        // Get sort parameter, default to 'date_created'
        $sort = $request->query('sort', 'date_created');

        // Check if the user is an admin
        if ($user->hasRole('admin')) {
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

                // Only a single parameter can be used
                if ($filter) {
                    $trips = match ($filter) {
                        'all' => BusinessTrip::getAll(),
                        'unconfirmed' => BusinessTrip::unconfirmed(),
                        'unaccounted' => BusinessTrip::unaccounted(),
                        default => BusinessTrip::query(),
                    };
                } elseif ($selectedUser) {
                    $trips = $selectedUser->businessTrips();
                }
            }

            // Retrieve filtered trips and all users for admin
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
        $years = self::yearsToChoose($user->hasRole('admin') ? BusinessTrip::query() : $user->businessTrips(), $period->year());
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

        // Return the dashboard view with trips and users
        return view('dashboard', [
            'trips' => $trips,
            'users' => $users,
            'years' => $years,
            'period' => $period,
        ]);
    }

    /**
     * Years in which some of the given trips start, this year and the chosen one even without trips, newest first.
     *
     * @return list<int>
     */
    private static function yearsToChoose(Builder|HasMany $trips, ?int $selectedYear): array
    {
        return $trips->toBase()->selectRaw('DISTINCT YEAR(datetime_start) AS year')->whereNotNull('datetime_start')
            ->pluck('year')->map(static fn ($year) => (int) $year)
            ->push(now()->year, $selectedYear)->filter()->unique()->sortDesc()->values()->all();
    }

    /**
     * Returning view with the form for adding of the new trip
     */
    public static function create(Request $request)
    {
        $selectedUser = null;
        if ($request->has('user') && Auth::user()->hasRole('admin')) {
            $selectedUser = User::find($request->query('user'));
            if (! $selectedUser) {
                return redirect()->route('homepage')->withErrors('Účet sa nenašiel.');
            }
        }

        return view('business-trips.create', [
            'selectedUser' => $selectedUser,
            'personalNumber' => PersonalNumber::usualFor($selectedUser ?? Auth::user(), DocumentSettings::current()),
        ]);
    }

    /**
     * Returning the view with the trip editing form
     *
     * @throws Exception
     */
    public static function edit(BusinessTrip $trip)
    {
        $days = self::getTripDurationInDays($trip);

        return view('business-trips.edit', [
            'trip' => $trip,
            'days' => $days,
            'personalNumber' => PersonalNumber::on($trip, DocumentSettings::current()),
            'listUrl' => self::rememberedListUrl(),
        ]);
    }

    /** The trip list with the filter and sort the user last had on it. */
    private static function rememberedListUrl(): string
    {
        $query = session(self::LIST_QUERY_SESSION_KEY, '');

        return route('homepage').($query === '' ? '' : '?'.$query);
    }

    /**
     * Exports a PDF document based on a specific business trip and document type.
     *
     * Generates various types of PDF documents for business trips. The method
     * verifies the trip's existence and the PDF template, prepares data based on
     * the document type, and creates the PDF, which is returned as a binary file.
     *
     * @param  int  $tripId  The ID of the business trip.
     * @param  int  $documentType  ID of the document type to be exported.
     * @return JsonResponse|BinaryFileResponse Returns a JsonResponse in case of
     *                                         errors or a BinaryFileResponse with the generated PDF.
     *
     * @throws Exception If there is an error during PDF creation or manipulation.
     *
     * @example
     * $response = $object->exportPdf(123, 0);
     */
    public static function exportPdf(int $tripId, int $documentType): JsonResponse|BinaryFileResponse
    {
        $trip = BusinessTrip::find($tripId);
        $tripUserType = $trip->user->user_type;
        $tripState = $trip->state;
        if (! $trip) {
            return response()->json(['error' => 'Business trip not found'], 404);
        }

        $docType = DocumentType::tryFrom($documentType);
        if ($docType === null) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $templateName = $docType->fileName();
        $templatePath = "latex.$templateName";

        $userIdWithoutGrantee = config('cesty.spp_symbol_without_grantee_user_id');

        $settings = DocumentSettings::current();
        $data = [];
        switch ($docType) {
            case DocumentType::FOREIGN_TRIP_AFFIDAVIT:
                if ($trip->type !== TripType::FOREIGN) {
                    return response()->json(['error' => 'Document not applicable for domestic trips.'], 403);
                }
                $tripDurationFormatted = $trip->datetime_start->format('d.m.Y')
                    .' -- '
                    .$trip->datetime_end->format('d.m.Y');

                $name = $trip->user->nameWithDegrees();

                $data = [
                    'orderNumber' => $trip->sofia_id,
                    'tripDuration' => $tripDurationFormatted,
                    'address' => $trip->place.', '.$trip->country->name,
                    'name' => $name,
                ];
                break;

            case DocumentType::COMPENSATION_AGREEMENT:
                if (! $tripUserType->isExternal()) {
                    return response()->json(['error' => 'Unauthorized document type for user.'], 403);
                }
                $contributions = $trip->contributions;
                $dean = Staff::where('position', PositionTitle::DEAN)->first();
                $secretary = Staff::where('position', PositionTitle::SECRETARY)->first();

                $grantee_id = $trip->sppSymbol?->grantee;
                $grantee_name = '';
                if ($grantee_id !== null && $grantee_id != $userIdWithoutGrantee) { // this user is the grantee of SPP symbols whose field is left empty to be filled in manually
                    $grantee_name = User::getFullNameOfUserWithID($grantee_id);
                }

                $data = [
                    'firstName' => $trip->user->first_name,
                    'lastName' => $trip->user->last_name,
                    'academicDegree' => $trip->user->degrees(),
                    'address' => $trip->user->address,
                    'contributionA' => $contributions->contains('id', 1) ? '\checkmark\ ' : '',
                    'contributionB' => $contributions->contains('id', 2) ? '\checkmark\ ' : '',
                    'contributionC' => $contributions->contains('id', 3) ? '\checkmark\ ' : '',
                    'department' => $trip->user->department,
                    'place' => $trip->country->name.', '.$trip->place,
                    'datetimeStart' => $trip->datetime_start->format('d.m.Y'),
                    'datetimeEnd' => $trip->datetime_end->format('d.m.Y'),
                    'transportation' => $trip->transport->name,
                    'tripPurpose' => $trip
                        ->tripPurpose
                        ->name.(isset($trip->purpose_details) ? ' -- '.$trip->purpose_details : ''),
                    'fund' => '',
                    'functionalRegion' => $trip->sppSymbol->functional_region ?? '',
                    'financialCentre' => $trip->sppSymbol->financial_centre ?? '',
                    'sppSymbol' => $trip->sppSymbol->spp_symbol ?? '',
                    'account' => $settings->value($trip->type === TripType::DOMESTIC ? 'account_domestic' : 'account_foreign'),
                    'grantee' => $grantee_name,
                    'iban' => $trip->iban,
                    'incumbentNameA' => $dean->incumbent_name ?? '',
                    'incumbentNameB' => $secretary->incumbent_name ?? '',
                    'positionNameA' => $dean->position_name ?? '',
                    'positionNameB' => $secretary->position_name ?? '',
                    'contributionAText' => $contributions->where('id', 1)->first()?->pivot->detail ?? '',
                    'contributionBText' => $contributions->where('id', 2)->first()?->pivot->detail ?? '',
                    'contributionCText' => $contributions->where('id', 3)->first()?->pivot->detail ?? '',
                ];
                break;

            case DocumentType::CONTROL_SHEET:
                if ($trip->without_reimbursement) {
                    return response()->json(['error' => 'Nothing is paid out for a trip without reimbursement.'], 403);
                }
                if ($trip->conference_fee_id === null) {
                    return response()->json(['error' => 'Conference fee not requested.'], 403);
                }

                // A Word document from the secretariat's template (1.6.6), no longer a TeX one
                return self::filledDocument($trip, $templateName, WordTemplate::named($templateName),
                    fn () => ControlSheetContent::of($trip, $settings)->values());

            case DocumentType::PAYMENT_ORDER:
                if ($trip->without_reimbursement) {
                    return response()->json(['error' => 'Nothing is paid out for a trip without reimbursement.'], 403);
                }
                if ($trip->conference_fee_id === null) {
                    return response()->json(['error' => 'Conference fee not requested.'], 403);
                }

                // An Excel workbook from the secretariat's template (1.6.3), no longer a TeX one
                return self::filledDocument($trip, $templateName, SpreadsheetTemplate::named($templateName),
                    fn () => PaymentOrderContent::of($trip, $settings)->values());

            case DocumentType::DOMESTIC_REPORT:
                if (! in_array($tripState, [TripState::COMPLETED, TripState::CLOSED], true)) {
                    return response()->json(['error' => 'Report not available for current trip state.'], 403);
                }
                if ($trip->type !== TripType::DOMESTIC) {
                    return response()->json(
                        ['error' => 'FOREIGN_REPORT not applicable for domestic trips.'],
                        403
                    );
                }
                $name = $trip->user->nameWithDegrees();

                $mealsReimbursementText = $trip->meals_reimbursement
                    ? 'Mám záujem'
                    : 'Nenárokujem si';

                $participationExpense = self::prepaidFeeAmount($trip)
                    ?? ($trip->participationExpense->amount_eur ?? 'Nenárokujem si');

                $data = [
                    'sofiaID' => $trip->sofia_id,

                    'name' => $name,
                    'department' => $trip->user->department,

                    'dateStart' => $trip->datetime_start->format('d.m.Y'),
                    'placeStart' => $trip->place_start,
                    'timeStart' => $trip->datetime_start->format('H.i'),

                    'place' => $trip->place,

                    'dateEnd' => $trip->datetime_end->format('d.m.Y'),
                    'placeEnd' => $trip->place_end,
                    'timeEnd' => $trip->datetime_end->format('H.i'),

                    'sppSymbol' => $trip->sppSymbol?->spp_symbol ?? '',
                    'transportation' => $trip->transport->name,

                    // Cestovne
                    'travellingExpense' => $trip->travellingExpense->amount_eur ?? 'Nenárokujem si',

                    // Ubytovanie
                    'accommodationExpense' => $trip->accommodationExpense->amount_eur ?? 'Nenárokujem si',

                    // Stravne
                    'mealsReimbursement' => $mealsReimbursementText,

                    // Vlozne / konferencny poplatok
                    'participationExpense' => $participationExpense,

                    // Ine vydavky
                    'otherExpenses' => $trip->otherExpense->amount_eur ?? 'Nenárokujem si',

                    'conclusion' => $trip->conclusion,
                    'iban' => $trip->iban,
                    'address' => $trip->user->address,

                    'withoutReimbursement' => $trip->without_reimbursement,
                    'mealsReimbursementBool' => $trip->meals_reimbursement && ! $trip->without_reimbursement,
                    'mealsStart' => $trip->datetime_start,
                    'days' => self::getTripDurationInDays($trip),
                    'mealDeductions' => self::mealDeductionsToPrint($trip),
                ];
                break;

            case DocumentType::FOREIGN_REPORT:
                if (! in_array($tripState, [TripState::COMPLETED, TripState::CLOSED], true)) {
                    return response()->json(['error' => 'Report not available for current trip state.'], 403);
                }
                if ($trip->type !== TripType::FOREIGN) {
                    return response()->json(
                        ['error' => 'DOMESTIC_REPORT not applicable for foreign trips.'],
                        403
                    );
                }

                $mealsReimbursementText = $trip->meals_reimbursement
                    ? 'Mám záujem'
                    : 'Nenárokujem si';

                $participationExpense = self::prepaidFeeAmount($trip)
                    ?? ($trip->participationExpense->amount_eur ?? 'Nenárokujem si');

                $participationExpenseForeign = self::prepaidFeeAmount($trip)
                    ?? ($trip->participationExpense->amount_foreign ?? 'Nenárokujem si');

                $data = [
                    'sofiaID' => $trip->sofia_id,

                    'name' => $trip->user->first_name.' '.$trip->user->last_name,
                    'department' => $trip->user->department,

                    'datetimeStart' => $trip->datetime_start->format('d.m.Y H.i'),
                    'placeStart' => $trip->place_start,
                    'datetimeBorderCrossingStart' => $trip->datetime_border_crossing_start->format('d.m.Y H.i'),

                    'country' => $trip->country->name,
                    'place' => $trip->place,

                    'datetimeEnd' => $trip->datetime_end->format('d.m.Y H.i'),
                    'placeEnd' => $trip->place_end,
                    'datetimeBorderCrossingEnd' => $trip->datetime_border_crossing_end->format('d.m.Y H.i'),

                    'sppSymbol' => $trip->sppSymbol?->spp_symbol ?? '',
                    'transportation' => $trip->transport->name,

                    // Cestovne
                    'travellingExpenseForeign' => $trip->travellingExpense->amount_foreign ?? 'Nenárokujem si',
                    'travellingExpense' => $trip->travellingExpense->amount_eur ?? 'Nenárokujem si',

                    // Ubytovanie
                    'accommodationExpenseForeign' => $trip->accommodationExpense->amount_foreign ?? 'Nenárokujem si',
                    'accommodationExpense' => $trip->accommodationExpense->amount_eur ?? 'Nenárokujem si',

                    // Stravne
                    'mealsReimbursementForeign' => $mealsReimbursementText,
                    'mealsReimbursement' => $mealsReimbursementText,

                    // Vlozne / konferencny poplatok
                    'participationExpenseForeign' => $participationExpenseForeign,
                    'participationExpense' => $participationExpense,

                    // Poistenie
                    'insuranceExpenseForeign' => $trip->insuranceExpense->amount_foreign ?? 'Nenárokujem si',
                    'insuranceExpense' => $trip->insuranceExpense->amount_eur ?? 'Nenárokujem si',

                    // Ine vydavky
                    'otherExpensesForeign' => $trip->otherExpense->amount_foreign ?? 'Nenárokujem si',
                    'otherExpenses' => $trip->otherExpense->amount_eur ?? 'Nenárokujem si',

                    // Allowance (vreckove) is expected not to be reimbursed
                    'allowanceForeign' => 'Nenárokujem si',
                    'allowance' => 'Nenárokujem si',

                    // Zaloha
                    'advanceExpenseForeign' => $trip->advanceExpense->amount_foreign ?? 'Nenárokujem si',
                    'advanceExpense' => $trip->advanceExpense->amount_eur ?? 'Nenárokujem si',

                    'invitationCaseCharges' => $trip->expense_estimation,
                    'conclusion' => $trip->conclusion,
                    'iban' => $trip->iban,

                    'withoutReimbursement' => $trip->without_reimbursement,
                    'mealsReimbursementBool' => $trip->meals_reimbursement && ! $trip->without_reimbursement,
                    'mealsStart' => $trip->datetime_start,
                    'days' => self::getTripDurationInDays($trip),
                    'mealDeductions' => self::mealDeductionsToPrint($trip),
                ];
                break;

            case DocumentType::TRIP_FORM:
                $content = TripFormContent::of($trip, $settings);
                $data = [
                    'sections' => $content->sections(),
                    'longTexts' => $content->longTexts(),
                    'printedAt' => SlovakDate::dateTime(now()),
                ];
                break;

            default:
                return response()->json(['error' => 'Unknown document type'], 400);
        }

        try {
            Log::info('Creating PDF object with template view path: '.$templatePath);

            return (new LaraTeX($templatePath))
                ->with(PrintableText::cleanAll($data + $settings->forTemplates()))
                ->download(self::downloadFileName($trip, $templateName));

        } catch (Exception $e) {
            Log::error('Printing a document failed', ['exception' => $e, 'trip_id' => $trip->id]);

            return response()->json(['error' => self::PRINTING_FAILED_MESSAGE], 500);
        }
    }

    /**
     * The conference fee paid in advance, followed by the mark telling the secretariat it was prepaid;
     * null when the trip has no such fee.
     */
    private static function prepaidFeeAmount(BusinessTrip $trip): ?string
    {
        $amount = $trip->conferenceFee->amount ?? null;

        return $amount === null ? null : $amount.self::PREPAID_MARK;
    }

    /** @param Closure(): array<string, string> $values mark => text, gathered inside the error handling */
    private static function filledDocument(BusinessTrip $trip, string $templateName, FillableTemplate $template, Closure $values): JsonResponse|BinaryFileResponse
    {
        try {
            $path = $template->filledWith($values());
        } catch (Throwable $e) {
            Log::error('Printing a document failed', ['exception' => $e, 'trip_id' => $trip->id]);

            return response()->json(['error' => self::PRINTING_FAILED_MESSAGE], 500);
        }

        return response()->download($path, self::downloadFileName($trip, $templateName, $template->extension()), [
            'Content-Type' => $template->contentType(),
        ])->deleteFileAfterSend();
    }

    /**
     * Characters that are not allowed in a file name (identifiers look like 2026/0457) become dashes.
     */
    private static function downloadFileName(BusinessTrip $trip, string $templateName, string $extension = 'pdf'): string
    {
        $name = "{$trip->sofia_id}_{$trip->user->last_name}_{$templateName}.{$extension}";

        return str_replace(self::FILE_NAME_SEPARATORS, self::FILE_NAME_REPLACEMENT, $name);
    }

    /**
     * @throws Exception
     */
    private static function getTripDurationInDays(BusinessTrip $trip): int
    {
        return $trip->durationInDays();
    }

    /** The source printed in the budget table of the control sheet and the payment order (task 1.6.5). */
    private static function fundingSource(BusinessTrip $trip, DocumentSettings $settings): string
    {
        $usualSource = $settings->value('funding_source');

        return $trip->sppSymbol?->fundingSource($usualSource) ?? $usualSource;
    }

    /**
     * The meal deductions for the report, or null before the traveller has said anything about meals.
     */
    private static function mealDeductionsToPrint(BusinessTrip $trip): ?MealDeductions
    {
        return in_array($trip->not_reimbursed_meals, [null, ''], true) ? null : $trip->mealDeductions();
    }
}
