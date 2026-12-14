<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * The validated content of a trip form, in the shape TripWorkflow saves it. A part the form does not send is null
 * (or empty) and stays as it is; a null reimbursement or conference fee of a correction removes it.
 */
final readonly class TripSubmission
{
    /**
     * @param  array<string, mixed>  $tripData  columns of the trip
     * @param  array<string, mixed>  $travellerData  columns of the traveller's profile
     * @param  list<int>|null  $companionIds  colleagues travelling along, null when the form did not offer the list
     * @param  array<int, array<string, mixed>>|null  $contributions  by contribution id
     * @param  array<string, mixed>|null  $expenses  the expenses of the report, null when nothing is claimed
     * @param  list<UploadedFile>  $feeInvoices  invoices of the conference fee
     */
    public function __construct(
        public array $tripData,
        public array $travellerData = [],
        public ?array $companionIds = null,
        public ?array $reimbursement = null,
        public ?array $conferenceFee = null,
        public ?array $contributions = null,
        public ?array $expenses = null,
        public array $feeInvoices = [],
        public ?UploadedFile $attachment = null,
        public ?string $ibanForProfile = null,
    ) {}
}
