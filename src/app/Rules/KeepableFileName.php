<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** The original name of an uploaded file is kept to name the download; a name longer than its column cannot be. */
final class KeepableFileName implements ValidationRule
{
    private const MAX_LENGTH = 255;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value instanceof UploadedFile && mb_strlen($value->getClientOriginalName()) > self::MAX_LENGTH) {
            $fail(__('Názov súboru je príliš dlhý, skráťte ho na najviac :max znakov.', ['max' => self::MAX_LENGTH]));
        }
    }
}
