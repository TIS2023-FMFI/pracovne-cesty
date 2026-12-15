<?php

namespace App\Listeners;

use App\Events\NoteAdded;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Passes the note of the traveller to the secretariat.
 */
class NotifySecretariatOfNote implements ShouldQueue
{
    use QueuedMail, SendsTripMail;

    public function handle(NoteAdded $event): void
    {
        $this->mailSecretariat($event->trip, 'emails.new_note_admin', 'Pracovné cesty - pridaná nová poznámka');
    }
}
