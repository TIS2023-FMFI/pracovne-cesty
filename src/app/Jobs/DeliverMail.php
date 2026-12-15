<?php

namespace App\Jobs;

use App\Mail\SimpleMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * One finished mail to one recipient, sent from the queue, which the scheduler empties every minute (O7).
 *
 * One job per recipient: a mail server refusing one address is retried for that address only, the others do
 * not get their mail again. The mail is written when the action happens, so it tells the trip as it was then.
 * A mail server that is down gets two more chances, a minute and five minutes later, then the mail is given
 * up, kept in failed_jobs (`php artisan queue:retry all` sends it again) and logged.
 */
class DeliverMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly SimpleMail $mail) {}

    /** @return list<int> seconds before the second and the third attempt */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(): void
    {
        Mail::to($this->mail->recipient)->send($this->mail);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('A mail could not be sent', [
            'recipient' => $this->mail->recipient,
            'subject' => $this->mail->subjectLine,
            'exception' => $exception,
        ]);
    }
}
