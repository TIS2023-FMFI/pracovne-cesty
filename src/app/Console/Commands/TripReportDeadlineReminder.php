<?php

namespace App\Console\Commands;

use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Support\DayCount;
use App\Support\Deadlines;
use App\Support\SlovakDate;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TripReportDeadlineReminder extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'trip-reports:send-deadline-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sends deadline reminders for business trip reports.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $tripsAwaitingReport = BusinessTrip::awaitingReportEndedOn(Carbon::now()->subDays(Deadlines::reportDeadlineReminderAfterDays()))->with('user')->get();

        foreach ($tripsAwaitingReport as $trip) {
            try {
                $trip->user->mailLanguage()->during(fn () => $this->remind($trip));
            } catch (Throwable $e) {
                // One trip that cannot be reminded must not cost everybody after it their reminder
                Log::error('Sending a trip report deadline reminder failed', ['exception' => $e, 'trip_id' => $trip->id]);
            }
        }
    }

    private function remind(BusinessTrip $trip): void
    {
        $recipient = $trip->user->email;
        $deadline = $trip->reportDueOn();
        $daysLeft = Deadlines::reportDueDays() - Deadlines::reportDeadlineReminderAfterDays();
        $message = __('Upozorňujeme Vás, že o :days, :deadline, uplynie termín na podanie správy z pracovnej cesty ukončenej :end na mieste :place.', [
            'days' => DayCount::of($daysLeft),
            'deadline' => SlovakDate::date($deadline),
            'end' => SlovakDate::dateTime($trip->datetime_end),
            'place' => $trip->place,
        ]);
        $viewTemplate = 'emails.trip_report_reminder_user';

        $email = SimpleMail::inCurrentLanguage($message, $recipient, $viewTemplate, __('Pracovné cesty - blížiaci sa termín na podanie správy'), route('trip.edit', $trip));

        Mail::to($recipient)->send($email);
    }
}
