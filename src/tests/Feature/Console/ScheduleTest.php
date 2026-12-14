<?php

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The jobs the server's cron runs through `php artisan schedule:run`.
 */
class ScheduleTest extends TestCase
{
    public static function scheduledCommands(): array
    {
        return [
            'invitation clean-up, hourly' => ['invitation-links:cleanup', '0 * * * *'],
            'report reminder, daily at one' => ['trip-reports:send-reminders', '0 1 * * *'],
            'report deadline reminder, daily at one' => ['trip-reports:send-deadline-reminders', '0 1 * * *'],
        ];
    }

    #[DataProvider('scheduledCommands')]
    public function test_the_command_is_scheduled(string $command, string $cron): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $event) => str_contains((string) $event->command, $command));

        $this->assertCount(1, $events);
        $this->assertSame($cron, $events->first()->expression);
    }
}
