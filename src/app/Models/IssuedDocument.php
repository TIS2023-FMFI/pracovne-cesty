<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A document made for a trip and kept as it was; a later change of the trip does not touch it. Written by DocumentArchive. */
class IssuedDocument extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['business_trip_id', 'document_type', 'file_name', 'content_type', 'stored_path', 'issued_by'];

    protected $casts = ['document_type' => DocumentType::class];

    public function businessTrip(): BelongsTo
    {
        return $this->belongsTo(BusinessTrip::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
