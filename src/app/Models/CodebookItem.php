<?php

namespace App\Models;

use App\Enums\Language;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\App;

/**
 * One choice of a list the secretariat keeps (App\Enums\Codebook). It is never deleted, because older trips
 * refer to it; a hidden one is only no longer offered to travellers.
 */
trait CodebookItem
{
    use RecordsChanges;

    public function initializeCodebookItem(): void
    {
        $this->mergeFillable(['name', 'name_en', 'user_visible']);
        $this->mergeCasts(['user_visible' => 'boolean']);
    }

    /** The name for the screen; the documents print `name`, which is always Slovak. */
    protected function localName(): Attribute
    {
        return Attribute::get(fn () => App::isLocale(Language::ENGLISH->value) && filled($this->name_en) ? $this->name_en : $this->name);
    }

    /** What travellers are offered. */
    public function scopeOffered(Builder $query): void
    {
        $query->where('user_visible', true);
    }

    /** The application itself relies on the item: it can be neither renamed nor hidden. */
    public function isFixed(): bool
    {
        return false;
    }
}
