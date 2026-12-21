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
     * Delete a stored private file only after canonical containment validation.
     *
     * When an allowed directory is supplied, the resolved file must also stay
     * inside that directory. Unverifiable, missing, non-file, or escaping paths
     * are never deleted.
     */
    public static function delete(string $path, ?string $allowedDirectory = null): bool
    {
        if (! self::isSafeRelativePath($path)) {
            return false;
        }

        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));

        if ($root === false) {
            return false;
        }

        $allowedRoot = $root;
        if ($allowedDirectory !== null) {
            $allowedDirectory = trim($allowedDirectory, '/');
            if (! self::isSafeRelativePath($allowedDirectory)) {
                return false;
            }

            $allowedRoot = realpath($disk->path($allowedDirectory));
            if ($allowedRoot === false || ! self::isContained($root, $allowedRoot)) {
                return false;
            }
        }

        $resolved = realpath($disk->path($path));
        if ($resolved === false || ! is_file($resolved) || ! self::isContained($root, $resolved)) {
            return false;
        }

        if ($allowedDirectory !== null && ! self::isContained($allowedRoot, $resolved)) {
            return false;
        }

        try {
            return (bool) $disk->delete($path);
        } catch (\Throwable) {
            return false;
        }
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

    private static function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || str_contains($path, ':')) {
            return false;
        }

        if (str_starts_with($path, '/')) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    private static function isContained(string $root, string $target): bool
    {
        $base = rtrim($root, DIRECTORY_SEPARATOR);
        $target = rtrim($target, DIRECTORY_SEPARATOR);

        if (DIRECTORY_SEPARATOR === '\\') {
            $base = strtolower($base);
            $target = strtolower($target);
        }

        return $target !== $base && str_starts_with($target, $base . DIRECTORY_SEPARATOR);
    }
}
