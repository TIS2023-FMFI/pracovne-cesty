<?php

namespace App\Models;

use App\Enums\PositionTitle;
use Illuminate\Database\Eloquent\Model;

class Staff extends Model
{
    use RecordsChanges;

    /** The function whose holder approves absences in Pritomnost; personal_id is set only for it. */
    public const ABSENCE_APPROVER = PositionTitle::DAI_CHAIR;

    protected $fillable = ['position', 'position_name', 'incumbent_name', 'personal_id'];

    /** Personal number (in Pritomnost) of the person who approves absences; null when nobody is set. */
    public static function absenceApproverPersonalId(): ?string
    {
        return self::where('position', self::ABSENCE_APPROVER)->value('personal_id');
    }

    protected $casts = [
        'position' => PositionTitle::class,
    ];
}
