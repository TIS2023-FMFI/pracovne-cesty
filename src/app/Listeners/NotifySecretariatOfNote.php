<?php

namespace App\Listeners;

use App\Events\NoteAdded;

/**
 * Passes the note of the traveller to the secretariat.
 */
class NotifySecretariatOfNote
{
    use SendsTripMail;

    public function handle(NoteAdded $event): void
    {
        $this->mailSecretariat($event->trip, 'emails.new_note_admin', 'Pracovné cesty - pridaná nová poznámka');
    }
}
