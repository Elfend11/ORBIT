<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PrivateFile
{
    /**
     * Resolve a stored path and guarantee it stays inside the private disk root.
     */
    public static function path(string $path): string
    {
        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $resolved = realpath($disk->path($path));

        if ($root === false || $resolved === false
            || ! str_starts_with($resolved, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('File tidak ditemukan di penyimpanan privat.');
        }

        return $resolved;
    }

    /**
     * Produce a safe client-facing filename for Content-Disposition.
     */
    public static function downloadName(string $name, string $fallback = 'download'): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);

        return $name !== '' ? $name : $fallback;
    }
}
