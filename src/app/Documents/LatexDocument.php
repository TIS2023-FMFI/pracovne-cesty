<?php

namespace App\Documents;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Support\DocumentSettings;
use App\Support\PrintableText;
use Ismaelw\LaraTeX\LaraTeX;

/**
 * A PDF document typeset by LaTeX from resources/views/latex (Template Method: each document gives its
 * values, printing them is the same for all).
 */
abstract class LatexDocument implements TripDocument
{
    public function __construct(
        protected readonly BusinessTrip $trip,
        protected readonly DocumentSettings $settings,
    ) {}

    abstract protected function type(): DocumentType;

    /** @return array<string, mixed> what the template prints, before PrintableText makes it safe for LaTeX */
    abstract protected function values(): array;

    public function refusal(): ?string
    {
        return null;
    }

    public function produce(): ProducedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'document');
        (new LaraTeX('latex.'.$this->type()->fileName()))
            ->with(PrintableText::cleanAll($this->values() + $this->settings->forTemplates()))
            ->savePdf($path);

        return ProducedFile::pdf($path);
    }
}
