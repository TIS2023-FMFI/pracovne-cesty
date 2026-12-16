<?php

namespace App\Support;

use App\Enums\TripType;
use App\Models\DocumentSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;

/**
 * The deadlines of the trip process: what the secretariat stored, otherwise config/cesty.php (deadlines).
 */
final class Deadlines
{
    public const REPORT_DUE = 'report_due_days';

    public const REMINDER = 'report_deadline_reminder_after_days';

    public const DOMESTIC_NOTICE = 'domestic_notice_working_days';

    public const FOREIGN_NOTICE = 'foreign_notice_working_days';

    public const INVITATION_VALID = 'invitation_valid_days';

    private const ALL = [self::REPORT_DUE, self::REMINDER, self::DOMESTIC_NOTICE, self::FOREIGN_NOTICE, self::INVITATION_VALID];

    /** The report is due this many days after the trip ends (O42, the Compensation Agreement). */
    public static function reportDueDays(): int
    {
        return self::all()[self::REPORT_DUE];
    }

    /** The traveller is reminded to file the report this many days after the trip ended. */
    public static function reportDeadlineReminderAfterDays(): int
    {
        return self::all()[self::REMINDER];
    }

    /** Working days before its start a trip of this type should be planned. */
    public static function noticeWorkingDays(TripType $type): int
    {
        return match ($type) {
            TripType::DOMESTIC => self::all()[self::DOMESTIC_NOTICE],
            TripType::FOREIGN => self::all()[self::FOREIGN_NOTICE],
        };
    }

    public static function invitationValidDays(): int
    {
        return self::all()[self::INVITATION_VALID];
    }

    /** @return array<string, int> deadline => days */
    public static function all(): array
    {
        $stored = self::stored();

        return collect(self::ALL)->mapWithKeys(static fn (string $deadline) => [
            $deadline => (int) ($stored[$deadline] ?? config()->integer('cesty.deadlines.'.$deadline)),
        ])->all();
    }

    /** @param  array<string, int|string>  $days  validated, by deadline */
    public static function store(array $days): void
    {
        DB::transaction(static function () use ($days) {
            foreach (array_intersect_key($days, array_flip(self::ALL)) as $deadline => $value) {
                DocumentSetting::updateOrCreate(['key' => $deadline], ['value' => (string) (int) $value]);
            }
        });
        Once::flush();
    }

    /**
     * Read once per request or job: a list of trips asks for every trip on it.
     *
     * @return array<string, string>
     */
    private static function stored(): array
    {
        return once(static fn () => DocumentSetting::whereIn('key', self::ALL)->pluck('value', 'key')->all());
    }
}
