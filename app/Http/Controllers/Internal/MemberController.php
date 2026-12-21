<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\UploadMemberPhotoRequest;
use App\Http\Requests\Organization\MemberFilterRequest;
use App\Http\Requests\Organization\StoreMemberRequest;
use App\Http\Requests\Organization\UpdateMemberRequest;
use App\Models\Member;
use App\Services\MediaService;
use App\Services\MemberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class MemberController extends Controller
{
    public function __construct(
        private readonly MemberService $memberService,
        private readonly MediaService $mediaService
    ) {
    }

    public function index(MemberFilterRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Member::class);

        return response()->json($this->memberService->list($request->validated()));
    }

    public function store(StoreMemberRequest $request): JsonResponse
    {
        $this->authorize('create', Member::class);

        $member = $this->memberService->create($request->validated(), $request->user());

        return response()->json(['data' => $member], 201);
    }

    public function show(Member $member): JsonResponse
    {
        $this->authorize('view', $member);

        return response()->json(['data' => $member->load(['division', 'position', 'publication'])]);
    }

    public function update(UpdateMemberRequest $request, Member $member): JsonResponse
    {
        $this->authorize('update', $member);

        $member = $this->memberService->update($member, $request->validated(), $request->user());

        return response()->json(['data' => $member]);
    }

    public function uploadPhoto(UploadMemberPhotoRequest $request, Member $member): JsonResponse
    {
        $this->authorize('update', $member);

        try {
            $member = $this->mediaService->uploadMemberPhoto($member, $request->file('photo'), $request->user());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Foto anggota berhasil diunggah.',
            'data' => $member,
        ]);
    }

    public function destroy(Request $request, Member $member): JsonResponse
    {
        $this->authorize('delete', $member);

        try {
            $this->memberService->delete($member, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Anggota dihapus.']);
    }
}
