<?php

namespace App\Services;

use App\Enums\Language;
use App\Enums\ReceiptKind;
use App\Models\BusinessTrip;
use App\Models\ExpenseReceipt;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Keeps receipt files and their records together (application service): a file never stays without its record
 * or a record without its file. Files live on the private "uploads" disk, which the nightly backup covers.
 */
final class ExpenseReceiptStore
{
    private const DISK = 'uploads';

    private const DIRECTORY = 'receipts';

    /**
     * @param  array<string, list<UploadedFile>>  $filesByKind  validated: keys are ReceiptKind values
     * @return list<ExpenseReceipt>
     */
    public function add(BusinessTrip $trip, array $filesByKind, User $uploader): array
    {
        $stored = [];
        $receipts = [];
        try {
            foreach ($filesByKind as $kind => $files) {
                foreach ($files as $file) {
                    $path = $this->disk()->putFile(self::DIRECTORY.'/'.$trip->id, $file);
                    if ($path === false) {
                        throw new RuntimeException('A receipt could not be stored.');
                    }
                    $stored[] = $path;
                    $receipts[] = ExpenseReceipt::create([
                        'business_trip_id' => $trip->id,
                        'kind' => ReceiptKind::from($kind),
                        'original_name' => $file->getClientOriginalName(),
                        'stored_path' => $path,
                        'size_bytes' => $file->getSize(),
                        'uploaded_by' => $uploader->id,
                    ]);
                }
            }
        } catch (Throwable $e) {
            // The caller rolls the records back; the files written so far go with them
            $this->disk()->delete($stored);
            throw $e;
        }

        return $receipts;
    }

    /**
     * After a rolled back save: the records are gone, their files go too.
     *
     * @param  list<ExpenseReceipt>  $receipts
     */
    public function discardFiles(array $receipts): void
    {
        $this->disk()->delete(array_map(static fn (ExpenseReceipt $receipt) => $receipt->stored_path, $receipts));
    }

    public function remove(ExpenseReceipt $receipt): void
    {
        $receipt->delete();
        $this->disk()->delete($receipt->stored_path);
    }

    /**
     * Removes every receipt of one kind, e.g. the invoices when the conference fee is no longer requested.
     * The files go only once the surrounding transaction is committed, so a rolled-back save keeps them.
     */
    public function removeAllOf(BusinessTrip $trip, ReceiptKind $kind): void
    {
        $receipts = $trip->receipts()->where('kind', $kind)->get();
        $trip->receipts()->where('kind', $kind)->delete();

        DB::afterCommit(fn () => $this->discardFiles($receipts->all()));
    }

    public function exists(ExpenseReceipt $receipt): bool
    {
        return $this->disk()->exists($receipt->stored_path);
    }

    public function absolutePath(ExpenseReceipt $receipt): string
    {
        return $this->disk()->path($receipt->stored_path);
    }

    /**
     * All receipts of the trip in one ZIP file, a folder per kind of expense, or null when no receipt file is
     * left on the disk. The caller deletes the file.
     */
    public function zipOf(BusinessTrip $trip): ?string
    {
        $available = $trip->receipts->filter(fn (ExpenseReceipt $receipt) => $this->exists($receipt));
        if ($available->isEmpty()) {
            return null;
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'receipts');
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
            @unlink($zipPath);
            throw new RuntimeException('The receipts archive could not be created.');
        }

        $usedNames = [];
        foreach ($available as $receipt) {
            $name = self::uniqueName(Language::SLOVAK->during($receipt->kind->label(...)).'/'.self::safeFileName($receipt->original_name), $usedNames);
            $zip->addFile($this->absolutePath($receipt), $name);
        }
        if (! $zip->close()) {
            @unlink($zipPath);
            throw new RuntimeException('The receipts archive could not be written.');
        }

        return $zipPath;
    }

    /** The original name without any folder part, so that an entry cannot point outside its folder. */
    private static function safeFileName(string $originalName): string
    {
        $name = basename(str_replace('\\', '/', $originalName));

        return $name === '' || $name === '.' || $name === '..' ? 'doklad' : $name;
    }

    /**
     * "listok.pdf", then "listok (2).pdf", "listok (3).pdf" … Compared without regard to capitals, because
     * Windows would extract "Blocek.pdf" and "blocek.pdf" into the same file.
     */
    private static function uniqueName(string $name, array &$usedNames): string
    {
        $candidate = $name;
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $stem = $extension === '' ? $name : substr($name, 0, -strlen($extension) - 1);
        for ($copy = 2; isset($usedNames[mb_strtolower($candidate)]); $copy++) {
            $candidate = $stem.' ('.$copy.')'.($extension === '' ? '' : '.'.$extension);
        }
        $usedNames[mb_strtolower($candidate)] = true;

        return $candidate;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
