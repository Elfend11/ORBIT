<?php

namespace App\Services;

use App\Http\Resources\Public\PublicMemberResource;
use App\Models\Activity;
use App\Models\Member;
use App\Models\OrganizationProfile;
use App\Models\Position;
use App\Models\PublicContent;
use App\Models\Division;
use App\Support\PrivateFile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PublicWebsiteService
{
    /**
     * @return array{profile: ?OrganizationProfile, divisions: \Illuminate\Support\Collection, positions: \Illuminate\Support\Collection}
     */
    public function organizationData(): array
    {
        return [
            'profile' => OrganizationProfile::where('is_published', true)->first(),
            'divisions' => Division::select('id', 'name', 'description')->orderBy('name')->get(),
            'positions' => Position::select('id', 'name', 'level', 'description')->orderBy('level')->get(),
        ];
    }

    public function organizationLogoPath(): ?string
    {
        $profile = OrganizationProfile::where('is_published', true)
            ->whereNotNull('logo_path')
            ->first();

        if (! $profile) {
            return null;
        }

        return $this->resolveExistingPrivateFile($profile->logo_path);
    }

    public function memberPhotoPath(Member $member): ?string
    {
        $eligible = Member::query()
            ->whereKey($member->id)
            ->where('status', 'active')
            ->whereHas('publication', fn ($q) => $q->where('is_published', true))
            ->first();

        if (! $eligible || ! $eligible->photo_path) {
            return null;
        }

        return $this->resolveExistingPrivateFile($eligible->photo_path);
    }

    public function members(array $filters): AnonymousResourceCollection
    {
        $query = Member::query()
            ->with(['division:id,name', 'position:id,name', 'publication:id,member_id,is_published,public_bio'])
            ->where('status', 'active')
            ->whereHas('publication', fn ($q) => $q->where('is_published', true));

        if (! empty($filters['generation'])) {
            $query->where('generation', $filters['generation']);
        }

        if (! empty($filters['division_id'])) {
            $query->where('division_id', $filters['division_id']);
        }

        return PublicMemberResource::collection(
            $query->orderBy('full_name')->paginate($filters['per_page'] ?? 15)
        );
    }

    /**
     * @return array{total_active_members: int, by_generation: \Illuminate\Support\Collection}
     */
    public function memberStatistics(): array
    {
        $byGeneration = Member::query()
            ->select('generation', DB::raw('COUNT(*) as total'))
            ->where('status', 'active')
            ->whereHas('publication', fn ($q) => $q->where('is_published', true))
            ->groupBy('generation')
            ->orderBy('generation')
            ->get();

        return [
            'total_active_members' => $byGeneration->sum('total'),
            'by_generation' => $byGeneration,
        ];
    }

    public function activities(array $filters): LengthAwarePaginator
    {
        return Activity::query()
            ->with('schedules')
            ->where('is_public', true)
            ->latest('id')
            ->paginate($filters['per_page'] ?? 10);
    }

    public function contents(array $filters): LengthAwarePaginator
    {
        return PublicContent::query()
            ->where('status', 'published')
            ->latest('updated_at')
            ->paginate($filters['per_page'] ?? 10);
    }

    public function findPublishedContent(string $slug): PublicContent
    {
        return PublicContent::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();
    }

    private function resolveExistingPrivateFile(string $path): ?string
    {
        try {
            $resolved = PrivateFile::path($path);
        } catch (RuntimeException) {
            return null;
        }

        return is_file($resolved) ? $resolved : null;
    }
}
