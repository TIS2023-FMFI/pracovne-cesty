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
use App\Enums\Meal;
use App\Enums\PositionTitle;
use App\Enums\PritomnostUserStatus;
use App\Enums\ReceiptKind;
use App\Enums\TripState;
use App\Enums\TripType;
use App\Enums\UserType;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Rules\AllowedAttachment;
use App\Rules\EuroAmountRule;
use App\Rules\KeepableFileName;
use App\Rules\LastsAtMostAYear;
use App\Services\ExpenseReceiptStore;
use App\Rules\ValidIban;
use App\Support\DocumentSettings;
use App\Support\FormDraft;
use App\Support\PrintableText;
use App\Support\SlovakDate;
use App\Support\TripListPeriod;
use App\ValueObjects\EuroAmount;
use App\ValueObjects\MealDeductions;
use App\Models\ConferenceFee;
use App\Models\Contribution;
use App\Models\Country;
use App\Models\Expense;
use App\Models\Reimbursement;
use App\Models\Staff;
use App\Models\TripContribution;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use DateTime;
use Closure;
use Exception;
use Throwable;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Ismaelw\LaraTeX\LaraTeX;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Enums\PritomnostAbsenceConfirmedStatus;
use App\Models\PritomnostUser;
use App\Mail\MailMessageTexts;

class BusinessTripController extends Controller
{
    /** Second submit button of the secretariat's edit form: save and file the traveller's report. */
    private const FILE_REPORT = 'file_report';

    /** The result of validating an optional part of the form that was not requested: [is requested, its data]. */
    private const NOTHING_REQUESTED = [false, []];

    /** Session key under which the query string of the last shown trip list is remembered. */
    public const LIST_QUERY_SESSION_KEY = 'trips.list_query';

    /** The trip is "bez náhrady": no SPP symbol, nothing to reimburse. */
    private const WITHOUT_REIMBURSEMENT = 'without_reimbursement';

    /** Sent by the form when it offers the list of companions (see validateCompanions). */
    public const COMPANIONS_LISTED = 'companions_listed';

    public const LINK_OR_DOCUMENT_MESSAGE = 'Vyplňte odkaz na udalosť alebo nahrajte dokument (napr. pozvánku).';

    /** Fields the new-trip form enters as a separate date and time (#208). */
    private const DATE_TIME_FIELDS = ['datetime_start', 'datetime_end'];

    /** How far back and ahead a NEW trip may start; a start outside is taken for a mistyped year. */
    private const NEW_TRIP_START_YEARS_BACK = 1;

    private const NEW_TRIP_START_YEARS_AHEAD = 2;

    private const MISTYPED_START_YEAR = 'Skontrolujte rok začiatku cesty.';

    /** Checkbox names of the meals in the report form, per Meal case; the day index follows (b0, l0, d0, b1, ...). */
    private const MEAL_CHECKBOX_PREFIXES = ['b', 'l', 'd'];

    /** Largest attachment accepted, in kilobytes (Laravel's `max` unit). */
    public const ATTACHMENT_MAX_KILOBYTES = 10240;

    /** Extensions of attachments: invitations, posters, programmes and e-mails. */
    public const ATTACHMENT_EXTENSIONS = AllowedAttachment::EXTENSIONS;

    private const PRINTING_FAILED_MESSAGE = 'Dokument sa nepodarilo vytvoriť.';
    private const FILE_NAME_SEPARATORS = ['/', '\\'];
    private const FILE_NAME_REPLACEMENT = '-';
    private const PREPAID_MARK = ' (PR)';

    public const YEAR_PARAMETER = 'year';

    /** Filters of the secretariat's lists of trips that still need work. */
    private const WORK_QUEUES = ['unconfirmed', 'unaccounted'];

