<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Member;
use App\Models\OrganizationProfile;
use App\Support\PrivateFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MediaService
{
    private const ALLOWED_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function uploadMemberPhoto(Member $member, UploadedFile $file, Admin $admin): Member
    {
        $newPath = $this->storeImage($file, 'members/photos');
        $oldPath = $member->photo_path;

        try {
            $member = DB::transaction(function () use ($member, $admin, $newPath) {
                $old = $member->toArray();
                $member->update(['photo_path' => $newPath]);
                $fresh = $member->fresh();

                $this->auditLogService->record(
                    $admin,
                    'upload_photo',
                    'members',
                    $member->id,
                    $old,
                    $fresh->toArray()
                );

                return $fresh->load(['division', 'position', 'publication']);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($newPath);
            throw $e;
        }

        if ($oldPath && $oldPath !== $newPath) {
            $this->deleteSafeFile($oldPath, 'members/photos/');
        }

        return $member;
    }

    public function uploadOrganizationLogo(UploadedFile $file, Admin $admin): OrganizationProfile
    {
        $newPath = $this->storeImage($file, 'organization/logo');
        $oldDraftPath = null;

        try {
            $profile = DB::transaction(function () use ($admin, $newPath, &$oldDraftPath) {
                $profile = OrganizationProfile::first();

                if (! $profile) {
                    throw new RuntimeException('Profil organisasi belum tersedia. Silakan simpan draft profil terlebih dahulu.');
                }

                $oldDraftPath = $profile->draft_logo_path;
                $profile->update([
                    'draft_logo_path' => $newPath,
                    'updated_by' => $admin->id,
                ]);

                $this->auditLogService->record(
                    $admin,
                    'upload_logo',
                    'organization_profiles',
                    $profile->id,
                    ['draft_logo_path' => $oldDraftPath],
                    ['draft_logo_path' => $newPath]
                );

                return $profile->fresh(['updater:id,name', 'publisher:id,name'])->makeVisible('draft_payload');
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($newPath);
            throw $e;
        }

        if ($oldDraftPath && $oldDraftPath !== $newPath) {
            $this->deleteSafeFile($oldDraftPath, 'organization/logo/');
        }

        return $profile;
    }

    private function storeImage(UploadedFile $file, string $directory): string
    {
        $mime = (string) $file->getMimeType();
        $extension = self::ALLOWED_MIME_EXTENSIONS[$mime] ?? null;

        if (! $extension) {
            throw new RuntimeException('Format gambar tidak didukung.');
        }

        return PrivateFile::storeUploadedFile($file, $directory, $extension);
    }

    private function deleteSafeFile(?string $path, string $requiredPrefix): void
    {
        if (! $path || ! str_starts_with($path, $requiredPrefix)) {
            return;
        }

        Storage::disk('local')->delete($path);
    }
}
