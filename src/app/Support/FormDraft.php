<?php

namespace App\Support;

use App\Models\BusinessTrip;
use App\Models\User;

/**
 * Names the browser drafts of trip forms (UX 7.2, finding F8) and tells the page when a draft
 * may be forgotten. The drafts themselves live only in the browser (public/js/form-draft.js).
 */
final class FormDraft
{
    /** Flashed by a submission that saved its form: the next page lets the browser forget the draft. */
    public const SAVED_FLASH = 'form_draft_saved';

    /** Per author and traveller: a draft for one traveller must not fill another one's name into the form. */
    public static function newTripKey(User $author, User $traveller): string
    {
        return 'trip-new-' . $author->id . '-' . $traveller->id;
    }

    public static function tripKey(BusinessTrip $trip, User $editor): string
    {
        return 'trip-' . $trip->id . '-' . $editor->id;
    }
}
