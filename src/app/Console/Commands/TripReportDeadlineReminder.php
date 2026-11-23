<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Carbon\Carbon;
use App\Models\BusinessTrip;
use App\Mail\SimpleMail;
use App\Support\SlovakDate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TripReportDeadlineReminder extends Command
{
    /** The report is due this many days after the trip ends, as the Compensation Agreement states. */
    private const REPORT_DUE_DAYS = 10;

    /**
     * Sent three days before the deadline, so the traveller still has time to file the report.
     * The mail says "o N dni": that plural fits 2 to 4 days left; reword it if the gap changes.
     */
    private const DAYS_SINCE_RETURN = 7;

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
    public function handle() {
        $tripsAwaitingReport = BusinessTrip::awaitingReportEndedOn(Carbon::now()->subDays(self::DAYS_SINCE_RETURN))->with('user')->get();

        foreach ($tripsAwaitingReport as $trip) {
            try {
                $this->remind($trip);
            } catch (Throwable $e) {
                // One trip that cannot be reminded must not cost everybody after it their reminder
                Log::error('Sending a trip report deadline reminder failed', ['exception' => $e, 'trip_id' => $trip->id]);
            }
        }
    }

    private function remind(BusinessTrip $trip): void
    {
        $recipient = $trip->user->email;
        $deadline = $trip->datetime_end->copy()->addDays(self::REPORT_DUE_DAYS);
        $daysLeft = self::REPORT_DUE_DAYS - self::DAYS_SINCE_RETURN;
        $message = 'Upozorňujeme Vás, že o ' . $daysLeft . ' dni, ' . SlovakDate::date($deadline)
            . ', uplynie termín na podanie správy z pracovnej cesty ukončenej '
            . SlovakDate::dateTime($trip->datetime_end) . ' na mieste ' . $trip->place . '.';
        $viewTemplate = 'emails.trip_report_reminder_user';

        $email = new SimpleMail($message, $recipient, $viewTemplate, 'Pracovné cesty - blížiaci sa termín na podanie správy', route('trip.edit', $trip));

        Mail::to($recipient)->send($email);
    }
}
