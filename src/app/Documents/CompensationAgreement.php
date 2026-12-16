<?php

namespace App\Documents;

use App\Enums\DocumentType;
use App\Enums\PositionTitle;
use App\Enums\TripType;
use App\Models\Staff;
use App\Models\User;
use App\Support\Deadlines;
use App\Support\SlovakDays;

/** The agreement on travel compensation, for travellers outside the faculty's staff. */
final class CompensationAgreement extends LatexDocument
{
    private const CHECKMARK = '\checkmark\ ';

    protected function type(): DocumentType
    {
        return DocumentType::COMPENSATION_AGREEMENT;
    }

    public function refusal(): ?string
    {
        return $this->trip->user->user_type->hasCompensationAgreement() ? null : 'Unauthorized document type for user.';
    }

    protected function values(): array
    {
        $trip = $this->trip;
        $contributions = $trip->contributions;
        $dean = Staff::where('position', PositionTitle::DEAN)->first();
        $secretary = Staff::where('position', PositionTitle::SECRETARY)->first();

        return [
            'firstName' => $trip->user->first_name,
            'lastName' => $trip->user->last_name,
            'academicDegree' => $trip->user->degrees(),
            'address' => $trip->user->address,
            'contributionA' => $contributions->contains('id', 1) ? self::CHECKMARK : '',
            'contributionB' => $contributions->contains('id', 2) ? self::CHECKMARK : '',
            'contributionC' => $contributions->contains('id', 3) ? self::CHECKMARK : '',
            'department' => $trip->user->department,
            'place' => $trip->country->name.', '.$trip->place,
            'datetimeStart' => $trip->datetime_start->format('d.m.Y'),
            'datetimeEnd' => $trip->datetime_end->format('d.m.Y'),
            'transportation' => $trip->transport->name,
            'tripPurpose' => $trip->tripPurpose->name.(isset($trip->purpose_details) ? ' -- '.$trip->purpose_details : ''),
            'fund' => '',
            'functionalRegion' => $trip->sppSymbol->functional_region ?? '',
            'financialCentre' => $trip->sppSymbol->financial_centre ?? '',
            'sppSymbol' => $trip->sppSymbol->spp_symbol ?? '',
            'account' => $this->settings->value($trip->type === TripType::DOMESTIC ? 'account_domestic' : 'account_foreign'),
            'grantee' => $this->granteeName(),
            'iban' => $trip->iban,
            'reportDueWithin' => SlovakDays::within(Deadlines::reportDueDays()),
            'incumbentNameA' => $dean->incumbent_name ?? '',
            'incumbentNameB' => $secretary->incumbent_name ?? '',
            'positionNameA' => $dean->position_name ?? '',
            'positionNameB' => $secretary->position_name ?? '',
            'contributionAText' => $contributions->where('id', 1)->first()?->pivot->detail ?? '',
            'contributionBText' => $contributions->where('id', 2)->first()?->pivot->detail ?? '',
            'contributionCText' => $contributions->where('id', 3)->first()?->pivot->detail ?? '',
        ];
    }

    /** Empty for the grantee whose field is filled in by hand (config cesty.spp_symbol_without_grantee_user_id). */
    private function granteeName(): string
    {
        $granteeId = $this->trip->sppSymbol?->grantee;
        if ($granteeId === null || $granteeId == config('cesty.spp_symbol_without_grantee_user_id')) {
            return '';
        }

        return User::getFullNameOfUserWithID($granteeId);
    }
}
