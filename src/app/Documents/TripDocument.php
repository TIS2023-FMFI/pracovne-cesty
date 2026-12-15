<?php

namespace App\Documents;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * One document printed for a trip (Strategy): whether the trip has it, and the file itself.
 * DocumentType::documentFor() picks the right one.
 */
interface TripDocument
{
    /** Why the trip has no such document, for the 403 answer; null when it has one. */
    public function refusal(): ?string;

    public function extension(): string;

    /** @throws \Throwable when the document cannot be produced */
    public function download(string $fileName): BinaryFileResponse;
}
