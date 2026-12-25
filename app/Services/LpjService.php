<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\LpjDocument;
use App\Models\LpjDocumentVersion;
use App\Models\LpjExtraction;
use App\Support\LpjFileFormat;
use App\Support\PrivateFile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Smalot\PdfParser\Parser as PdfParser;
use ZipArchive;

class LpjService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function list(array $filters = []): LengthAwarePaginator
    {
        return LpjDocument::query()
            ->with(['activity:id,title,work_program_id', 'uploader:id,name', 'extraction:id,lpj_document_id,verified_by,verified_at'])
            ->when($filters['activity_id'] ?? null, fn ($q, $activityId) => $q->where('activity_id', $activityId))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('verification_status', $status))
            ->latest('id')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    public function store(UploadedFile $file, int $activityId, Admin $admin): LpjDocument
    {
        $extension = LpjFileFormat::assertSupportedFile($file);
        $path = PrivateFile::storeUploadedFile($file, 'lpj', $extension);

        try {
            return DB::transaction(function () use ($file, $activityId, $admin, $extension, $path) {
                $document = LpjDocument::create([
                    'activity_id' => $activityId,
                    'revision_number' => 1,
                    'original_filename' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_type' => $extension,
                    'file_size' => $file->getSize(),
                    'verification_status' => 'uploaded',
                    'uploaded_by' => $admin->id,
                ]);

                LpjDocumentVersion::create([
                    'lpj_document_id' => $document->id,
                    'revision_number' => 1,
                    'original_filename' => $document->original_filename,
                    'file_path' => $path,
                    'file_type' => $extension,
                    'file_size' => $document->file_size,
                    'uploaded_by' => $admin->id,
                    'revision_reason' => null,
                    'created_at' => now(),
                ]);

                $this->auditLogService->record(
                    $admin,
                    'upload',
                    'lpj_documents',
                    $document->id,
                    null,
                    $this->documentSnapshot($document)
                );

                return $document;
            }, 3);
        } catch (\Throwable $e) {
            PrivateFile::delete($path, 'lpj');
            throw $e;
        }
    }

    public function extract(LpjDocument $document, Admin $admin): LpjExtraction
    {
        if ($document->verification_status === 'verified') {
            throw new RuntimeException('Dokumen yang sudah terverifikasi tidak dapat diekstraksi ulang.');
        }

        if (! in_array($document->verification_status, ['uploaded', 'extracted'], true)) {
            throw new RuntimeException('Dokumen hanya dapat diekstraksi dari status uploaded atau extracted.');
        }

        $old = $this->documentSnapshot($document->fresh(['extraction']));

        try {
            return DB::transaction(function () use ($document, $admin, $old) {
                $text = $this->extractText($document);
                $parsed = $this->parseLpjText($text);

                $extraction = $document->extraction()->updateOrCreate(
                    ['lpj_document_id' => $document->id],
                    [
                        'activity_title' => $parsed['activity_title'],
                        'activity_date' => $parsed['activity_date'],
                        'location' => $parsed['location'],
                        'responsible_person' => $parsed['responsible_person'],
                        'implementation_results' => $parsed['implementation_results'],
                        'obstacles' => $parsed['obstacles'],
                        'solutions' => $parsed['solutions'],
                        'evaluation_recommendations' => $parsed['evaluation_recommendations'],
                        'raw_payload' => [
                            'text' => Str::limit($text, 20000, '...[truncated]'),
                            'parser' => $document->file_type,
                            'extracted_at' => now()->toIso8601String(),
                        ],
                        'verified_by' => null,
                        'verified_at' => null,
                    ]
                );

                $this->syncCommitteeMembers($extraction, $parsed['committee_members']);
                $this->syncFinancialItems($extraction, $parsed['financial_items']);

                $document->update(['verification_status' => 'extracted']);

                $this->auditLogService->record(
                    $admin,
                    'extract',
                    'lpj_documents',
                    $document->id,
                    $old,
                    $this->documentSnapshot($document->fresh(['extraction.committeeMembers', 'extraction.financialItems']))
                );

                return $document->fresh(['extraction.committeeMembers', 'extraction.financialItems'])->extraction;
            }, 3);
        } catch (\Throwable $e) {
            report($e);

            DB::transaction(function () use ($document, $admin, $old) {
                $locked = LpjDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
                $extraction = $locked->extraction()->with(['committeeMembers', 'financialItems'])->first();

                if ($extraction) {
                    $extraction->committeeMembers()->delete();
                    $extraction->financialItems()->delete();
                    $extraction->delete();
                }

                $locked->extraction()->create([
                    'raw_payload' => [
                        'error' => 'Ekstraksi gagal. Periksa format dan keterbacaan dokumen.',
                        'parser' => $locked->file_type,
                        'failed_at' => now()->toIso8601String(),
                    ],
                    'verified_by' => null,
                    'verified_at' => null,
                ]);

                $locked->update([
                    'verification_status' => 'rejected',
                    'reviewed_at' => null,
                    'reviewed_by' => null,
                ]);

                $this->auditLogService->record(
                    $admin,
                    'extract_failed',
                    'lpj_documents',
                    $locked->id,
                    $old,
                    $this->documentSnapshot($locked->fresh(['extraction']))
                );
            }, 3);

            throw $e;
        }
    }

    public function updateExtraction(LpjDocument $document, array $data, Admin $admin): LpjExtraction
    {
        return DB::transaction(function () use ($document, $data, $admin) {
            $locked = LpjDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing('extraction');
            $extraction = $locked->extraction;

            if (! $extraction) {
                throw new RuntimeException('Dokumen belum diekstraksi.');
            }

            if ($locked->verification_status === 'verified') {
                throw new RuntimeException('Dokumen yang sudah terverifikasi tidak dapat dikoreksi.');
            }

            if (! in_array($locked->verification_status, ['extracted', 'reviewed'], true)) {
                throw new RuntimeException('Dokumen harus melalui ekstraksi sebelum direview.');
            }

            $old = $this->documentSnapshot($locked->fresh(['extraction.committeeMembers', 'extraction.financialItems']));

            $extraction->fill(collect($data)->only([
                'activity_title',
                'activity_date',
                'location',
                'responsible_person',
                'implementation_results',
                'obstacles',
                'solutions',
                'evaluation_recommendations',
            ])->toArray());

            $payload = $extraction->raw_payload ?? [];
            $payload['last_reviewed_at'] = now()->toIso8601String();
            $payload['last_reviewed_by'] = $admin->id;
            $extraction->raw_payload = $payload;
            $extraction->save();

            if (array_key_exists('committee_members', $data)) {
                $this->syncCommitteeMembers($extraction, $data['committee_members'] ?? []);
            }

            if (array_key_exists('financial_items', $data)) {
                $this->syncFinancialItems($extraction, $data['financial_items'] ?? []);
            }

            $locked->update([
                'verification_status' => 'reviewed',
                'reviewed_at' => now(),
                'reviewed_by' => $admin->id,
            ]);

            $this->auditLogService->record(
                $admin,
                'review_extraction',
                'lpj_documents',
                $locked->id,
                $old,
                $this->documentSnapshot($locked->fresh(['extraction.committeeMembers', 'extraction.financialItems']))
            );

            return $locked->fresh(['extraction.committeeMembers', 'extraction.financialItems'])->extraction;
        }, 3);
    }

    public function verify(LpjDocument $document, Admin $admin): LpjDocument
    {
        return DB::transaction(function () use ($document, $admin) {
            $locked = LpjDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing('extraction');
            if (! $locked->extraction) {
                throw new RuntimeException('Dokumen belum diekstraksi sehingga tidak dapat diverifikasi.');
            }

            if ($locked->verification_status === 'verified') {
                throw new RuntimeException('Dokumen sudah terverifikasi.');
            }

            if ($locked->verification_status !== 'reviewed') {
                throw new RuntimeException('Dokumen harus direview terlebih dahulu sebelum diverifikasi.');
            }

            $old = $this->documentSnapshot($locked->fresh(['extraction']));

            $locked->extraction->update([
                'verified_by' => $admin->id,
                'verified_at' => now(),
            ]);
            $locked->update(['verification_status' => 'verified']);

            $this->auditLogService->record(
                $admin,
                'verify_extraction',
                'lpj_documents',
                $locked->id,
                $old,
                $this->documentSnapshot($locked->fresh(['extraction']))
            );

            return $locked->fresh(['extraction.committeeMembers', 'extraction.financialItems', 'uploader:id,name', 'extraction.verifier:id,name']);
        }, 3);
    }

    public function reject(LpjDocument $document, string $reason, Admin $admin): LpjDocument
    {
        return DB::transaction(function () use ($document, $reason, $admin) {
            $locked = LpjDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($locked->verification_status === 'verified') {
                throw new RuntimeException('Dokumen yang sudah terverifikasi tidak dapat ditolak.');
            }

            if ($locked->verification_status === 'rejected') {
                throw new RuntimeException('Dokumen sudah dalam status ditolak.');
            }

            $old = $this->documentSnapshot($locked->fresh(['extraction']));

            $locked->update([
                'verification_status' => 'rejected',
                'rejection_reason' => $reason,
                'rejected_at' => now(),
                'rejected_by' => $admin->id,
            ]);

            $this->auditLogService->record(
                $admin,
                'reject',
                'lpj_documents',
                $locked->id,
                $old,
                $this->documentSnapshot($locked->fresh(['extraction']))
            );

            return $locked->fresh(['uploader:id,name', 'rejector:id,name']);
        }, 3);
    }

    public function reupload(LpjDocument $document, UploadedFile $file, Admin $admin): LpjDocument
    {
        if ($document->verification_status !== 'rejected') {
            throw new RuntimeException('Hanya dokumen berstatus ditolak yang dapat diunggah ulang.');
        }

        $extension = LpjFileFormat::assertSupportedFile($file);
        $path = PrivateFile::storeUploadedFile($file, 'lpj', $extension);

        try {
            return DB::transaction(function () use ($document, $file, $admin, $extension, $path) {
                $locked = LpjDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();

                if ($locked->verification_status !== 'rejected') {
                    throw new RuntimeException('Hanya dokumen berstatus ditolak yang dapat diunggah ulang.');
                }

                $locked->load(['extraction.committeeMembers', 'extraction.financialItems']);
                $old = $this->documentSnapshot($locked);
                $newRevision = $locked->revision_number + 1;
                $rejectionReason = $locked->rejection_reason;

                LpjDocumentVersion::create([
                    'lpj_document_id' => $locked->id,
                    'revision_number' => $newRevision,
                    'original_filename' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_type' => $extension,
                    'file_size' => $file->getSize(),
                    'uploaded_by' => $admin->id,
                    'revision_reason' => $rejectionReason,
                    'created_at' => now(),
                ]);

                $extraction = $locked->extraction;
                if ($extraction) {
                    $extraction->committeeMembers()->delete();
                    $extraction->financialItems()->delete();
                    $extraction->delete();
                }

                $locked->update([
                    'original_filename' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_type' => $extension,
                    'file_size' => $file->getSize(),
                    'verification_status' => 'uploaded',
                    'rejection_reason' => null,
                    'rejected_at' => null,
                    'rejected_by' => null,
                    'reviewed_at' => null,
                    'reviewed_by' => null,
                    'uploaded_by' => $admin->id,
                    'revision_number' => $newRevision,
                ]);

                $this->auditLogService->record(
                    $admin,
                    'reupload',
                    'lpj_documents',
                    $locked->id,
                    $old,
                    $this->documentSnapshot($locked->fresh(['extraction']))
                );

                return $locked->fresh(['activity:id,title', 'uploader:id,name']);
            });
        } catch (\Throwable $e) {
            PrivateFile::delete($path, 'lpj');
            throw $e;
        }
    }

    public function revise(LpjDocument $verifiedDocument, UploadedFile $file, Admin $admin): LpjDocument
    {
        if ($verifiedDocument->verification_status !== 'verified') {
            throw new RuntimeException('Revisi pasca-verifikasi hanya dapat dibuat dari dokumen yang sudah terverifikasi.');
        }

        $extension = LpjFileFormat::assertSupportedFile($file);
        $path = PrivateFile::storeUploadedFile($file, 'lpj', $extension);

        try {
            return DB::transaction(function () use ($verifiedDocument, $file, $admin, $extension, $path) {
                $parent = LpjDocument::query()->whereKey($verifiedDocument->id)->lockForUpdate()->firstOrFail();

                if ($parent->verification_status !== 'verified') {
                    throw new RuntimeException('Revisi pasca-verifikasi hanya dapat dibuat dari dokumen yang sudah terverifikasi.');
                }

                $newRevision = $parent->revision_number + 1;
                $alreadyExists = LpjDocument::query()
                    ->where('parent_document_id', $parent->id)
                    ->where('revision_number', $newRevision)
                    ->exists();

                if ($alreadyExists) {
                    throw new RuntimeException('Revisi untuk dokumen terverifikasi ini sudah dibuat atau sedang diproses.');
                }

                $revision = LpjDocument::create([
                    'activity_id' => $parent->activity_id,
                    'parent_document_id' => $parent->id,
                    'revision_number' => $newRevision,
                    'original_filename' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_type' => $extension,
                    'file_size' => $file->getSize(),
                    'verification_status' => 'uploaded',
                    'uploaded_by' => $admin->id,
                ]);

                LpjDocumentVersion::create([
                    'lpj_document_id' => $revision->id,
                    'revision_number' => $newRevision,
                    'original_filename' => $revision->original_filename,
                    'file_path' => $path,
                    'file_type' => $extension,
                    'file_size' => $revision->file_size,
                    'uploaded_by' => $admin->id,
                    'revision_reason' => 'Revisi pasca-verifikasi dari LPJ #' . $parent->id,
                    'created_at' => now(),
                ]);

                $this->auditLogService->record(
                    $admin,
                    'revise',
                    'lpj_documents',
                    $revision->id,
                    ['parent_document_id' => $parent->id],
                    $this->documentSnapshot($revision)
                );

                return $revision->load(['activity:id,title', 'uploader:id,name', 'parentDocument:id,verification_status,revision_number']);
            });
        } catch (\Throwable $e) {
            PrivateFile::delete($path, 'lpj');

            if ($e instanceof QueryException && $this->isUniqueConstraintViolation($e)) {
                throw new RuntimeException('Revisi untuk dokumen terverifikasi ini sudah dibuat atau sedang diproses.', 0, $e);
            }

            throw $e;
        }
    }

    public function downloadPath(LpjDocument $document): string
    {
        $path = PrivateFile::path($document->file_path);
        if (! is_file($path)) {
            throw new RuntimeException('File LPJ tidak ditemukan di penyimpanan.');
        }

        return $path;
    }

    private function extractText(LpjDocument $document): string
    {
        $fullPath = PrivateFile::path($document->file_path);

        if (! is_file($fullPath)) {
            throw new RuntimeException('File LPJ tidak ditemukan di penyimpanan.');
        }

        return match (strtolower($document->file_type)) {
            'pdf' => $this->extractPdfText($fullPath),
            'docx' => $this->extractDocxText($fullPath),
            default => throw new RuntimeException('Tipe file tidak didukung untuk ekstraksi.'),
        };
    }

    private function extractPdfText(string $path): string
    {
        $parser = new PdfParser();
        $pdf = $parser->parseFile($path);
        $text = trim($pdf->getText());

        if ($text === '') {
            throw new RuntimeException('Ekstraksi PDF tidak menghasilkan teks. Dokumen mungkin berupa scan/gambar.');
        }

        return $text;
    }

    private function extractDocxText(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Dokumen DOCX tidak dapat dibuka.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false || trim($xml) === '') {
            throw new RuntimeException('Konten dokumen DOCX tidak ditemukan.');
        }

        $xml = str_replace(['</w:p>', '</w:tr>', '</w:tab>'], ["\n", "\n", "\t"], $xml);
        $text = strip_tags($xml);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        $text = trim($text);

        if ($text === '') {
            throw new RuntimeException('Ekstraksi DOCX tidak menghasilkan teks.');
        }

        return $text;
    }

    private function parseLpjText(string $text): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);

        return [
            'activity_title' => $this->matchField($normalized, ['nama kegiatan', 'judul kegiatan', 'kegiatan', 'nama program']),
            'activity_date' => $this->matchField($normalized, ['tanggal', 'waktu pelaksanaan', 'hari/tanggal']),
            'location' => $this->matchField($normalized, ['lokasi', 'tempat']),
            'responsible_person' => $this->matchField($normalized, ['penanggung jawab', 'pj', 'ketua pelaksana']),
            'implementation_results' => $this->matchSection($normalized, ['hasil kegiatan', 'pelaksanaan dan hasil', 'hasil pelaksanaan', 'pelaksanaan']),
            'obstacles' => $this->matchSection($normalized, ['kendala', 'hambatan']),
            'solutions' => $this->matchSection($normalized, ['solusi', 'upaya', 'tindak lanjut kendala']),
            'evaluation_recommendations' => $this->matchSection($normalized, ['rekomendasi', 'evaluasi dan rekomendasi', 'evaluasi', 'saran']),
            'committee_members' => $this->parseCommitteeMembers($normalized),
            'financial_items' => $this->parseFinancialItems($normalized),
        ];
    }

    private function matchField(string $text, array $labels): ?string
    {
        foreach ($labels as $label) {
            $pattern = '/(?:^|\n)\s*' . preg_quote($label, '/') . '\s*[:\-]\s*(.+)/iu';
            if (preg_match($pattern, $text, $m)) {
                $value = trim($m[1]);
                if ($value !== '') {
                    return Str::limit($value, 255, '');
                }
            }
        }

        return null;
    }

    private function matchSection(string $text, array $labels): ?string
    {
        foreach ($labels as $label) {
            $pattern = '/(?:^|\n)\s*' . preg_quote($label, '/') . '\s*[:\-]?\s*\n?(.*?)(?=\n\s*[A-Za-z ]{3,40}\s*[:\-]\s*|\n\s*\d+\.\s+[A-Z]|\z)/isu';
            if (preg_match($pattern, $text, $m)) {
                $value = trim($m[1]);
                if ($value !== '') {
                    return Str::limit($value, 5000, '...');
                }
            }
        }

        return null;
    }

    private function parseCommitteeMembers(string $text): array
    {
        $section = $this->matchSection($text, ['panitia', 'anggota panitia', 'susunan panitia', 'anggota/panitia']);
        if (! $section) {
            return [];
        }

        $members = [];
        foreach (preg_split('/\n/', $section) as $line) {
            $line = trim(preg_replace('/^[\-\*\d\.\)\s]+/', '', (string) $line) ?? (string) $line);
            if ($line === '' || strlen($line) < 3) {
                continue;
            }

            $name = $line;
            $role = null;
            if (preg_match('/^(.+?)\s*[-–:]\s*(.+)$/u', $line, $m)) {
                $name = trim($m[1]);
                $role = trim($m[2]);
            }

            if ($name !== '') {
                $members[] = [
                    'member_name' => Str::limit($name, 150, ''),
                    'role_name' => $role ? Str::limit($role, 100, '') : null,
                ];
            }
        }

        return array_slice($members, 0, 50);
    }

    private function parseFinancialItems(string $text): array
    {
        $items = [];
        $lines = preg_split('/\n/', $text) ?: [];

        $currentType = null;
        foreach ($lines as $line) {
            $trim = trim((string) $line);
            $lower = strtolower($trim);

            if (preg_match('/\b(pemasukan|pendapatan|income)\b/u', $lower)) {
                $currentType = 'income';
            }
            if (preg_match('/\b(pengeluaran|biaya|expense)\b/u', $lower)) {
                $currentType = 'expense';
            }

            if (preg_match('/^(?:[-*\d\.\)]+\s*)?(.+?)\s+(?:rp\.?\s*)?([\d\.\,]{3,})$/iu', $trim, $m)) {
                $desc = trim($m[1], " \t\n\r\0\x0B:-");
                $amount = $this->parseAmount($m[2]);
                if ($desc !== '' && $amount > 0 && ! in_array(strtolower($desc), ['total', 'jumlah'], true)) {
                    $items[] = [
                        'type' => $currentType ?? 'expense',
                        'description' => Str::limit($desc, 255, ''),
                        'amount' => $amount,
                    ];
                }
            }
        }

        return array_slice($items, 0, 100);
    }

    private function parseAmount(string $raw): float
    {
        $clean = preg_replace('/[^\d,\.]/', '', $raw) ?? $raw;
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $clean)) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $clean)) {
            $clean = str_replace(',', '', $clean);
        } else {
            $clean = str_replace(',', '.', $clean);
        }

        return (float) $clean;
    }

    private function syncCommitteeMembers(LpjExtraction $extraction, array $members): void
    {
        $extraction->committeeMembers()->delete();
        foreach ($members as $member) {
            $name = trim((string) ($member['member_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $extraction->committeeMembers()->create([
                'member_name' => Str::limit($name, 150, ''),
                'role_name' => isset($member['role_name']) && trim((string) $member['role_name']) !== ''
                    ? Str::limit(trim((string) $member['role_name']), 100, '')
                    : null,
            ]);
        }
    }

    private function syncFinancialItems(LpjExtraction $extraction, array $items): void
    {
        $extraction->financialItems()->delete();
        foreach ($items as $item) {
            $description = trim((string) ($item['description'] ?? ''));
            $type = $item['type'] ?? 'expense';
            if ($description === '' || ! in_array($type, ['income', 'expense'], true)) {
                continue;
            }
            $amount = (float) ($item['amount'] ?? 0);
            $extraction->financialItems()->create([
                'type' => $type,
                'description' => Str::limit($description, 255, ''),
                'amount' => $amount,
            ]);
        }
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = $exception->getMessage();

        return $driverCode === 1062
            || str_contains($message, 'Duplicate entry')
            || str_contains($message, 'UNIQUE constraint failed');
    }

    private function documentSnapshot(LpjDocument $document): array
    {
        $document->loadMissing(['extraction.committeeMembers', 'extraction.financialItems']);

        return [
            'id' => $document->id,
            'activity_id' => $document->activity_id,
            'original_filename' => $document->original_filename,
            'file_path' => $document->file_path,
            'file_type' => $document->file_type,
            'file_size' => $document->file_size,
            'verification_status' => $document->verification_status,
            'uploaded_by' => $document->uploaded_by,
            'extraction' => $document->extraction ? [
                'id' => $document->extraction->id,
                'activity_title' => $document->extraction->activity_title,
                'activity_date' => $document->extraction->activity_date,
                'location' => $document->extraction->location,
                'responsible_person' => $document->extraction->responsible_person,
                'implementation_results' => $document->extraction->implementation_results,
                'obstacles' => $document->extraction->obstacles,
                'solutions' => $document->extraction->solutions,
                'evaluation_recommendations' => $document->extraction->evaluation_recommendations,
                'verified_by' => $document->extraction->verified_by,
                'verified_at' => optional($document->extraction->verified_at)->toIso8601String(),
                'committee_members_count' => $document->extraction->committeeMembers->count(),
                'financial_items_count' => $document->extraction->financialItems->count(),
            ] : null,
        ];
    }
}
