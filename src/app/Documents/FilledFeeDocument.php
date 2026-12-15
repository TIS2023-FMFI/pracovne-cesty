<?php

namespace App\Documents;

use App\Models\BusinessTrip;
use App\Support\DocumentSettings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The control sheet (Word) and the payment order (Excel) for a conference fee paid in advance: the
 * secretariat's template with its marks filled in (Template Method). Only a paid trip with such a fee has them.
 */
abstract class FilledFeeDocument implements TripDocument
{
    public function __construct(
        protected readonly BusinessTrip $trip,
        protected readonly DocumentSettings $settings,
    ) {}

    abstract protected function template(): FillableTemplate;

    /** @return array<string, string> mark => text */
    abstract protected function values(): array;

    public function refusal(): ?string
    {
        if ($this->trip->without_reimbursement) {
            return 'Nothing is paid out for a trip without reimbursement.';
        }
        if ($this->trip->conference_fee_id === null) {
            return 'Conference fee not requested.';
        }

        return null;
    }

    public function extension(): string
    {
        return $this->template()->extension();
    }

    public function download(string $fileName): BinaryFileResponse
    {
        $template = $this->template();

        return response()->download($template->filledWith($this->values()), $fileName, [
            'Content-Type' => $template->contentType(),
        ])->deleteFileAfterSend();
    }
}
