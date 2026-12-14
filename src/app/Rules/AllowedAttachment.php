<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * An attachment or an expense receipt of a trip: one of the agreed file types, judged by its name, and nothing that the server
 * would recognise as a program or a web page by its content.
 *
 * The name decides because the content-based guess is unreliable for office files: Word and Outlook
 * files are generic OLE or ZIP containers inside, so a content-only check (Laravel's "mimes") refuses
 * genuine invitations. The content check keeps a script from passing under an innocent name.
 */
final class AllowedAttachment implements ValidationRule
{
    /** Invitations and receipts (O20): PDF, pictures, Word, Excel, OpenDocument, plain text and e-mails. */
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'heic', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'txt', 'eml', 'msg'];

    /** Largest attachment accepted, in kilobytes (Laravel's `max` unit). */
    public const MAX_KILOBYTES = 10240;

    /** Content types (as the server recognises them) an attachment must never have: programs, scripts, web pages. */
    private const DANGEROUS_CONTENT_TYPES = [
        'text/x-php', 'application/x-php', 'application/x-httpd-php',
        'text/html', 'application/xhtml+xml', 'image/svg+xml',
        'text/javascript', 'application/javascript',
        'text/x-shellscript', 'application/x-sh',
        'application/x-executable', 'application/x-sharedlib', 'application/x-pie-executable',
        'application/x-dosexec', 'application/x-msdownload', 'application/vnd.microsoft.portable-executable',
    ];

    /** Validation rules of an optional attachment or receipt; a failed upload fails the `file` rule. */
    public static function rulesForOptionalFile(): array
    {
        return [
            'nullable',
            'file',
            'max:'.self::MAX_KILOBYTES,
            new self,
        ];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $nameExtension = strtolower($value->getClientOriginalExtension());
        $contentType = strtolower((string) $value->getMimeType());

        if (! in_array($nameExtension, self::EXTENSIONS, true) || in_array($contentType, self::DANGEROUS_CONTENT_TYPES, true)) {
            $fail('validation.mimes')->translate(['values' => implode(', ', self::EXTENSIONS)]);
        }
    }
}
