<?php

namespace App\Providers;

use App\Events\CancellationRequested;
use App\Events\NoteAdded;
use App\Events\TripCancelled;
use App\Events\TripClosed;
use App\Events\TripConfirmed;
use App\Events\TripCreated;
use App\Events\TripUpdated;
use App\Listeners\AskToApproveAbsences;
use App\Listeners\NotifySecretariatOfCancellationRequest;
use App\Listeners\NotifySecretariatOfNewTrip;
use App\Listeners\NotifySecretariatOfNote;
use App\Listeners\NotifySecretariatOfTripUpdate;
use App\Listeners\NotifyTravellerOfCancellation;
use App\Listeners\NotifyTravellerOfClosing;
use App\Listeners\NotifyTravellerOfConfirmation;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        TripCreated::class => [NotifySecretariatOfNewTrip::class],
        TripUpdated::class => [NotifySecretariatOfTripUpdate::class],
        TripConfirmed::class => [NotifyTravellerOfConfirmation::class, AskToApproveAbsences::class],
        TripCancelled::class => [NotifyTravellerOfCancellation::class],
        CancellationRequested::class => [NotifySecretariatOfCancellationRequest::class],
        TripClosed::class => [NotifyTravellerOfClosing::class],
        NoteAdded::class => [NotifySecretariatOfNote::class],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
