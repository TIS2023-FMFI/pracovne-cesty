<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transport extends Model
{
    use CodebookItem;

    public $timestamps = false;

    /**
     * Get the business trips associated with the means of transport
     */
    public function businessTrips(): HasMany
    {
        return $this->hasMany(BusinessTrip::class, 'transport_id');
    }
}
