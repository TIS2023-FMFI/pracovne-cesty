<?php

namespace App\Listeners;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * How a mail listener behaves in the queue: a mail server that is down gets two more chances, a minute and
 * five minutes later (the scheduler empties the queue every minute), then the mail is given up, kept in
 * failed_jobs (`php artisan queue:retry all` sends it again) and logged.
 */
trait QueuedMail
{
    public int $tries = 3;

    /** @return list<int> seconds before the second and the third attempt */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function failed(object $event, Throwable $exception): void
    {
        Log::error('A trip mail could not be sent', [
            'mail' => static::class,
            'trip_id' => $event->trip->id,
            'exception' => $exception,
        ]);
    }
}
