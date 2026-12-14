<?php

namespace App\Casts;

use App\ValueObjects\Iban;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads and writes an account number without spaces. Rows stored earlier with spaces are not rewritten in bulk:
 * they are shown and printed without spaces at once and stored that way the next time somebody saves them.
 */
final class NormalizedIban implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : (string) Iban::of($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : (string) Iban::of((string) $value);
    }
}
