<?php

use App\Enums\Permission;
use App\Http\Controllers\AbsenceApprovalController;
use App\Http\Controllers\BusinessTripController;
use App\Http\Controllers\CodebookController;
use App\Http\Controllers\DocumentSettingsController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SPPController;
use App\Http\Controllers\Trips\TripAttachmentController;
use App\Http\Controllers\Trips\TripController;
use App\Http\Controllers\Trips\TripDocumentController;
use App\Http\Controllers\Trips\TripNoteController;
use App\Http\Controllers\Trips\TripStateController;
use App\Http\Controllers\UserController;
use App\Services\AbsenceApproval;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Home
Route::get('/', static function () {
    return redirect()->route('homepage');
});

Route::get('/home', static function (Request $request, BusinessTripController $trips) {
    if (Auth::check()) {
        // Show trip index for logged-in user
        return $trips->index($request);
    }

    // General homepage
    return view('homepage');
})
    ->name('homepage');

// Instruction
Route::get('/instructions', static function () {
    return view('instructions');
})
    ->name('instructions');

// Business trip management
Route::controller(BusinessTripController::class)
    ->prefix('trips')
    ->name('trip.')
    ->group(static function () {
        // Everybody with an account travels; whose trip it is decides the trip policy
        Route::middleware('auth')
            ->group(static function () {
                // Show the create form
                Route::get('/create', 'create')
                    ->name('create');

                // Show the edit form
                Route::get('/{trip}/edit', 'edit')
                    ->can('view', 'trip')
                    ->name('edit');

                // Save a newly created business trip
                // Intended for the submit button in the create form
                Route::post('/', [TripController::class, 'store'])
                    ->name('store');

                // Update an existing business trip
                // Intended for the submit button in the edit form
                Route::put('/{trip}', [TripController::class, 'update'])
                    ->can('update', 'trip')
                    ->name('update');

                // The traveller asks to cancel the trip
                Route::put('/{trip}/request-cancel', [TripStateController::class, 'requestCancellation'])
                    ->can('requestCancellation', 'trip')
                    ->name('request-cancel');

                // Add a note for the secretariat
                Route::put('/{trip}/add-comment', [TripNoteController::class, 'store'])
                    ->can('update', 'trip')
                    ->name('add-comment');

                // All data of the trip as a PDF, from the current data
                Route::get('/{trip}/form', [TripDocumentController::class, 'tripForm'])
                    ->can('view', 'trip')
                    ->name('form');

                // Make an official document and keep it with the trip; download one made earlier
                Route::post('/{trip}/documents', [TripDocumentController::class, 'issue'])
                    ->can('update', 'trip')
                    ->name('documents.issue');
                Route::get('/{trip}/documents/{issuedDocument}', [TripDocumentController::class, 'download'])
                    ->scopeBindings()
                    ->can('view', 'trip')
                    ->name('documents.download');

                // Download attachment in the trip
                Route::get('/{trip}/attachment', [TripAttachmentController::class, 'show'])
                    ->can('view', 'trip')
                    ->name('attachment');

                // Add or replace the attachment, on its own (#205)
                Route::put('/{trip}/attachment', [TripAttachmentController::class, 'replace'])
                    ->can('replaceAttachment', 'trip')
                    ->name('attachment.replace');

                // Expense receipts (release 1.8): uploading as soon as chosen, all of a trip as one ZIP, one receipt, removing one
                Route::controller(ExpenseReceiptController::class)->scopeBindings()->group(static function () {
                    // Who may add or remove depends on the kind of receipt: the controller decides
                    Route::post('/{trip}/receipts', 'store')
                        ->can('update', 'trip')
                        ->name('receipts.store');
                    Route::get('/{trip}/receipts', 'downloadAll')
                        ->can('view', 'trip')
                        ->name('receipts');
                    Route::get('/{trip}/receipts/{receipt}', 'download')
                        ->can('view', 'trip')
                        ->name('receipt');
                    Route::delete('/{trip}/receipts/{receipt}', 'destroy')
                        ->can('update', 'trip')
                        ->name('receipt.delete');
                });

                // Route to list all the trips (index route)
                Route::get('/', 'index')
                    ->name('index');
            });

        Route::middleware(['auth', Authorize::using(Permission::PROCESS_TRIPS)])
            ->group(static function () {
                // Trip modifiers
                Route::put('/{trip}/cancel', [TripStateController::class, 'cancel'])
                    ->name('cancel');

                Route::put('/{trip}/confirm', [TripStateController::class, 'confirm'])
                    ->name('confirm');

                Route::put('/{trip}/close', [TripStateController::class, 'close'])
                    ->name('close');
            });
    });

