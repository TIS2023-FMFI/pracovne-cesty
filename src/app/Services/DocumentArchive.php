<?php

namespace App\Services;

use App\Documents\ProducedFile;
use App\Documents\TripDocument;
use App\Enums\DocumentType;
use App\Enums\Language;
use App\Models\BusinessTrip;
use App\Models\IssuedDocument;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Makes the official documents of a trip and keeps each as it was (application service): the file never stays
 * without its record or the record without its file. Files live on the private "uploads" disk, which the nightly
 * backup covers.
 */
final class DocumentArchive
{
    private const DISK = 'uploads';

    private const DIRECTORY = 'documents';

    /** @throws Throwable when the document cannot be produced or kept; nothing is kept then */
    public function issue(BusinessTrip $trip, DocumentType $type, TripDocument $document, User $issuer): IssuedDocument
    {
        $file = Language::SLOVAK->during($document->produce(...));
        $path = null;

        try {
            $path = $this->store($trip, $file);

            return IssuedDocument::create([
                'business_trip_id' => $trip->id,
                'document_type' => $type,
                'file_name' => $type->downloadNameFor($trip, $file->extension),
                'content_type' => $file->contentType,
                'stored_path' => $path,
                'issued_by' => $issuer->id,
            ]);
        } catch (Throwable $e) {
            if ($path !== null) {
                $this->disk()->delete($path);
            }
            throw $e;
        } finally {
            @unlink($file->path);
        }
    }

    public function exists(IssuedDocument $document): bool
    {
        return $this->disk()->exists($document->stored_path);
    }

    public function absolutePath(IssuedDocument $document): string
    {
        return $this->disk()->path($document->stored_path);
    }

    private function store(BusinessTrip $trip, ProducedFile $file): string
    {
        $name = bin2hex(random_bytes(20)).'.'.$file->extension;
        $path = $this->disk()->putFileAs(self::DIRECTORY.'/'.$trip->id, new File($file->path), $name);
        if ($path === false) {
            throw new RuntimeException('A document could not be stored.');
        }

        return $path;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
