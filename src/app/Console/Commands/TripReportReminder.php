<?php

namespace App\Console\Commands;

use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Support\SlovakDate;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TripReportReminder extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'trip-reports:send-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sends reminders for business trip reports.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $tripsAwaitingReport = BusinessTrip::awaitingReportEndedOn(Carbon::yesterday())->with('user')->get();

        foreach ($tripsAwaitingReport as $trip) {
            try {
                $trip->user->mailLanguage()->during(fn () => $this->remind($trip));
            } catch (Throwable $e) {
                // One trip that cannot be reminded must not cost everybody after it their reminder
                Log::error('Sending a trip report reminder failed', ['exception' => $e, 'trip_id' => $trip->id]);
            }
        }
    }

    private function remind(BusinessTrip $trip): void
    {
        $recipient = $trip->user->email;
        $message = __('Vaša pracovná cesta na miesto :place bola ukončená dňa :end. Prosíme Vás o podanie správy z pracovnej cesty.', [
            'place' => $trip->place,
            'end' => SlovakDate::dateTime($trip->datetime_end),
        ]);
        $viewTemplate = 'emails.trip_report_reminder_user';

        $email = SimpleMail::inCurrentLanguage($message, $recipient, $viewTemplate, __('Pracovné cesty - upozornenie na podanie správy'), route('trip.edit', $trip));

        Mail::to($recipient)->send($email);
    }
}
