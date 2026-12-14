<?php

namespace App\Rules;

/**
 * Shared validation rules for a required e-mail field (Shared Rule Definition).
 *
 * Laravel 10.x's built-in `email` rule lets control characters (CR, LF, ...)
 * through, so they are rejected explicitly.
 */
final class EmailAddress
{
    public const MAX_LENGTH = 127;

    private const CONTAINS_CONTROL_CHARACTER = '/[\x00-\x1F\x7F]/';

    /**
     * @return array<int, string>
     */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'email',
            'max:'.self::MAX_LENGTH,
            'not_regex:'.self::CONTAINS_CONTROL_CHARACTER,
        ];
    }
}
