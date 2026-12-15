<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One stored organisation detail; read through App\Support\DocumentSettings, never directly by templates. */
class DocumentSetting extends Model
{
    use RecordsChanges;

    protected $fillable = ['key', 'value'];
}