// User management
Route::controller(UserController::class)
    ->prefix('user')
    ->group(static function () {
        // General user management routes
        Route::name('user.')
            ->group(static function () {
                // Invite a new user
                // Intended for the invitation submit button
                Route::post('/invite', 'invite')
                    ->middleware(['auth', Authorize::using(Permission::MANAGE_PEOPLE)])
                    ->name('invite');

                // Log user out
                Route::post('/logout', 'logout')
                    ->middleware('auth')
                    ->name('logout');

                Route::middleware('guest')
                    ->group(static function () {
                        // Log user in
                        // Intended for the login button
                        Route::post('/', 'authenticate')
                            ->middleware('throttle:login')
                            ->name('login');

                        // Show the registration form based on a given token
                        Route::get('/register', 'create')
                            ->name('register');

                        // Submit the registration form
                        Route::post('/register/store', 'store')
                            ->middleware('throttle:public-forms')
                            ->name('register-submit');
                    });
            });

        // Password reset routes
        Route::name('password.')
            ->middleware('guest')
            ->group(static function () {
                // Submit a password reset request
                Route::post('/forgot-password', 'forgotPassword')
                    ->middleware('throttle:public-forms')
                    ->name('email');

                // Show the password reset
                Route::get('/reset-password/{token}', static function ($token) {
                    return view('reset-password', ['token' => $token]);
                })
                    ->name('reset');

                // Submit new password
                Route::post('/reset-password', 'resetPassword')
                    ->middleware('throttle:public-forms')
                    ->name('update');
            });
    });

// The person's own data, defaults of their trips and login
Route::controller(ProfileController::class)
    ->prefix('profile')
    ->name('profile.')
    ->middleware('auth')
    ->group(static function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::put('/login', 'changeLogin')
            ->middleware('throttle:change-login')
            ->name('login');
    });

// The head of the department approves the absences of trips
Route::controller(AbsenceApprovalController::class)
    ->prefix('absences')
    ->name('absences.')
    ->middleware(['auth', Authorize::using(AbsenceApproval::GATE)])
    ->group(static function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'approve')->name('approve');
    });

// The people with an account
Route::controller(PeopleController::class)
    ->prefix('people')
    ->name('people.')
    ->middleware(['auth', Authorize::using(Permission::MANAGE_PEOPLE)])
    ->group(static function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{person}', 'edit')->can('manage', 'person')->name('edit');
        Route::put('/{person}', 'update')->can('manage', 'person')->name('update');
        Route::put('/{person}/activate', 'activate')->can('manage', 'person')->name('activate');
        Route::put('/{person}/deactivate', 'deactivate')->can('manage', 'person')->name('deactivate');
        Route::put('/{person}/roles', 'changeRoles')
            ->middleware(Authorize::using(Permission::ASSIGN_ROLES))
            ->name('roles');
    });

// The language switch, for guests too
Route::post('/language/{language}', LanguageController::class)->name('language');

// The choices of the trip form and the deadlines
Route::controller(CodebookController::class)
    ->prefix('codebooks')
    ->name('codebooks.')
    ->middleware(['auth', Authorize::using(Permission::MANAGE_SETTINGS)])
    ->group(static function () {
        Route::get('/', 'index')->name('index');
        Route::put('/deadlines', 'updateDeadlines')->name('deadlines');
        Route::post('/{codebook}', 'store')->name('store');
        Route::put('/{codebook}/{item}', 'update')->whereNumber('item')->name('update');
    });

// SPP management
// Functionaries and organisation details on the documents (release 1.6)
Route::controller(DocumentSettingsController::class)
    ->prefix('document-settings')
    ->name('document-settings.')
    ->middleware(['auth', Authorize::using(Permission::MANAGE_SETTINGS)])
    ->group(static function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
    });

Route::controller(SPPController::class)
    ->prefix('spp')
    ->name('spp.')
    ->middleware(['auth', Authorize::using(Permission::MANAGE_SETTINGS)])
    ->group(static function () {
        // Save a newly created SPP symbol
        // Intended for the submit button in the SPP form
        Route::post('/', 'store')
            ->name('store');

        // Show the SPP management form
        Route::get('/', 'manage')
            ->name('manage');

        // Deactivate an SPP symbol
        Route::put('/deactivate', 'deactivate')
            ->name('deactivate');

        // Activate an SPP symbol
        Route::put('/activate', 'activate')
            ->name('activate');

        // Edit an existing SPP symbol (pre-fill form)
        Route::get('/{id}/edit', 'edit')
            ->name('edit');

        // Update an existing SPP symbol
        Route::put('/{id}', 'update')
            ->name('update');
    });
