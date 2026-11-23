<?php

namespace App\Models;

use App\Enums\PositionTitle;
use Illuminate\Database\Eloquent\Model;

class Staff extends Model
{
    protected $fillable = ['position', 'position_name', 'incumbent_name'];

    protected $casts = [
        'position' => PositionTitle::class
    ];
}
