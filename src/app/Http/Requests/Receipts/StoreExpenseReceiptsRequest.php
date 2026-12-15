<?php

namespace App\Http\Requests\Receipts;

use App\Enums\ReceiptKind;
use App\Http\Controllers\ExpenseReceiptController;
use App\Models\BusinessTrip;
use App\Rules\AllowedAttachment;
use App\Rules\KeepableFileName;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Receipts of one kind of expense, uploaded to a trip. Who may manage that kind is decided by the controller
 * once the kind is known.
 */
class StoreExpenseReceiptsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route middleware decides who reaches the trip; the policy of the kind is checked by the controller
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(ReceiptKind::class)],
            'files' => ['required', 'array', 'min:1', $this->roomForReceipts()],
            'files.*' => [...AllowedAttachment::rulesForOptionalFile(), new KeepableFileName],
        ];
    }

    public function messages(): array
    {
        return [
            'kind.*' => 'Doklady možno priložiť len k cestovnému, ubytovaniu, vložnému, poisteniu, iným nákladom a k faktúre k vložnému.',
            'files.required' => 'Vyberte súbor s dokladom.',
        ];
    }

    public function kind(): ReceiptKind
    {
        return ReceiptKind::from($this->validated('kind'));
    }

    /** @return list<UploadedFile> */
    public function uploadedFiles(): array
    {
        return array_values(array_filter($this->file('files')));
    }

    /** At most MAX_RECEIPTS_PER_KIND receipts per kind of expense, counting those already kept. */
    private function roomForReceipts(): Closure
    {
        return function (string $attribute, mixed $files, Closure $fail): void {
            /** @var BusinessTrip $trip */
            $trip = $this->route('trip');
            $kind = ReceiptKind::tryFrom((string) $this->input('kind'));
            $kept = $kind ? $trip->receipts()->where('kind', $kind)->count() : 0;
            if ($kept + count(array_filter((array) $files)) > ExpenseReceiptController::MAX_RECEIPTS_PER_KIND) {
                $fail('K jednému druhu nákladov možno mať najviac '.ExpenseReceiptController::MAX_RECEIPTS_PER_KIND.' dokladov.');
            }
        };
    }
}
