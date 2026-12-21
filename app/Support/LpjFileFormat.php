<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use RuntimeException;

final class LpjFileFormat
{
    public const MAX_SIZE_KB = 10240;

    /**
     * Supported LPJ formats that can be validated, stored, read, and extracted.
     *
     * @var array<string, string>
     */
    private const FORMATS = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /**
     * @return array<int, string>
     */
    public static function extensions(): array
    {
        return array_keys(self::FORMATS);
    }

    /**
     * @return array<int, string>
     */
    public static function mimeTypes(): array
    {
        return array_values(self::FORMATS);
    }

    public static function extensionForMime(string $mime): ?string
    {
        $normalized = strtolower(trim(explode(';', $mime)[0]));
        $extension = array_search($normalized, self::FORMATS, true);

        return $extension === false ? null : $extension;
    }

    public static function mimeForExtension(string $extension): ?string
    {
        return self::FORMATS[strtolower(trim($extension))] ?? null;
    }

    public static function isSupportedExtension(string $extension): bool
    {
        return self::mimeForExtension($extension) !== null;
    }

    public static function isSupportedMime(string $mime): bool
    {
        return self::extensionForMime($mime) !== null;
    }

    public static function matches(UploadedFile $file): bool
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $mime = (string) $file->getMimeType();

        return self::extensionForMime($mime) === $extension
            && self::isSupportedExtension($extension);
    }

    /**
     * Validate extension/MIME consistency at the service boundary.
     */
    public static function assertSupportedFile(UploadedFile $file): string
    {
        if (! self::matches($file)) {
            throw new RuntimeException(
                'Format file LPJ tidak didukung. Gunakan PDF atau DOCX dengan ekstensi dan tipe MIME yang sesuai.'
            );
        }

        return strtolower($file->getClientOriginalExtension());
    }

    /**
     * Shared validation rules for LPJ upload, reupload, and revision files.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function validationRules(string $field = 'document'): array
    {
        return [
            $field => [
                'required',
                'file',
                'extensions:' . implode(',', self::extensions()),
                'mimetypes:' . implode(',', self::mimeTypes()),
                'max:' . self::MAX_SIZE_KB,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    if (! self::matches($value)) {
                        $fail('Format file LPJ tidak valid. Ekstensi dan tipe MIME harus sesuai (PDF atau DOCX).');
                    }
                },
            ],
        ];
    }
}
