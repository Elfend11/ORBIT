<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\PublicMemberFilterRequest;
use App\Http\Requests\Public\PublicPaginationFilterRequest;
use App\Http\Resources\Public\PublicActivityResource;
use App\Http\Resources\Public\PublicContentResource;
use App\Http\Resources\Public\PublicMemberResource;
use App\Http\Resources\Public\PublicOrganizationResource;
use App\Models\Member;
use App\Services\PublicWebsiteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicWebsiteController extends Controller
{
    public function __construct(private readonly PublicWebsiteService $publicWebsiteService)
    {
    }

    public function organization(): JsonResponse
    {
        $data = $this->publicWebsiteService->organizationData();

        return response()->json([
            'profile' => $data['profile'] ? new PublicOrganizationResource($data['profile']) : null,
            'divisions' => $data['divisions'],
            'positions' => $data['positions'],
        ]);
    }

    public function organizationLogo(): BinaryFileResponse
    {
        $path = $this->publicWebsiteService->organizationLogoPath();

        if ($path === null) {
            abort(404);
        }

        return response()->file($path);
    }

    public function memberPhoto(Member $member): BinaryFileResponse
    {
        $path = $this->publicWebsiteService->memberPhotoPath($member);

        if ($path === null) {
            abort(404);
        }

        return response()->file($path);
    }

    public function members(PublicMemberFilterRequest $request): AnonymousResourceCollection
    {
        return $this->publicWebsiteService->members($request->validated());
    }

    public function memberStatistics(): JsonResponse
    {
        return response()->json($this->publicWebsiteService->memberStatistics());
    }

    public function activities(PublicPaginationFilterRequest $request): AnonymousResourceCollection
    {
        $activities = $this->publicWebsiteService->activities($request->validated());

        return PublicActivityResource::collection($activities);
    }

    public function contents(PublicPaginationFilterRequest $request): AnonymousResourceCollection
    {
        $contents = $this->publicWebsiteService->contents($request->validated());

        return PublicContentResource::collection($contents);
    }

    public function showContent(string $slug): PublicContentResource
    {
        return new PublicContentResource($this->publicWebsiteService->findPublishedContent($slug));
    }
}
