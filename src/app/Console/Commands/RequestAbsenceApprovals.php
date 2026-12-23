<?php

namespace App\Console\Commands;

use App\Enums\Language;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\PritomnostUser;
use App\Services\AbsenceApproval;
use App\Support\SlovakDate;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/** One mail with everything that waits, instead of a mail about each trip; nothing is sent when nothing waits. */
class RequestAbsenceApprovals extends Command
{
    private const TEMPLATE = 'emails.absences_to_approve';

    protected $signature = 'absences:request-approval';

    protected $description = 'Asks the head of the department to approve the absences of confirmed trips.';

    public function handle(AbsenceApproval $approval): int
    {
        $trips = $approval->waiting();
        if ($trips->isNotEmpty()) {
            foreach (PritomnostUser::absenceApprovers() as $approver) {
                self::languageOf($approver)->during(fn () => $this->mailTo($approver, $trips));
            }
        }

        return self::SUCCESS;
    }

    /** The language the approver chose here; Slovak, like Pritomnost, for who never chose or has no account here. */
    private static function languageOf(PritomnostUser $approver): Language
    {
        return $approver->cestyUser?->mailLanguage() ?? Language::SLOVAK;
    }

    /** @param  Collection<int, BusinessTrip>  $trips */
    private function mailTo(PritomnostUser $approver, Collection $trips): void
    {
        $list = $trips->map(static fn (BusinessTrip $trip) => sprintf('%s: %s, %s – %s', $trip->user->fullName(), $trip->place,
            SlovakDate::date($trip->datetime_start), SlovakDate::date($trip->datetime_end)))->implode(PHP_EOL);
        $subject = __('Neprítomnosti na schválenie').' ('.$trips->count().')';

        Mail::to($approver->email)->send(SimpleMail::inCurrentLanguage($list, $approver->email, self::TEMPLATE, $subject, route('absences.index')));
    }
}
