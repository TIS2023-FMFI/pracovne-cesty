<?php

namespace App\Models;

use App\Enums\ReceiptKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One receipt file for one kind of expense of a trip. */
class ExpenseReceipt extends Model
{
    public const MAX_PER_KIND = 10;

    protected $fillable = ['business_trip_id', 'kind', 'original_name', 'stored_path', 'size_bytes', 'uploaded_by'];

    protected $casts = [
        'kind' => ReceiptKind::class,
    ];

    public function businessTrip(): BelongsTo
    {
        return $this->belongsTo(BusinessTrip::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
