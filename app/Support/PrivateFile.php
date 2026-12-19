<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class PrivateFile
{
    public static function storeUploadedFile(UploadedFile $file, string $directory, ?string $extension = null): string
    {
        $extension = strtolower($extension ?? $file->getClientOriginalExtension());
        if ($extension === '') {
            throw new RuntimeException('Ekstensi file tidak dapat ditentukan.');
        }

        $disk = Storage::disk('local');
        $directory = trim($directory, '/') . '/' . now()->format('Y/m');
        $storedName = Str::uuid()->toString() . '.' . $extension;
        $relativePath = $directory . '/' . $storedName;

        try {
            $stored = $disk->putFileAs($directory, $file, $storedName);
        } catch (\Throwable $e) {
            $disk->delete($relativePath);
            throw new RuntimeException('File gagal disimpan ke penyimpanan privat.', 0, $e);
        }

        if (! is_string($stored) || $stored === '' || ! $disk->exists($stored)) {
            $disk->delete($relativePath);
            throw new RuntimeException('File gagal disimpan ke penyimpanan privat.');
        }

        return $stored;
    }

    public static function putContents(string $path, string $contents): void
    {
        $disk = Storage::disk('local');

        try {
            $stored = $disk->put($path, $contents);
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw new RuntimeException('File gagal disimpan ke penyimpanan privat.', 0, $e);
        }

        if ($stored === false || ! $disk->exists($path)) {
            $disk->delete($path);
            throw new RuntimeException('File gagal disimpan ke penyimpanan privat.');
        }
    }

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
