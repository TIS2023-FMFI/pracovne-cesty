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
use App\Services\PritomnostGateway;
use App\Http\Requests\Trips\AddTripNoteRequest;
use App\Http\Requests\Trips\CancelTripRequest;
use App\Http\Requests\Trips\ConfirmTripRequest;
use App\Http\Requests\Trips\ReplaceTripAttachmentRequest;
use App\Http\Requests\Trips\RequestTripCancellationRequest;
use App\Http\Requests\Trips\StoreTripRequest;
use App\Http\Requests\Trips\UpdateTripRequest;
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
    /** Session key under which the query string of the last shown trip list is remembered. */
    public const LIST_QUERY_SESSION_KEY = 'trips.list_query';

    /** The trip is "bez náhrady": no SPP symbol, nothing to reimburse. */
    private const WITHOUT_REIMBURSEMENT = 'without_reimbursement';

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
                return redirect()->route('homepage')->withErrors('Účet sa nenašiel.');
            }
        }

        return view('business-trips.create', [
            'selectedUser' => $selectedUser,
            'personalNumber' => PersonalNumber::usualFor($selectedUser ?? Auth::user(), DocumentSettings::current()),
        ]);
    }

    /**
     * Parsing data from the $request in form
     * Also managing uploaded files from the form
     * Redirecting to the homepage
     * Sending mail with mail component to admin
     *
     * @throws Exception
     */
    public static function store(StoreTripRequest $request): RedirectResponse
    {
        $targetUser = $request->traveller();

        if (!$targetUser) {
            Log::error("User not found for ID: " . $request->input('target_user'));
            return redirect()->back()->withErrors("Účet sa nenašiel.");
        }

        $validatedUserData = $request->travellerData();
        $validatedTripData = $request->tripData();
        $companionIds = $request->companionIds();

        $validatedReimbursementData = $request->reimbursement();
        $isReimbursement = $validatedReimbursementData !== null;
        $validatedConferenceFeeData = $request->conferenceFee();
        $isConferenceFee = $validatedConferenceFeeData !== null;

        $validatedTripContributionsData = $request->contributionsOfExternalTraveller();
        $areContributions = $validatedTripContributionsData !== null;

        // Add the authenticated user's ID to the validated data
        $validatedTripData['user_id'] = $targetUser->id;

        // Invoices only come with a requested fee; the hidden fee section still sends its file input
        $feeInvoiceFiles = $request->feeInvoices();
        $feeInvoices = [];

        // Start DB transaction before writing
        DB::beginTransaction();

        try {
            // Logic to store iban
            if ($request->ibanForProfile() !== null) {
                User::updateIbanOfUserWithId($targetUser->id, $request->ibanForProfile());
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
            $file = $request->attachment();
            if ($file !== null) {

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
    public static function update(UpdateTripRequest $request, BusinessTrip $trip): RedirectResponse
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
            $validatedUserData = $request->travellerData();
            $validatedTripData = $request->correctedTripData();
            $companionIds = $request->companionIds();
            $validatedTripContributionsData = $request->contributions();
            $withoutReimbursement = $request->withoutReimbursement();
            $validatedReimbursementData = $request->reimbursement();
            $isReimbursement = $validatedReimbursementData !== null;
            $validatedConferenceFeeData = $request->conferenceFee();
            $isConferenceFee = $validatedConferenceFeeData !== null;

            $filesReport = $request->filesReport();
            if ($filesReport && $tripState !== TripState::CONFIRMED) {
                throw ValidationException::withMessages(['state' => 'Správu možno podať len pri potvrdenej ceste.']);
            }

            if ($request->claimsExpenses()) {
                $validatedExpensesData = $request->expenses();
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
                    $validatedUserData = $request->travellerData();
                    $validatedTripData = $request->editedTripData();
                    $companionIds = $request->companionIds();
                    $switchedToWithoutReimbursement = $validatedTripData[self::WITHOUT_REIMBURSEMENT];

                    break;

                case TripState::CONFIRMED:
                    $validatedTripData = $request->reportedTripData();

                    if (!$trip->without_reimbursement) {
                        $validatedExpensesData = $request->expenses();
                    }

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
                $status = app(PritomnostGateway::class)->moveTripAbsences($trip);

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
    public static function replaceAttachment(ReplaceTripAttachmentRequest $request, BusinessTrip $trip): JsonResponse
    {
        $previous = $trip->upload_name;
        $file = $request->attachment();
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
    public static function cancel(CancelTripRequest $request, BusinessTrip $trip): RedirectResponse
    {
        // Check if the trip is in a valid state for cancellation
        if (!in_array($trip->state, [TripState::NEW, TripState::CONFIRMED, TripState::CANCELLATION_REQUEST], true)) {
            throw ValidationException::withMessages(['state' => 'Invalid state for cancellation.']);
        }
        // Cancel the trip and add cancellation reason if provided
        $data = ['state' => TripState::CANCELLED, 'cancellation_reason' => $request->reasonFor($trip)];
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
            $status = app(PritomnostGateway::class)->removeTripAbsences($trip);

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
    public static function confirm(ConfirmTripRequest $request, BusinessTrip $trip): RedirectResponse
    {
        // Check if the trip is in a valid state for confirmation
        if ($trip->state !== TripState::NEW) {
            throw ValidationException::withMessages(['state' => 'Invalid state for confirmation.']);
        }

        // Get the authenticated user's ID
        $targetUser = $trip->user;

        $validatedData = ['sofia_id' => $request->identifier()];
        if ($request->linksAttendanceAccount()) {
            $validatedData['dochadzka_id'] = $request->attendanceNumber();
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
        . ' bola spracovaná a bol jej pridelený identifikátor.' . PHP_EOL
        . 'Prosíme Vás, aby ste sa dostavili na podpísanie cestovného príkazu.';
        $viewTemplate = 'emails.sign_request_user';

        // Create an instance of the SimpleMail class
        $email = new SimpleMail($message, $recipient, $viewTemplate, 'Pracovné cesty - potvrdená cesta', route('trip.edit', $trip));

        // Send the email
        Mail::to($recipient)->send($email);

        if ($trip->user->pritomnostUser()->first()) {
            $status = app(PritomnostGateway::class)->recordTripAbsences($trip, PritomnostAbsenceConfirmedStatus::UNCONFIRMED);

            if (!$status) {
                return redirect()
                    ->route('trip.edit', ['trip' => $trip])
                    ->with('message', 'Cestu sa nepodarilo zosynchronizovať s dochádzkovým systémom.')
                    ->with($attendanceAccountNote);
            }

            // Duplicitny mail z Aplikácia/class/day.php
            $message = 'Nová žiadosť na schválenie ' . PHP_EOL
            . 'Meno: ' . $trip->user->pritomnostUser->name . ' ' . $trip->user->pritomnostUser->surname . PHP_EOL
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
        . ' bola vyúčtovaná.' . PHP_EOL .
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
    public static function requestCancellation(RequestTripCancellationRequest $request, BusinessTrip $trip): RedirectResponse
    {
        $validatedData = ['cancellation_reason' => $request->reason()];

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
    public static function addComment(AddTripNoteRequest $request, BusinessTrip $trip): RedirectResponse
    {
        $validatedData = ['note' => $request->note()];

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
            ->with('message', 'Poznámka bola pridaná.');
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

    /** The source printed in the budget table of the control sheet and the payment order (task 1.6.5). */
    private static function fundingSource(BusinessTrip $trip, DocumentSettings $settings): string
    {
        $usualSource = $settings->value('funding_source');

        return $trip->sppSymbol?->fundingSource($usualSource) ?? $usualSource;
    }

    private static function syncCompanions(BusinessTrip $trip, ?array $companionIds): void
    {
        if ($companionIds !== null) {
            $trip->companions()->sync($companionIds);
        }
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
