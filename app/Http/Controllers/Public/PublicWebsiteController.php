<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\Public\PublicActivityResource;
use App\Http\Resources\Public\PublicContentResource;
use App\Http\Resources\Public\PublicMemberResource;
use App\Http\Resources\Public\PublicOrganizationResource;
use App\Models\Activity;
use App\Models\Division;
use App\Models\Member;
use App\Models\OrganizationProfile;
use App\Models\Position;
use App\Models\PublicContent;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicWebsiteController extends Controller
{
    public function organization(): JsonResponse
    {
        $profile = OrganizationProfile::where('is_published', true)->first();
        $divisions = Division::select('id', 'name', 'description')->orderBy('name')->get();
        $positions = Position::select('id', 'name', 'level', 'description')->orderBy('level')->get();

        return response()->json([
            'profile' => $profile ? new PublicOrganizationResource($profile) : null,
            'divisions' => $divisions,
            'positions' => $positions,
        ]);
    }

    public function organizationLogo(): BinaryFileResponse
    {
        $profile = OrganizationProfile::where('is_published', true)
            ->whereNotNull('logo_path')
            ->first();

        if (! $profile) {
            abort(404);
        }

        try {
            $path = PrivateFile::path($profile->logo_path);
        } catch (RuntimeException) {
            abort(404);
        }

        if (! is_file($path)) {
            abort(404);
        }

        return response()->file($path);
    }

    public function memberPhoto(Member $member): BinaryFileResponse
    {
        $eligible = Member::query()
            ->whereKey($member->id)
            ->where('status', 'active')
            ->whereHas('publication', fn ($q) => $q->where('is_published', true))
            ->first();

        if (! $eligible || ! $eligible->photo_path) {
            abort(404);
        }

        try {
            $path = PrivateFile::path($eligible->photo_path);
        } catch (RuntimeException) {
            abort(404);
        }

        if (! is_file($path)) {
            abort(404);
        }

        return response()->file($path);
    }

    public function members(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'generation' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Member::query()
            ->with(['division:id,name', 'position:id,name', 'publication:id,member_id,is_published,public_bio'])
            ->where('status', 'active')
            ->whereHas('publication', fn ($q) => $q->where('is_published', true));

        if (! empty($validated['generation'])) {
            $query->where('generation', $validated['generation']);
        }

        if (! empty($validated['division_id'])) {
            $query->where('division_id', $validated['division_id']);
        }

        $perPage = $validated['per_page'] ?? 15;

        return PublicMemberResource::collection($query->orderBy('full_name')->paginate($perPage));
    }

    public function memberStatistics(): JsonResponse
    {
        $byGeneration = Member::query()
            ->select('generation', DB::raw('COUNT(*) as total'))
            ->where('status', 'active')
            ->groupBy('generation')
            ->orderBy('generation')
            ->get();

        return response()->json([
            'total_active_members' => $byGeneration->sum('total'),
            'by_generation' => $byGeneration,
        ]);
    }

    public function activities(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = $validated['per_page'] ?? 10;

        $activities = Activity::query()
            ->with('schedules')
            ->where('is_public', true)
            ->latest('id')
            ->paginate($perPage);

        return PublicActivityResource::collection($activities);
    }

    public function contents(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = $validated['per_page'] ?? 10;

        $contents = PublicContent::query()
            ->where('status', 'published')
            ->latest('updated_at')
            ->paginate($perPage);

        return PublicContentResource::collection($contents);
    }

    public function showContent(string $slug): PublicContentResource
    {
        $content = PublicContent::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        return new PublicContentResource($content);
    }
}
