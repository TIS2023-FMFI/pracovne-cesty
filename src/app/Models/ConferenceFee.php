<?php

namespace App\Models;

use App\Casts\NormalizedIban;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ConferenceFee extends Model
{
    use HasFactory;

    protected $fillable = ['organiser_name', 'organiser_address', 'ico', 'iban', 'amount'];

    protected $casts = [
        'iban' => NormalizedIban::class,
    ];

    /**
     * Get the business trip associated with the conference fee
     *
     * @return HasOne
     */
    public function businessTrip(): HasOne
    {
        return $this->hasOne(BusinessTrip::class, 'conference_fee_id');
    }
}
