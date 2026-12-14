<?php

namespace App\Http\Requests\Trips;

use App\Rules\AllowedAttachment;
use App\Rules\KeepableFileName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A new attachment of an existing trip (#205), sent on its own.
 */
class ReplaceTripAttachmentRequest extends FormRequest
{
    private const ATTACHMENT = 'upload_name';

    private const OPTIONAL = 'nullable';

    public function authorize(): bool
    {
        // The trip policy of the route decides
        return true;
    }

    public function rules(): array
    {
        $fileRules = array_filter(AllowedAttachment::rulesForOptionalFile(), static fn ($rule) => $rule !== self::OPTIONAL);

        return [self::ATTACHMENT => ['required', ...$fileRules, new KeepableFileName]];
    }

    public function attachment(): UploadedFile
    {
        return $this->file(self::ATTACHMENT);
    }
}
