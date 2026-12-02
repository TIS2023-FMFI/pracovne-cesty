<?php

use App\Enums\PositionTitle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who approves absences in Pritomnost (1.6.8): the personal number of the department chair, kept by the secretariat
 * in the document settings instead of CESTY_ABSENCE_APPROVER_PERSONAL_ID in .env. The chair gets the number the
 * server uses today, so nobody has to type it. The previous version of the application keeps working.
 */
return new class extends Migration
{
    /** The approver set in Pritomnost ($request_validators) and in Cesty on the production server, checked 2. 12. 2026. */
    private const PRODUCTION_APPROVER = '10700490';

    public function up(): void
    {
        Schema::table('staff', static function (Blueprint $table) {
            $table->string('personal_id', 10)->nullable()->after('incumbent_name');
        });

        DB::table('staff')->where('position', PositionTitle::DAI_CHAIR->value)->update([
            'personal_id' => env('CESTY_ABSENCE_APPROVER_PERSONAL_ID') ?: self::PRODUCTION_APPROVER,
        ]);
    }

    public function down(): void
    {
        Schema::table('staff', static function (Blueprint $table) {
            $table->dropColumn('personal_id');
        });
    }
};
