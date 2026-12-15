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
            'mail queue, every minute' => ['queue:work', '* * * * *'],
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

    public function test_the_queue_worker_stops_in_time_and_never_runs_twice(): void
    {
        $worker = collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, 'queue:work'));

        // No permanent process on the server (O7): each minute the worker empties the queue and ends,
        // before the next minute's run; a worker hanging for some reason blocks the next ones for 10 minutes at most
        $this->assertStringContainsString('--stop-when-empty', $worker->command);
        $this->assertStringContainsString('--max-time=50', $worker->command);
        $this->assertTrue($worker->withoutOverlapping);
        $this->assertSame(10, $worker->expiresAt);
    }
}