    /**
     * Returning view with details from all trips
     * @throws Exception
     */
    public static function index(Request $request)
    {
        $user = Auth::user();

        if (!$user) {
            throw new Exception();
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
            if (!$validator->fails()) {
                $selectedUser = User::find($selectedUser);

                // Only a single parameter can be used
                if ($filter) {
                    $trips = match ($filter) {
                        'all' => BusinessTrip::getAll(),
                        'unconfirmed' => BusinessTrip::unconfirmed(),
                        'unaccounted' => BusinessTrip::unaccounted(),
                        default => BusinessTrip::query(),
                    };
                } else if ($selectedUser) {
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
            if (!$selectedUser) {
                return redirect()->route('homepage')->withErrors('Používateľ nebol nájdený.');
            }
        }

        return view('business-trips.create', [
            'selectedUser' => $selectedUser,
            'personalNumber' => PersonalNumber::usualFor($selectedUser ?? Auth::user(), DocumentSettings::current()),
        ]);
    }

    /** Validation rules of the `upload_name` attachment; a failed upload fails the `file` rule. */
    public static function attachmentRules(): array
    {
        return [
            'nullable',
            'file',
            'max:'.self::ATTACHMENT_MAX_KILOBYTES,
            new AllowedAttachment(),
        ];
    }

    /**
     * Parsing data from the $request in form
     * Also managing uploaded files from the form
     * Redirecting to the homepage
     * Sending mail with mail component to admin
     *
     * @throws Exception
     */
    public static function store(Request $request): RedirectResponse
    {
        self::combineDateAndTimeFields($request);

        // Get the authenticated user's ID
        $authUser = Auth::user();
        $request->validate(['target_user' => 'nullable|integer']);
        $targetUserId = $request->input('target_user');
        $targetUser = $targetUserId ? User::find($targetUserId) : $authUser;

        if (!$targetUser) {
            Log::error("User not found for ID: " . $request->input('target_user'));
            return redirect()->back()->withErrors("Používateľ nebol nájdený.");
        }

        Gate::authorize('createFor', [BusinessTrip::class, $targetUser]);

        // Validate all necessary data
        self::validateNewTripStart($request);
        $validatedUserData = self::validateUserData($request);
        $validatedTripData = self::validateUpdatableTripData($request) + self::validateFixedTripData($request)
            + self::validateInstitution($request, null);
        $validatedTripData = array_merge($validatedTripData,
            $request->validate([
                // O20: what the trip is for must be documented by a link to the event or a document
                'event_url' => 'nullable|required_without:upload_name|url|max:200',
                'upload_name' => [...self::attachmentRules(), new KeepableFileName()],
            ], [
                'event_url.required_without' => self::LINK_OR_DOCUMENT_MESSAGE,
            ]));
        unset($validatedTripData['upload_name']);
        $companionIds = self::validateCompanions($request, $targetUser);

        $withoutReimbursement = $validatedTripData[self::WITHOUT_REIMBURSEMENT];
        [$isReimbursement, $validatedReimbursementData] = $withoutReimbursement ? self::NOTHING_REQUESTED : self::validateReimbursementData($request);
        [$isConferenceFee, $validatedConferenceFeeData] = $withoutReimbursement ? self::NOTHING_REQUESTED : self::validateConferenceFeeData($request);

        $areContributions = false;
        if ($targetUser->user_type->isExternal()) {
            $validatedTripContributionsData = self::validateTripContributionsData($request);
            $areContributions = true;
        }

        // Add the authenticated user's ID to the validated data
        $validatedTripData['user_id'] = $targetUser->id;

        //check for duplicity
        $date_start = date('Y-m-d', strtotime($validatedTripData['datetime_start']));
        $date_end = date('Y-m-d', strtotime($validatedTripData['datetime_end']));
        if(BusinessTrip::isDuplicate($validatedTripData['user_id'], $validatedTripData['place'], $date_start, $date_end))
        {

            return redirect()->back()->withInput()->withErrors(["duplicate" => "Cesta s rovnakými údajmi už v systéme existuje a preto táto cesta nebola uložená."]);
        }

        // Invoices only come with a requested fee; the hidden fee section still sends its file input
        $feeInvoiceFiles = $isConferenceFee ? self::validateFeeInvoices($request) : [];
        $feeInvoices = [];

        // Start DB transaction before writing
        DB::beginTransaction();

        try {
            // Logic to store iban
            if (isset($request->storeIban) && !$withoutReimbursement) {
                User::updateIbanOfUserWithId($targetUser->id, $request->iban);
            }

            // Logic to store the trip based on the validated data
            $trip = BusinessTrip::create($validatedTripData);
            self::syncCompanions($trip, $companionIds);
            if ($isReimbursement) {
                self::createOrUpdateReimbursement($validatedReimbursementData, $trip);
            }

            if ($isConferenceFee) {
                self::createOrUpdateConferenceFee($validatedConferenceFeeData, $trip);
                $feeInvoices = app(ExpenseReceiptStore::class)->add($trip, [ReceiptKind::FEE_INVOICE->value => $feeInvoiceFiles], Auth::user());
            }

            if ($areContributions) {
                self::createOrUpdateTripContributions($validatedTripContributionsData, $trip);
            }

            // Handle file uploads
            if ($request->hasFile('upload_name')) {
                $file = $request->file('upload_name');

                // Store the file in the storage/app/trips directory
                $upload_name = Storage::disk('uploads')->putFile('', $file);

                // Save the file path in the model
                $trip->update(['upload_name' => $upload_name, 'upload_original_name' => $file->getClientOriginalName()]);
            }

            // Update user details
            $targetUser->update($validatedUserData);

            // Increment the trips count for the selected country
            $trip->country->incrementTripsCount();

            // Save changes
            DB::commit();

        } catch (Throwable $e) {
            // Rollback in case something went wrong
            DB::rollBack();
            app(ExpenseReceiptStore::class)->discardFiles($feeInvoices);
            Log::error('Creating a business trip failed', ['exception' => $e, 'user_id' => $targetUser->id]);
            return redirect()->route('homepage')
                ->with('message', 'Pracovná cesta nebola kvôli chybe vytvorená. Zopakujte to neskôr, prosím.');
        }

        // Sending mails
        $message = MailMessageTexts::getDefaultMessageTextAdmin($trip);
        foreach (User::getAdminEmails() as $recipient) {
            // Create an instance of the SimpleMail class
            $email = new SimpleMail(
                $message,
                $recipient,
                'emails.new_trip_admin',
                'Pracovné cesty - pridaná nová cesta',
                route('trip.edit', $trip)
            );

            // Send the email
            Mail::to($recipient)->send($email);
        }

        // Check if it was too late to add trip and inform user
        $warningMessage = null;
        $message = null;
        $currentDate = new DateTime();
        $startDate = new DateTime($trip->datetime_start);
        $days = $trip->type == TripType::DOMESTIC ? '4' : '11';

        $newDate = $currentDate->modify("+ " . $days . " weekday");

        if ($startDate < $newDate) {
            $warningMessage = 'Vaša pracovná cesta bude pridaná, ale nie je to v súlade s pravidlami.
                               Cestu vždy pridávajte minimálne 4 pracovné dni pred jej začiatkom v prípade,
                               že ide o tuzemskú cestu, a 11 pracovných dní pred začiatkom v prípade zahraničnej cesty.';
        } else {
            $message = 'Pracovná cesta bola úspešne vytvorená.';
        }

        //Redirecting to the homepage
        return redirect()->route('homepage')
            ->with('warning', $warningMessage)
            ->with('message', $message)
            ->with(FormDraft::SAVED_FLASH, true);
    }

    /**
     * The new-trip form sends date and time separately and joins them in the browser (#208); when the browser
     * did not (no JavaScript), join them here so the rest of the request looks the same.
     */
    private static function combineDateAndTimeFields(Request $request): void
    {
        foreach (self::DATE_TIME_FIELDS as $field) {
            $date = $request->input($field.'_date');
            $time = $request->input($field.'_time');
            if (! $request->filled($field) && is_string($date) && is_string($time) && $date !== '' && $time !== '') {
                $request->merge([$field => $date.'T'.$time]);
            }
        }
    }

    /**
     * Get the attachment from a business trip.
     */
    public static function getAttachment(BusinessTrip $trip): StreamedResponse
    {
        // Check if the trip has an attachment
        if (!$trip->upload_name) {
            abort(404, 'File not found'); // Or other error handling
        }

        // Build the file path
        $filePath = Storage::disk('uploads')->path($trip->upload_name);

        // Check if the file exists
        if (Storage::disk('uploads')->missing($trip->upload_name)) {
            abort(404, 'File not found'); // Or other error handling
        }

        // Download the file
        return Storage::disk('uploads')->download($trip->upload_name, $trip->upload_original_name);
    }

    /**
     * Returning the view with the trip editing form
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
     * Redirecting to the trip editing form
     * Sending mail with mail component to admin
     * @throws ValidationException
     * @throws Exception
     */
    public static function update(Request $request, BusinessTrip $trip): RedirectResponse
    {
        // Check if the authenticated user is an admin
        $user = Auth::user();
        if (!$user) {
            throw new Exception();
        }

        $isAdmin = $user->hasRole('admin');
        // A cancelled trip stays as it was; a closed one only the secretariat may still correct (O21)
        $correctsClosedTrip = $isAdmin && $trip->state === TripState::CLOSED;
        if ($trip->state->isFinal() && !$correctsClosedTrip) {
            throw ValidationException::withMessages(['state' => 'Invalid state for updating.']);
        }
        $tripState = $trip->state;

        $oldTripData = $trip->getAttributes();

        // Admin updating the trip
        if ($isAdmin) {
            $validatedUserData = self::validateUserData($request);

            $validatedTripData = self::validateUpdatableTripData($request) + self::validateFixedTripData($request)
                + self::validateInstitution($request, $trip) + self::validatePersonalNumber($request, $trip);
            $companionIds = self::validateCompanions($request, $trip->user);
            $validatedTripContributionsData = self::validateTripContributionsData($request);
            $withoutReimbursement = $validatedTripData[self::WITHOUT_REIMBURSEMENT];
            [$isReimbursement, $validatedReimbursementData] = $withoutReimbursement ? self::NOTHING_REQUESTED : self::validateReimbursementData($request);
            [$isConferenceFee, $validatedConferenceFeeData] = $withoutReimbursement ? self::NOTHING_REQUESTED : self::validateConferenceFeeData($request);

            $filesReport = $request->boolean(self::FILE_REPORT);
            if ($filesReport && $tripState !== TripState::CONFIRMED) {
                throw ValidationException::withMessages(['state' => 'Správu možno podať len pri potvrdenej ceste.']);
            }

            if ($tripState->hasTravellerReturned()) {
                // The secretariat may switch the mode in this very save, so the submitted choice decides
                if (!$withoutReimbursement) {
                    $validatedExpensesData = self::validateExpensesData($trip, $request);

                    $days = self::getTripDurationInDays($trip);
                    $validatedMealsData = self::validateMealsData($days, $request);
                    $validatedTripData['not_reimbursed_meals'] = $validatedMealsData;
                }

                // Before the report is filed the secretariat may correct the trip without one (#215)
                if ($filesReport || $tripState !== TripState::CONFIRMED) {
                    $request->validate(['conclusion' => 'required|string|max:5000']);
                }
            }

            // Only the secretariat assigns the identifier, so it is read here and not with the common trip data
            $sofiaId = self::identifierRequestedFor($trip, $request);
            if ($sofiaId !== $trip->sofia_id) {
                if (BusinessTrip::isDuplicateSofiaId($sofiaId, $trip->id)) {
                    return redirect()
                        ->back()
                        ->withErrors(["sofia_id" => "Tento identifikátor je už v systéme použitý."])
                        ->withInput();
                }
                $validatedTripData['sofia_id'] = $sofiaId;
            }

            // Start DB transaction before writing
            DB::beginTransaction();

            try {
                if ($tripState->hasTravellerReturned()) {
                    if ($withoutReimbursement) {
                        self::claimNothing($trip);
                    } else {
                        self::createOrUpdateExpenses($validatedExpensesData, $trip);
                    }
                }

                if ($isReimbursement) {
                    self::createOrUpdateReimbursement($validatedReimbursementData, $trip);
                } else {
                    self::removeReimbursement($trip);
                }

                if ($isConferenceFee) {
                    self::createOrUpdateConferenceFee($validatedConferenceFeeData, $trip);
                } else {
                    self::removeConferenceFee($trip);
                }

                self::createOrUpdateTripContributions($validatedTripContributionsData, $trip);

                $trip->user->update($validatedUserData);

                if ($filesReport) {
                    $validatedTripData['state'] = TripState::COMPLETED;
                }

                $oldCountryId = $trip->country_id;

                // Update the trip with the provided data
                $trip->update($validatedTripData);
                self::syncCompanions($trip, $companionIds);

                self::fitMealDeductionsToDuration($trip);

                // If country changed, update both countries' trip counts
                if ($oldCountryId !== $trip->country_id) {
                    Country::find($oldCountryId)->decrementTripsCount();
                    $trip->country->incrementTripsCount();
                }

                DB::commit();

            } catch (Exception $e) {
                DB::rollBack();
                Log::error('Updating a business trip failed', ['exception' => $e, 'trip_id' => $trip->id]);
                return redirect()
                    ->route('trip.edit', ['trip' => $trip])
                    ->with('message', 'Údaje o ceste neboli kvôli chybe aktualizované. Skúste to neskôr, prosím.');
            }

            // Outside the transaction: the correction is saved, a failing log must not report it as lost
            if ($correctsClosedTrip) {
                self::logClosedTripCorrection($trip, $user, $oldTripData);
            }

        } else { // Non-admin user updating the trip
            $switchedToWithoutReimbursement = false;
            $companionIds = null;
            // Validate based on trip state
            switch ($tripState) {
                case TripState::NEW:
                    $validatedUserData = self::validateUserData($request);
                    $validatedTripData = self::validateUpdatableTripData($request) + self::validateFixedTripData($request)
                        + self::validateInstitution($request, $trip);
                    $validatedTripData = array_merge($validatedTripData, self::validateEventLink($request, $trip));
                    $companionIds = self::validateCompanions($request, $trip->user);
                    $switchedToWithoutReimbursement = $validatedTripData[self::WITHOUT_REIMBURSEMENT];

                    break;

                case TripState::CONFIRMED:
                    $validatedTripData = self::validateUpdatableTripData($request);

                    if (!$trip->without_reimbursement) {
                        $validatedExpensesData = self::validateExpensesData($trip, $request);

                        $days = self::getTripDurationInDays($trip);
                        $validatedMealsData = self::validateMealsData($days, $request);
                        $validatedTripData['not_reimbursed_meals'] = $validatedMealsData;
                    }

                    $validatedTripData = array_merge($validatedTripData, $request->validate(
                        ['conclusion' => 'required|max:5000']));

                    break;

                // Updating a wrong state trip
                default:
                    throw ValidationException::withMessages(['state' => 'Invalid state for updating.']);
            }

            // Start DB transaction before writing
            DB::beginTransaction();

            try {
                // Update based on trip state
                if ($tripState === TripState::CONFIRMED) {

                    // Adding report to an CONFIRMED state trip
                    if ($trip->without_reimbursement) {
                        self::claimNothing($trip);
                    } else {
                        self::createOrUpdateExpenses($validatedExpensesData, $trip);
                    }

                    // Change the state to COMPLETED
                    $trip->update(['state' => TripState::COMPLETED]);
                }

                // Update the trip with the provided data
                $trip->update($validatedTripData);
                self::syncCompanions($trip, $companionIds);
                self::fitMealDeductionsToDuration($trip);

                if ($tripState === TripState::NEW && $switchedToWithoutReimbursement) {
                    self::removeReimbursement($trip);
                    self::removeConferenceFee($trip);
                }

                if($tripState === TripState::NEW){
                    $authUser = Auth::user();
                    $authUser->update($validatedUserData);
                }

                DB::commit();

            } catch (Exception $e) {
                DB::rollBack();
                Log::error('Updating a business trip failed', ['exception' => $e, 'trip_id' => $trip->id]);
                return redirect()
                    ->route('trip.edit', ['trip' => $trip])
                    ->with('message', 'Údaje o ceste neboli kvôli chybe aktualizované. Skúste to neskôr, prosím.');
            }
        }


        // Sending mails
        $message = MailMessageTexts::getDefaultMessageTextAdmin($trip);
        foreach (User::getAdminEmails() as $recipient) {
            // Create an instance of the SimpleMail class
            $email = new SimpleMail(
                $message,
                $recipient,
                'emails.updated_trip_admin',
                'Pracovné cesty - upravená cesta',
                route('trip.edit', $trip)
            );

            // Send the email
            Mail::to($recipient)->send($email);
        }

        if (self::isSyncRequired($oldTripData, $trip->getAttributes())) {
            if ($trip->user->pritomnostUser()->first()) {
                $status = SynchronizationController::updateSingleBusinessTrip($trip->id);

                if (!$status) {
                    // The trip itself is saved; only the attendance record is behind
                    return redirect()
                        ->route('trip.edit', ['trip' => $trip])
                        ->with('message', 'Doplnenú cestu sa nepodarilo zosynchronizovať s dochádzkovým systémom.')
                        ->with(FormDraft::SAVED_FLASH, true);
                }
            }
        }

        return redirect()
            ->route('trip.edit', ['trip' => $trip])
            ->with('message', 'Údaje o ceste boli úspešne aktualizované.')
            ->with(FormDraft::SAVED_FLASH, true);
    }

    private static function removeReimbursement(BusinessTrip $trip): void
    {
        $trip->reimbursement()->delete();
        $trip->update(['reimbursement_id' => null]);
    }

    private static function removeConferenceFee(BusinessTrip $trip): void
    {
        $trip->conferenceFee()->delete();
        $trip->update(['conference_fee_id' => null]);
        // Its invoices would be left where nobody can see or remove them (O49)
        app(ExpenseReceiptStore::class)->removeAllOf($trip, ReceiptKind::FEE_INVOICE);
    }

    /**
     * Filing the report of a trip without reimbursement: nothing is paid out, so no expense and no meal
     * allowance is claimed (only the conclusion is reported).
     */
    private static function claimNothing(BusinessTrip $trip): void
    {
        $trip->update(['meals_reimbursement' => false, 'not_reimbursed_meals' => null]);
    }

    /**
     * Adds or replaces the attachment of an existing trip (#205), on its own so that nothing else has to be
     * saved or filed with it. The old file is deleted only after the trip points to the new one.
     */
    public static function replaceAttachment(Request $request, BusinessTrip $trip): JsonResponse
    {
        $rules = array_filter(self::attachmentRules(), static fn ($rule) => $rule !== 'nullable');
        $request->validate(['upload_name' => ['required', ...$rules, new KeepableFileName()]]);

        $previous = $trip->upload_name;
        $file = $request->file('upload_name');
        $stored = Storage::disk('uploads')->putFile('', $file);

        try {
            $trip->update(['upload_name' => $stored, 'upload_original_name' => $file->getClientOriginalName()]);
        } catch (Exception $e) {
            Storage::disk('uploads')->delete($stored);
            throw $e;
        }

        if ($previous) {
            Storage::disk('uploads')->delete($previous);
        }

        return response()->json(['url' => route('trip.attachment', $trip), 'name' => $trip->attachmentLabel()]);
    }

    private static function isSyncRequired(array $oldTripData, array $tripData): bool {
        if ($oldTripData['datetime_start'] !== $tripData['datetime_start']) {
            return true;
        }
        if ($oldTripData['datetime_end'] !== $tripData['datetime_end']) {
            return true;
        }
        if ($oldTripData['type'] !== $tripData['type']) {
            return true;
        }

        return false;
    }


    /**
     * Updating state of the trip to cancelled
     * Adding cancellation reason
     * @throws ValidationException
     */
    public static function cancel(Request $request, BusinessTrip $trip): RedirectResponse
    {
        // Check if the trip is in a valid state for cancellation
        if (!in_array($trip->state, [TripState::NEW, TripState::CONFIRMED, TripState::CANCELLATION_REQUEST], true)) {
            throw ValidationException::withMessages(['state' => 'Invalid state for cancellation.']);
        }
        // Cancel the trip and add cancellation reason if provided
        $data = ['state' => TripState::CANCELLED];
        if ($request->has('cancellation_reason')) {
            $data['cancellation_reason'] = $request->input('cancellation_reason');
        }
        $trip->update($data);

        // Decrement the trips count for the country
        $trip->country->decrementTripsCount();

        //Send cancellation email to user
        // Retrieve user's email associated with the trip
        $message = MailMessageTexts::getDefaultMessageTextUser($trip)
        . ' bola stornovaná.';
        $recipient = $trip->user->email;
        $viewTemplate = 'emails.cancellation_user';
        // Create an instance of the SimpleMail class
        $email = new SimpleMail($message, $recipient, $viewTemplate, 'Pracovné cesty - stornovaná cesta', route('trip.edit', $trip));

        // Send the email
        Mail::to($recipient)->send($email);

        if ($trip->user->pritomnostUser()->first()) {
            $status = SynchronizationController::deleteCancelledBusinessTrip($trip->id);

            if (!$status) {
                return redirect()
                    ->route('trip.edit', ['trip' => $trip])
                    ->with('message', 'Stornovanú cestu sa nepodarilo odstrániť z dochádzkového systému.');
            }
        }

        return redirect()->route('trip.edit', $trip)->with('message', 'Cesta bola úspešne stornovaná.');
    }

    /**
     * Updating state of the trip to confirmed
     * @throws ValidationException|Exception
     */
    public static function confirm(Request $request, BusinessTrip $trip): RedirectResponse
    {
        // Check if the trip is in a valid state for confirmation
        if ($trip->state !== TripState::NEW) {
            throw ValidationException::withMessages(['state' => 'Invalid state for confirmation.']);
        }

        // Get the authenticated user's ID
        $targetUser = $trip->user;

        // Travellers outside the staff are linked to Pritomnost by a number the secretariat types in;
        // a number Pritomnost does not know would leave their absences unwritten.
        $rule = '';
        if($targetUser->user_type != UserType::EMPLOYEE){
            // Optional: externists and many students are not in Pritomnost at all (until stage 2 pairs accounts).
            $rule = ['nullable', 'int', Rule::exists(PritomnostUser::class, 'personal_id')];
        }

        // Validate the sofia_id
        $validatedData = $request->validate([
            'sofia_id' => 'required|string|max:40',
            'dochadzka_id' => $rule,
        ], [
            'dochadzka_id.exists' => 'Osobné číslo :input v Dochádzke neexistuje. Ak cestujúci v Dochádzke nie je, nechajte pole prázdne.',
        ]);

        // Check if the sofia_id is a duplicate
        if (BusinessTrip::isDuplicateSofiaId($validatedData['sofia_id'], $trip->id)) {
            return redirect()
                ->back()
                ->withErrors(["sofia_id" => "Tento identifikátor je už v systéme použitý."])
                ->withInput();
        }

        // Confirm the trip and record sofia_id
        $trip->update([
            'state' => TripState::CONFIRMED,
            'sofia_id' => $validatedData['sofia_id']
        ]);

        //record dochadzka_id
        $attendanceAccountNote = [];
        if($targetUser->user_type != UserType::EMPLOYEE){
            $targetUser->update([
                'personal_id_dochadzka' => $validatedData['dochadzka_id']
            ]);
            $attendanceAccountNote = ['warning' => $validatedData['dochadzka_id'] === null
                ? 'Cestujúci nie je prepojený s Dochádzkou, neprítomnosť počas cesty sa do nej nezapíše.'
                : self::whoHasAttendanceNumber($validatedData['dochadzka_id'])];
        }

        $recipient = $trip->user->email;
        $message = MailMessageTexts::getDefaultMessageTextUser($trip)
        . ' bola úspešne spracovaná administrátorom a bol jej pridelený identifikátor.' . PHP_EOL
        . 'Prosíme Vás, aby ste sa dostavili na podpísanie cestovného príkazu.';
        $viewTemplate = 'emails.sign_request_user';

        // Create an instance of the SimpleMail class
        $email = new SimpleMail($message, $recipient, $viewTemplate, 'Pracovné cesty - potvrdená cesta', route('trip.edit', $trip));

        // Send the email
        Mail::to($recipient)->send($email);

        if ($trip->user->pritomnostUser()->first()) {
            $status = SynchronizationController::createSingleBusinessTrip($trip->id, PritomnostAbsenceConfirmedStatus::UNCONFIRMED);

            if (!$status) {
                return redirect()
                    ->route('trip.edit', ['trip' => $trip])
                    ->with('message', 'Cestu sa nepodarilo zosynchronizovať s dochádzkovým systémom.')
                    ->with($attendanceAccountNote);
            }

            // Duplicitny mail z Aplikácia/class/day.php
            $message = 'Nová žiadosť na schválenie ' . PHP_EOL
            . 'Žiadateľ*ka: ' . $trip->user->pritomnostUser->name . ' ' . $trip->user->pritomnostUser->surname . PHP_EOL
            . 'Typ neprítomnosti: ' . $trip->type->inSlovak() . ' pracovná cesta' . PHP_EOL
            . 'Dátum: ' . SlovakDate::date($trip->datetime_start) . PHP_EOL
            . 'Pre schválenie žiadosti pokračujte do systému Prítomnosť na Pracovisku.';
            $viewTemplate = 'emails.synced_trip_request_admin';
            $subjectLine = 'Žiadosť o schválenie neprítomnosti (' . SlovakDate::date($trip->datetime_start) . ')';

            foreach (PritomnostUser::absenceApprovers() as $approver) {
                $recipient = $approver->email;
                $email = new SimpleMail($message, $recipient, $viewTemplate, $subjectLine);
                Mail::to($recipient)->send($email);
            }
        }

        return redirect()
            ->route('trip.edit', $trip)
            ->with('message', 'Cesta bola potvrdená, identifikátor zo systému SOFIA bol priradený.')
            ->with($attendanceAccountNote);
    }

    /**
     * The secretariat types the Pritomnost number by hand: naming its owner lets a typo that hits
     * somebody else be seen at once (task 1.3.16). Shown as a warning, which stays until it is read.
     * Until the accounts are paired in stage 2.
     */
    private static function whoHasAttendanceNumber(string $personalNumber): string
    {
        $owner = PritomnostUser::where('personal_id', $personalNumber)->firstOrFail();
        $note = "Osobné číslo {$personalNumber} patrí v Dochádzke osobe {$owner->name} {$owner->surname}.";

        if ($owner->status === PritomnostUserStatus::DISABLED) {
            $note .= ' Pozor: tento účet je v Dochádzke vypnutý, neprítomnosť sa vo výkaze stravného neprejaví.';
        }

        return $note;
    }

    /**
     * Updating state to closed
     * @throws ValidationException
     */
    public static function close(BusinessTrip $trip): RedirectResponse
    {
        // Check if the trip is in a valid state for closing
        if ($trip->state !== TripState::COMPLETED) {
            throw ValidationException::withMessages(['state' => 'Invalid state for closing.']);
        }

        //Close the trip
        $trip->update(['state' => TripState::CLOSED]);

        $recipient = $trip->user->email;
        $message = MailMessageTexts::getDefaultMessageTextUser($trip)
        . ' bola vyúčtovaná administrátorom.' . PHP_EOL .
        'Prosíme Vás, aby ste sa so všetkými potrebnými dokladmi dostavili na podpísanie vyúčtovania pracovnej cesty.';
        $viewTemplate = 'emails.accounting_sign_request_user';

        // Create an instance of the SimpleMail class
        $email = new SimpleMail($message, $recipient, $viewTemplate, 'Pracovné cesty - vyúčtovanie cesty', route('trip.edit', $trip));

        // Send the email
        Mail::to($recipient)->send($email);

        return redirect()->route('trip.edit', $trip)
            ->with('message', 'Stav cesty bol zmenený na Spracovaná. Na ceste už nie je možné vykonať žiadne zmeny.');
    }

    /**
     * Updating state of the trip to cancellation request
     * @throws ValidationException
     */
    public static function requestCancellation(Request $request, BusinessTrip $trip): RedirectResponse
    {
        // Validate the cancellation reason
        $validatedData = $request->validate([
            'cancellation_reason' => 'required|string|max:1000',
        ]);

        // Check if the current state of the trip allows cancellation request
        if (in_array($trip->state, [TripState::NEW, TripState::CONFIRMED], true)) {
            // Change the state to CANCELLATION_REQUEST
            $trip->update(['state' => TripState::CANCELLATION_REQUEST]);
            $trip->update($validatedData);

            // Send email notification to the admin
            $message = MailMessageTexts::getDefaultMessageTextAdmin($trip);
            foreach (User::getAdminEmails() as $recipient) {
                // Create an instance of the SimpleMail class
                $email = new SimpleMail(
                    $message,
                    $recipient,
                    'emails.cancellation_request_admin',
                    'Pracovné cesty - žiadosť o storno cesty',
                    route('trip.edit', $trip)
                );

                // Send the email
                Mail::to($recipient)->send($email);
            }
        } else {
            throw ValidationException::withMessages(['state' => 'Invalid state for cancellation request.']);
        }

        return redirect()->route('trip.edit', $trip->id)
            ->with('message', 'Žiadosť o storno bola úspešne odoslaná.');
    }

    /**
     * Adding comment to trip
     */
    public static function addComment(Request $request, BusinessTrip $trip): RedirectResponse
    {
        // Validate the incoming request
        $validatedData = $request->validate([
            'note' => 'required|string|max:5000',
        ]);

        // Update the trip's note with the new comment
        $trip->update($validatedData);

        // Send email notification to the admin
        $message = MailMessageTexts::getDefaultMessageTextAdmin($trip);
        foreach (User::getAdminEmails() as $recipient) {
            // Create an instance of the SimpleMail class
            $email = new SimpleMail(
                $message,
                $recipient,
                'emails.new_note_admin',
                'Pracovné cesty - pridaná nová poznámka',
                route('trip.edit', $trip)
            );

            // Send the email
            Mail::to($recipient)->send($email);
        }

        // Redirect or respond with a success message
        return redirect()->route('trip.edit', $trip->id)
            ->with('message', 'Poznámka pre administrátora bola pridaná.');
    }

    /**
     * Exports a PDF document based on a specific business trip and document type.
     *
     * Generates various types of PDF documents for business trips. The method
     * verifies the trip's existence and the PDF template, prepares data based on
     * the document type, and creates the PDF, which is returned as a binary file.
     *
     * @param int $tripId The ID of the business trip.
     * @param int $documentType ID of the document type to be exported.
     * @return JsonResponse|BinaryFileResponse Returns a JsonResponse in case of
     *         errors or a BinaryFileResponse with the generated PDF.
     * @throws Exception If there is an error during PDF creation or manipulation.
     * @example
     * $response = $object->exportPdf(123, 0);
     */
    public static function exportPdf(int $tripId, int $documentType): JsonResponse|BinaryFileResponse
    {
        $trip = BusinessTrip::find($tripId);
        $tripUserType = $trip->user->user_type;
        $tripState = $trip->state;
        if (!$trip) {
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
                    . ' -- '
                    . $trip->datetime_end->format('d.m.Y');

                $name = $trip->user->nameWithDegrees();

                $data = [
                    'orderNumber' => $trip->sofia_id,
                    'tripDuration' => $tripDurationFormatted,
                    'address' => $trip->place . ', ' . $trip->country->name,
                    'name' => $name,
                ];
                break;

            case DocumentType::COMPENSATION_AGREEMENT:
                if (!$tripUserType->isExternal()) {
                    return response()->json(['error' => 'Unauthorized document type for user.'], 403);
                }
                $contributions = $trip->contributions;
                $dean = Staff::where('position', PositionTitle::DEAN)->first();
                $secretary = Staff::where('position', PositionTitle::SECRETARY)->first();

        $grantee_id = $trip->sppSymbol?->grantee;
                $grantee_name = "";
        if ($grantee_id !== null && $grantee_id != $userIdWithoutGrantee) // this user is the grantee of SPP symbols whose field is left empty to be filled in manually
            $grantee_name = User::getFullNameOfUserWithID($grantee_id);

                $data = [
                    'firstName' => $trip->user->first_name,
                    'lastName' => $trip->user->last_name,
                    'academicDegree' => $trip->user->degrees(),
                    'address' => $trip->user->address,
                    'contributionA' => $contributions->contains('id', 1) ? '\checkmark\ ' : '',
                    'contributionB' => $contributions->contains('id', 2) ? '\checkmark\ ' : '',
                    'contributionC' => $contributions->contains('id', 3) ? '\checkmark\ ' : '',
                    'department' => $trip->user->department,
                    'place' => $trip->country->name . ', ' . $trip->place,
                    'datetimeStart' => $trip->datetime_start->format('d.m.Y'),
                    'datetimeEnd' => $trip->datetime_end->format('d.m.Y'),
                    'transportation' => $trip->transport->name,
                    'tripPurpose' => $trip
                            ->tripPurpose
                            ->name . (isset($trip->purpose_details) ? ' -- ' . $trip->purpose_details : ''),
                    'fund' => "",
                    'functionalRegion' => $trip->sppSymbol->functional_region ?? "",
                    'financialCentre' => $trip->sppSymbol->financial_centre ?? "",
                    'sppSymbol' => $trip->sppSymbol->spp_symbol ?? "",
                    'account' => $settings->value($trip->type === TripType::DOMESTIC ? 'account_domestic' : 'account_foreign'),
                    'grantee' => $grantee_name,
                    'iban' => $trip->iban,
                    'incumbentNameA' => $dean->incumbent_name ?? "",
                    'incumbentNameB' => $secretary->incumbent_name ?? "",
                    'positionNameA' => $dean->position_name ?? "",
                    'positionNameB' => $secretary->position_name ?? "",
                    'contributionAText' => $contributions->where('id', 1)->first()?->pivot->detail ?? "",
                    'contributionBText' => $contributions->where('id', 2)->first()?->pivot->detail ?? "",
                    'contributionCText' => $contributions->where('id', 3)->first()?->pivot->detail ?? "",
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
                if (!in_array($tripState, [TripState::COMPLETED, TripState::CLOSED], true)) {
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
                    ?? ($trip->participationExpense->amount_eur ?? "Nenárokujem si");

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
                    'travellingExpense' => $trip->travellingExpense->amount_eur ?? "Nenárokujem si",

                    // Ubytovanie
                    'accommodationExpense' => $trip->accommodationExpense->amount_eur ?? "Nenárokujem si",

                    // Stravne
                    'mealsReimbursement' => $mealsReimbursementText,

                    // Vlozne / konferencny poplatok
                    'participationExpense' => $participationExpense,

                    // Ine vydavky
                    'otherExpenses' => $trip->otherExpense->amount_eur ?? "Nenárokujem si",

                    'conclusion' => $trip->conclusion,
                    'iban' => $trip->iban,
                    'address' => $trip->user->address,

                    'withoutReimbursement' => $trip->without_reimbursement,
                    'mealsReimbursementBool' => $trip->meals_reimbursement && !$trip->without_reimbursement,
                    'mealsStart' => $trip->datetime_start,
                    'days' => self::getTripDurationInDays($trip),
                    'mealDeductions' => self::mealDeductionsToPrint($trip),
                ];
                break;

            case DocumentType::FOREIGN_REPORT:
                if (!in_array($tripState, [TripState::COMPLETED, TripState::CLOSED], true)) {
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
                    ?? ($trip->participationExpense->amount_eur ?? "Nenárokujem si");

                $participationExpenseForeign = self::prepaidFeeAmount($trip)
                    ?? ($trip->participationExpense->amount_foreign ?? "Nenárokujem si");

                $data = [
                    'sofiaID' => $trip->sofia_id,

                    'name' => $trip->user->first_name . ' ' . $trip->user->last_name,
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
                    'travellingExpenseForeign' => $trip->travellingExpense->amount_foreign ?? "Nenárokujem si",
                    'travellingExpense' => $trip->travellingExpense->amount_eur ?? "Nenárokujem si",

                    // Ubytovanie
                    'accommodationExpenseForeign' => $trip->accommodationExpense->amount_foreign ?? "Nenárokujem si",
                    'accommodationExpense' => $trip->accommodationExpense->amount_eur ?? "Nenárokujem si",

                    // Stravne
                    'mealsReimbursementForeign' => $mealsReimbursementText,
                    'mealsReimbursement' => $mealsReimbursementText,

                    // Vlozne / konferencny poplatok
                    'participationExpenseForeign' => $participationExpenseForeign,
                    'participationExpense' => $participationExpense,

                    // Poistenie
                    'insuranceExpenseForeign' => $trip->insuranceExpense->amount_foreign ?? "Nenárokujem si",
                    'insuranceExpense' => $trip->insuranceExpense->amount_eur ?? "Nenárokujem si",

                    // Ine vydavky
                    'otherExpensesForeign' => $trip->otherExpense->amount_foreign ?? "Nenárokujem si",
                    'otherExpenses' => $trip->otherExpense->amount_eur ?? "Nenárokujem si",

                    // Allowance (vreckove) is expected not to be reimbursed
		            'allowanceForeign' => "Nenárokujem si",
		            'allowance' => "Nenárokujem si",

                    // Zaloha
                    'advanceExpenseForeign' => $trip->advanceExpense->amount_foreign ?? "Nenárokujem si",
                    'advanceExpense' => $trip->advanceExpense->amount_eur ?? "Nenárokujem si",

                    'invitationCaseCharges' => $trip->expense_estimation,
                    'conclusion' => $trip->conclusion,
                    'iban' => $trip->iban,

                    'withoutReimbursement' => $trip->without_reimbursement,
                    'mealsReimbursementBool' => $trip->meals_reimbursement && !$trip->without_reimbursement,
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
            Log::info("Creating PDF object with template view path: " . $templatePath);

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

        return $amount === null ? null : $amount . self::PREPAID_MARK;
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
     * @param BusinessTrip $trip
     * @return int
     * @throws Exception
     */
    private static function getTripDurationInDays(BusinessTrip $trip): int
    {
        return $trip->durationInDays();
    }

    /**
     * @param Request $request
     * @return array
     * @throws Exception
     */
    private static function validateUserData(Request $request): array
    {
        $user = Auth::user();

        if (!$user) {
            throw new Exception();
        }

        $rule = 'nullable';
        if ($user->user_type->isExternal()) {
            $rule = 'required';
        }

        $rules = [
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            'academic_degrees' => 'nullable|string|max:30',
            'academic_degrees_after' => 'nullable|string|max:30',
            'department' => 'required|string|max:10',
            'address' => $rule . '|string|max:200',
        ];

        // Validate user data
        $validatedUserData = $request->validate($rules);
        return $validatedUserData;
    }

    /** Only the secretariat may type a personal number for the trip; a form without the field changes nothing. */
    private static function validatePersonalNumber(Request $request, BusinessTrip $trip): array
    {
        $validated = $request->validate(['personal_number' => 'sometimes|nullable|string|max:'.PersonalNumber::MAX_LENGTH]);

        return array_map(
            static fn (?string $typed) => PersonalNumber::overrideFrom($typed, $trip->user, DocumentSettings::current()),
            $validated
        );
    }

    /**
     * Until change auditing (2B.7) a correction of a closed trip leaves at least a trace in the log: who, which
     * trip and which of its columns changed. Values stay out of the log, they may be personal data. Changes in
     * related records (expenses, conference fee, the traveller's data) are not listed; auditing will cover them.
     * The trip is read again because it went through several updates.
     * A warning, because production logs nothing below that level (LOG_LEVEL, task 1.4.6).
     */
    private static function logClosedTripCorrection(BusinessTrip $trip, User $secretariat, array $attributesBefore): void
    {
        $changed = array_keys(array_diff_assoc($trip->fresh()->getAttributes(), $attributesBefore));

        Log::warning('Closed trip corrected by the secretariat', [
            'trip' => $trip->id,
            'user' => $secretariat->id,
            'changed' => array_values(array_diff($changed, ['updated_at'])),
        ]);
    }

    /**
     * The optional invoice for a conference fee paid in advance, sent with a new trip (O49); later it is added on
     * the trip page like a receipt. Same files and limits as receipts.
     *
     * @return list<UploadedFile>
     */
    private static function validateFeeInvoices(Request $request): array
    {
        $request->validate([
            'fee_invoices' => ['nullable', 'array', 'max:'.ExpenseReceiptController::MAX_RECEIPTS_PER_KIND],
            'fee_invoices.*' => [...self::attachmentRules(), new KeepableFileName()],
        ], [
            'fee_invoices.max' => 'Faktúr k vložnému môže byť najviac '.ExpenseReceiptController::MAX_RECEIPTS_PER_KIND.'.',
        ]);

        return array_values(array_filter((array) $request->file('fee_invoices')));
    }

    /** The source printed in the budget table of the control sheet and the payment order (task 1.6.5). */
    private static function fundingSource(BusinessTrip $trip, DocumentSettings $settings): string
    {
        $usualSource = $settings->value('funding_source');

        return $trip->sppSymbol?->fundingSource($usualSource) ?? $usualSource;
    }

    /**
     * A new trip starts at most a year back and two years ahead: a start outside is a mistyped year
     * (production 16. 11. 2026: 0206 instead of 2026). Existing trips are not held to this, so old ones stay editable.
     */
    private static function validateNewTripStart(Request $request): void
    {
        $request->validate([
            'datetime_start' => [
                'date',
                'after_or_equal:' . now()->subYears(self::NEW_TRIP_START_YEARS_BACK)->toDateTimeString(),
                'before_or_equal:' . now()->addYears(self::NEW_TRIP_START_YEARS_AHEAD)->toDateTimeString(),
            ],
        ], [
            'datetime_start.after_or_equal' => self::MISTYPED_START_YEAR,
            'datetime_start.before_or_equal' => self::MISTYPED_START_YEAR,
        ]);
    }

    /**
     * @param Request $request
     * @return array
     * @throws Exception
     */
    private static function validateUpdatableTripData(Request $request): array
    {
        $user = Auth::user();

        if (!$user) {
            throw new Exception();
        }

        $rules = [
            'transport_id' => 'required|exists:transports,id',
            'place_start' => 'required|string|max:200',
            'place_end' => 'required|string|max:200',
            'datetime_start' => 'required|date',
            'datetime_end' => ['required', 'date', 'after:datetime_start', new LastsAtMostAYear('datetime_start')],
            // #203: leave, cross the border, cross back, return - in this order
            'datetime_border_crossing_start' => 'sometimes|required|date|after_or_equal:datetime_start|before_or_equal:datetime_end',
            'datetime_border_crossing_end' => 'sometimes|required|date|after_or_equal:datetime_border_crossing_start|before_or_equal:datetime_end',
            'conclusion' => 'sometimes|nullable|string|max:5000',
        ];

        return $request->validate($rules);
    }

    /**
     * The identifier the trip should carry after this request: the posted one, or the current one when none was posted.
     *
     * @param BusinessTrip $trip
     * @param Request $request
     * @return string
     */
    private static function identifierRequestedFor(BusinessTrip $trip, Request $request): string
    {
        $validated = $request->validate(['sofia_id' => 'string|max:40']);

        return $validated['sofia_id'] ?? $trip->sofia_id;
    }

    /**
     * O20: a trip documents its purpose by a link or a document. A link that is the only such proof cannot be
     * emptied; older trips with neither stay editable.
     */
    private static function validateEventLink(Request $request, BusinessTrip $trip): array
    {
        $isOnlyProof = $trip->event_url !== null && $trip->event_url !== '' && $trip->upload_name === null;

        return $request->validate([
            'event_url' => [$isOnlyProof ? 'required' : 'nullable', 'url', 'max:200'],
        ], [
            'event_url.required' => self::LINK_OR_DOCUMENT_MESSAGE,
        ]);
    }

    /**
     * The institution the trip goes to: required for a new trip and once filled in; older trips without it stay editable.
     */
    private static function validateInstitution(Request $request, ?BusinessTrip $trip): array
    {
        $isRequired = $trip === null || $trip->institution !== null;

        return $request->validate([
            'institution' => [$isRequired ? 'required' : 'nullable', 'string', 'max:200'],
        ]);
    }

    /**
     * Colleagues travelling along, or null when the form did not offer the list (a section the user may not
     * change is disabled and sends nothing, so an empty choice cannot be told from an absent one otherwise).
     */
    private static function validateCompanions(Request $request, User $traveller): ?array
    {
        if (! $request->has(self::COMPANIONS_LISTED)) {
            return null;
        }

        $validated = $request->validate([
            'companions' => 'nullable|array',
            'companions.*' => ['integer', 'distinct', Rule::notIn([$traveller->id]), Rule::exists(User::class, 'id')],
        ]);

        return $validated['companions'] ?? [];
    }

    private static function syncCompanions(BusinessTrip $trip, ?array $companionIds): void
    {
        if ($companionIds !== null) {
            $trip->companions()->sync($companionIds);
        }
    }

    private static function validateFixedTripData(Request $request): array
    {
        $validatedData = $request->validate([
            'iban' => ['exclude_if:'.self::WITHOUT_REIMBURSEMENT.',true', 'required', 'string', ValidIban::required()],
            'country_id' => 'required|exists:countries,id',
            'transport_id' => 'required|exists:transports,id',
            'place' => 'required|string|max:200',
            'trip_purpose_id' => 'required|integer|min:0',
            'purpose_details' => 'nullable|string|max:200',
            // exclude_if below compares with this field; the boolean rule keeps both reading the same yes/no
            self::WITHOUT_REIMBURSEMENT => 'boolean',
            'spp_symbol_id' => 'exclude_if:'.self::WITHOUT_REIMBURSEMENT.',true|required|exists:spp_symbols,id',
        ]);

        // A trip "bez náhrady" is paid from no SPP symbol at all
        $validatedData[self::WITHOUT_REIMBURSEMENT] = $request->boolean(self::WITHOUT_REIMBURSEMENT);
        if ($validatedData[self::WITHOUT_REIMBURSEMENT]) {
            $validatedData['spp_symbol_id'] = null;
            $validatedData['iban'] = '';
        }

        // Set the type of trip based on the selected country
        $selectedCountry = $validatedData['country_id'];
        $validatedData['type'] = self::getTripType($selectedCountry);

        return $validatedData;
    }

    /**
     * @param Request $request
     * @return array
     */
    private static function validateReimbursementData(Request $request): array
    {
        if ($request->has('reimbursement')) {
            $validatedReimbursementData = $request->validate([
                'reimbursement_spp_symbol_id' => 'required|exists:spp_symbols,id',
                'reimbursement_date' => 'required|date',
            ]);

            return array(true, self::array_key_replace(
                'reimbursement_spp_symbol_id',
                'spp_symbol_id',
                $validatedReimbursementData
            ));
        }

        return array(false, array());
    }

    /**
     * @param Request $request
     * @return array
     */
    private static function validateConferenceFeeData(Request $request): array
    {
        if ($request->has('conference_fee')) {
            self::keepEuroAmountsInOneForm($request, ['amount']);
            $validatedConferenceFee = $request->validate([
                'organiser_name' => 'required|string|max:100',
                'ico' => 'nullable|string|max:8',
                'organiser_address' => 'required|string|max:200',
                'organiser_iban' => ['required', 'string', ValidIban::orIbanlessAccount()],
                // A fee abroad may be due in another currency ('USD 400'), so only an amount in euros is unified
                'amount' => 'required|string|max:20',
            ]);

            return array(true, self::array_key_replace(
                'organiser_iban',
                'iban',
                $validatedConferenceFee
            ));
        }

        return array(false, array());
    }

    /**
     * "12 €" or "150,-" is stored as "12" or "150", so the documents print it and write it out in words
     * (QA 13. 12.); what is not an amount is left for the validation to refuse.
     */
    private static function keepEuroAmountsInOneForm(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            $typed = $request->input($field);
            $amount = is_string($typed) ? EuroAmount::parse($typed) : null;
            if ($amount !== null) {
                $request->merge([$field => $amount->canonical()]);
            }
        }
    }

    /**
     * An amount typed before the check (QA 13. 12.) is kept as it is, so it does not block an unrelated correction;
     * a new or changed amount must be one.
     */
    private static function euroAmountRules(Request $request, string $field, ?string $stored): array
    {
        $rules = ['nullable', 'string', 'max:20'];
        if ($request->input($field) !== $stored) {
            $rules[] = new EuroAmountRule();
        }

        return $rules;
    }

    /**
     * @param BusinessTrip $trip
     * @param Request $request
     * @return array
     */
    private static function validateExpensesData(BusinessTrip $trip, Request $request): array
    {
        $expenses = ['travelling', 'accommodation', 'insurance', 'other'];
        if ($trip->conferenceFee === null) {
            $expenses[] = 'participation';
        }
        if ($trip->type === TripType::FOREIGN) {
            $expenses[] = 'advance';
        }
        $validatedExpensesData = [];

        foreach ($expenses as $expenseName) {
            self::keepEuroAmountsInOneForm($request, [$expenseName . '_expense_eur']);
            $rules = [
                $expenseName . '_expense_eur' => self::euroAmountRules($request, $expenseName . '_expense_eur', $trip->{$expenseName . 'Expense'}?->amount_eur),
                $expenseName . '_expense_not_reimburse' => 'nullable',
            ];

            if ($trip->type === TripType::FOREIGN) {
                $rules[$expenseName . '_expense_foreign'] = 'nullable|string|max:20';
            }
            $validatedExpenseData = $request->validate($rules);

            $defaults = [
                $expenseName . '_expense_eur' => null,
                $expenseName . '_expense_not_reimburse' => null,
            ];
            if ($trip->type === TripType::FOREIGN) {
                $defaults[$expenseName . '_expense_foreign'] = null;
            }
            $validatedExpensesData[$expenseName] = array_merge($defaults, $validatedExpenseData);
        }
        $validatedExpensesData = array_merge(
            $validatedExpensesData,
            ['expense_estimation' => null],
            $request->validate(['expense_estimation' => 'nullable|string|max:20']),
            ['no_meals_reimbursed' => $request->has('no_meals_reimbursed')]
        );
        return $validatedExpensesData;
    }

    /**
     * @param array $validatedExpensesData
     * @param BusinessTrip $trip
     * @return void
     */
    private static function createOrUpdateExpenses(array $validatedExpensesData, BusinessTrip $trip): void
    {
        $trip->update([
            'expense_estimation' => $validatedExpensesData['expense_estimation'],
            'meals_reimbursement' => !$validatedExpensesData['no_meals_reimbursed']
        ]);
        unset($validatedExpensesData['expense_estimation'], $validatedExpensesData['no_meals_reimbursed']);


        foreach ($validatedExpensesData as $name => $expenseData) {
            $data = [
                'amount_eur' => $expenseData[$name . '_expense_eur'],
                'amount_foreign' => $trip->type === TripType::FOREIGN ? $expenseData[$name . '_expense_foreign'] : null,
                'reimburse' => null === $expenseData[$name . '_expense_not_reimburse'],
            ];
            $expense = $trip->{$name . 'Expense'};
            if ($expense == null) {
                $expense = Expense::create($data);

                $trip->update([$name . '_expense_id' => $expense->id]);
                $trip->save();
            } else {
                $expense->update($data);
            }
        }
    }

    /**
     * @param Request $request
     * @return array
     */
    private static function validateTripContributionsData(Request $request): array
    {
        // Contributions validation
        $checkedContributions = [];
        $contributionIds = Contribution::all()->pluck( 'id');

        // Check for checked contributions checkboxes
        foreach ($contributionIds as $id) {
            if ($request->has('contribution_' . $id)) {
                $validatedContributionData = $request->validate([
                    'contribution_' . $id . '_detail' => 'nullable|string|max:200',
                ]);
                $updContributionData = self::array_key_replace(
                    'contribution_' . $id . '_detail',
                    'detail',
                    $validatedContributionData
                );
                $updContributionData['contribution_id'] = $id;
                $checkedContributions[$id] = $updContributionData;
            }
        }
        return $checkedContributions;
    }

    /**
     * @param array $validatedReimbursementData
     * @param $trip
     * @return void
     */
    private static function createOrUpdateReimbursement(array $validatedReimbursementData, $trip): void
    {
        $reimbursement = $trip->reimbursement;
        if ($reimbursement == null) {
            $reimbursement = Reimbursement::create($validatedReimbursementData);

            $trip->update(['reimbursement_id' => $reimbursement->id]);

        } else {
            $reimbursement->update($validatedReimbursementData);
        }
    }

    /**
     * @param array $validatedConferenceFeeData
     * @param $trip
     * @return void
     */
    private static function createOrUpdateConferenceFee(array $validatedConferenceFeeData, $trip): void
    {
        $conferenceFee = $trip->conferenceFee;
        if ($conferenceFee == null) {
            $conferenceFee = ConferenceFee::create($validatedConferenceFeeData);

            $trip->update(['conference_fee_id' => $conferenceFee->id]);

        } else {
            $conferenceFee->update($validatedConferenceFeeData);
        }
    }

    /**
     * @param array $validatedTripContributionsData
     * @param $trip
     * @return void
     */
    private static function createOrUpdateTripContributions(array $validatedTripContributionsData, $trip): void
    {
        $contributionIds = Contribution::all()->pluck( 'id');

        foreach ($contributionIds as $id) {
            if (array_key_exists($id, $validatedTripContributionsData)) {
                $tripContributionData = $validatedTripContributionsData[$id];
                $tripContributionData['business_trip_id'] = $trip->id;

                $foundContribution = $trip->contributions
                    ->where('id', $id)
                    ->first();

                if ($foundContribution == null) {
                    TripContribution::create($tripContributionData);

                } else {
                    $trip->contributions()
                        ->updateExistingPivot($tripContributionData['contribution_id'], $tripContributionData);
                }
            } else {
                $trip->contributions()->detach($id);
            }
        }
    }

    /**
     * @param Request $request
     * @param int $days
     * @return string
     */
    private static function validateMealsData(int $days, Request $request): string
    {
        return MealDeductions::fromTicked(
            $days,
            static fn (int $day, Meal $meal) => $request->has(self::MEAL_CHECKBOX_PREFIXES[$meal->value].$day)
        )->toFlags();
    }

    /**
     * @param int $selectedCountry
     * @return TripType
     */
    private static function getTripType(int $selectedCountry): TripType
    {
        return $selectedCountry === Country::getIdOf('Slovensko')
            ? TripType::DOMESTIC : TripType::FOREIGN;
    }

    /**
     * The meal deductions for the report, or null before the traveller has said anything about meals.
     */
    private static function mealDeductionsToPrint(BusinessTrip $trip): ?MealDeductions
    {
        return in_array($trip->not_reimbursed_meals, [null, ''], true) ? null : $trip->mealDeductions();
    }

    /**
     * After the dates of a trip change, its meal deductions have to cover exactly the new days (#204).
     */
    private static function fitMealDeductionsToDuration(BusinessTrip $trip): void
    {
        if ($trip->not_reimbursed_meals !== null) {
            $trip->update(['not_reimbursed_meals' => $trip->mealDeductions()->toFlags()]);
        }
    }
}
