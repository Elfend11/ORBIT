<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\OrganizationProfileRequest;
use App\Http\Requests\Internal\UploadOrganizationLogoRequest;
use App\Models\OrganizationProfile;
use App\Services\MediaService;
use App\Services\OrganizationProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class OrganizationProfileController extends Controller
{
    public function __construct(
        private readonly OrganizationProfileService $organizationProfileService,
        private readonly MediaService $mediaService
    ) {
    }

    public function show(): JsonResponse
    {
        $this->authorize('viewAny', OrganizationProfile::class);

        return response()->json([
            'data' => $this->organizationProfileService->getProfile(),
        ]);
    }

    public function saveDraft(OrganizationProfileRequest $request): JsonResponse
    {
        $this->authorize('update', OrganizationProfile::class);

        $profile = $this->organizationProfileService->saveDraft($request->validated(), $request->user());

        return response()->json([
            'message' => 'Draft profil organisasi berhasil disimpan.',
            'data' => $profile,
        ]);
    }

    public function uploadLogo(UploadOrganizationLogoRequest $request): JsonResponse
    {
        $this->authorize('update', OrganizationProfile::class);

        try {
            $profile = $this->mediaService->uploadOrganizationLogo($request->file('logo'), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Logo organisasi berhasil diunggah ke draft.',
            'data' => $profile,
        ]);
    }

    public function publish(Request $request): JsonResponse
    {
        $this->authorize('update', OrganizationProfile::class);

        try {
            $profile = $this->organizationProfileService->publish($request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Profil organisasi berhasil diterbitkan.',
            'data' => $profile,
        ]);
    }
}
