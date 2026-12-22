<?php

namespace Tests\MariaDb\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

trait InteractsWithPrivateStorage
{
    protected string $storageRoot = '';
    protected ?string $originalStorageRoot = null;

    /** @var array<int, string> */
    protected array $tempFiles = [];

    protected function setUpPrivateStorage(string $label): void
    {
        $this->originalStorageRoot = config('filesystems.disks.local.root');
        $this->storageRoot = storage_path(
            'framework/testing/disks/mariadb-' . $label . '-' . Str::lower(Str::random(16))
        );

        File::ensureDirectoryExists($this->storageRoot);
        config(['filesystems.disks.local.root' => $this->storageRoot]);
        Storage::forgetDisk('local');
    }

    protected function tearDownPrivateStorage(): void
    {
        if ($this->storageRoot !== '' && File::isDirectory($this->storageRoot)) {
            File::deleteDirectory($this->storageRoot);
        }

        if ($this->originalStorageRoot !== null) {
            config(['filesystems.disks.local.root' => $this->originalStorageRoot]);
            Storage::forgetDisk('local');
        }
    }

    protected function cleanupTempFiles(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];
    }

    protected function makeValidDocx(string $name = 'lpj.docx', string $activityTitle = 'Rapat Anggota'): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'orbit_lpj_');
        if ($tempPath === false) {
            throw new \RuntimeException('Unable to create temporary DOCX file.');
        }
        $this->tempFiles[] = $tempPath;

        $zip = new ZipArchive();
        if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to create DOCX archive.');
        }

        $lines = [
            'Judul Kegiatan: ' . $activityTitle,
            'Tanggal: 20 Desember 2026',
            'Lokasi: Aula Kampus',
            'Penanggung Jawab: Budi Santoso',
            'Hasil Kegiatan: Kegiatan berjalan lancar dan tepat waktu',
            'Kendala: Waktu persiapan terbatas',
            'Solusi: Koordinasi lebih awal dengan panitia',
            'Evaluasi dan Rekomendasi: Perlu dokumentasi yang lebih lengkap',
        ];

        $paragraphs = '';
        foreach ($lines as $line) {
            $escaped = htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $paragraphs .= '<w:p><w:r><w:t>' . $escaped . '</w:t></w:r></w:p>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body>' . $paragraphs . '</w:body></w:document>';
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        return new UploadedFile(
            $tempPath,
            $name,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );
    }

    protected function makeTempDocxPath(string $name = 'lpj.docx', string $activityTitle = 'Rapat Anggota'): string
    {
        $file = $this->makeValidDocx($name, $activityTitle);

        return $file->getPathname();
    }

    protected function makePngUploadedFile(string $name = 'image.png'): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'orbit_png_');
        if ($tempPath === false) {
            throw new \RuntimeException('Unable to create temporary PNG file.');
        }
        $this->tempFiles[] = $tempPath;

        // Valid 1x1 transparent PNG.
        $bytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );
        file_put_contents($tempPath, $bytes);

        return new UploadedFile($tempPath, $name, 'image/png', null, true);
    }
}
