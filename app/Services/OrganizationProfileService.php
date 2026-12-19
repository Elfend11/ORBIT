<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\OrganizationProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class OrganizationProfileService
{
    private const PROFILE_FIELDS = [
        'name',
        'tagline',
        'description',
        'vision',
        'mission',
        'email',
        'phone',
        'address',
    ];

    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function getProfile(): ?OrganizationProfile
    {
        return OrganizationProfile::with(['updater:id,name', 'publisher:id,name'])
            ->first()
            ?->makeVisible('draft_payload');
    }

    public function getPublishedProfile(): ?OrganizationProfile
    {
        return OrganizationProfile::where('is_published', true)->first();
    }

    public function saveDraft(array $data, Admin $admin): OrganizationProfile
    {
        return DB::transaction(function () use ($data, $admin) {
            $draftData = collect($data)->only(self::PROFILE_FIELDS)->toArray();
            $profile = OrganizationProfile::first();

            if (! $profile) {
                $profile = OrganizationProfile::create([
                    'name' => $draftData['name'],
                    'draft_payload' => $draftData,
                    'is_published' => false,
                    'updated_by' => $admin->id,
                ]);

                $this->auditLogService->record(
                    $admin,
                    'save_draft',
                    'organization_profiles',
                    $profile->id,
                    null,
                    ['draft_payload' => $draftData]
                );

                return $profile->fresh(['updater:id,name', 'publisher:id,name'])->makeVisible('draft_payload');
            }

            $oldDraft = $profile->draft_payload;
            $profile->update([
                'draft_payload' => $draftData,
                'updated_by' => $admin->id,
            ]);

            $this->auditLogService->record(
                $admin,
                'save_draft',
                'organization_profiles',
                $profile->id,
                ['draft_payload' => $oldDraft],
                ['draft_payload' => $draftData]
            );

            return $profile->fresh(['updater:id,name', 'publisher:id,name'])->makeVisible('draft_payload');
        });
    }

    public function publish(Admin $admin): OrganizationProfile
    {
        $oldPublishedLogo = null;
        $newPublishedLogo = null;

        $profile = DB::transaction(function () use ($admin, &$oldPublishedLogo, &$newPublishedLogo) {
            $profile = OrganizationProfile::first();

            if (! $profile) {
                throw new RuntimeException('Profil organisasi belum tersedia untuk diterbitkan.');
            }

            $draft = $profile->draft_payload;
            if (! is_array($draft) || empty($draft['name'])) {
                throw new RuntimeException('Tidak ada draft profil organisasi yang valid untuk diterbitkan.');
            }

            $old = $profile->only([...self::PROFILE_FIELDS, 'logo_path', 'is_published', 'published_at']);
            $publishData = collect($draft)->only(self::PROFILE_FIELDS)->toArray();

            $updates = [
                ...$publishData,
                'draft_payload' => null,
                'is_published' => true,
                'published_at' => now(),
                'published_by' => $admin->id,
                'updated_by' => $admin->id,
            ];

            $oldPublishedLogo = $profile->logo_path;
            if ($profile->draft_logo_path) {
                $newPublishedLogo = $profile->draft_logo_path;
                $updates['logo_path'] = $newPublishedLogo;
                $updates['draft_logo_path'] = null;
            } else {
                $newPublishedLogo = $profile->logo_path;
            }

            $profile->update($updates);

            $this->auditLogService->record(
                $admin,
                'publish',
                'organization_profiles',
                $profile->id,
                $old,
                $profile->fresh()->only([...self::PROFILE_FIELDS, 'logo_path', 'is_published', 'published_at'])
            );

            return $profile->fresh(['updater:id,name', 'publisher:id,name'])->makeVisible('draft_payload');
        });

        if ($oldPublishedLogo && $oldPublishedLogo !== $newPublishedLogo
            && str_starts_with($oldPublishedLogo, 'organization/')) {
            Storage::disk('local')->delete($oldPublishedLogo);
        }

        return $profile;
    }
}
