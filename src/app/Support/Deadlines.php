<?php

namespace App\Support;

use App\Enums\TripType;

/**
 * The deadlines of the trip process, as configured in config/cesty.php (deadlines).
 */
final class Deadlines
{
    /** The report is due this many days after the trip ends (O42, the Compensation Agreement). */
    public static function reportDueDays(): int
    {
        return (int) config('cesty.deadlines.report_due_days');
    }

    /** The traveller is reminded to file the report this many days after the trip ended. */
    public static function reportDeadlineReminderAfterDays(): int
    {
        return (int) config('cesty.deadlines.report_deadline_reminder_after_days');
    }

    /** Working days before its start a trip of this type should be planned. */
    public static function noticeWorkingDays(TripType $type): int
    {
        return (int) match ($type) {
            TripType::DOMESTIC => config('cesty.deadlines.domestic_notice_working_days'),
            TripType::FOREIGN => config('cesty.deadlines.foreign_notice_working_days'),
        };
    }

    public static function invitationValidDays(): int
    {
        return (int) config('cesty.deadlines.invitation_valid_days');
    }
}
