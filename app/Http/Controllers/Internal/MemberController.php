<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\UploadMemberPhotoRequest;
use App\Models\Member;
use App\Models\MemberPublication;
use App\Services\AuditLogService;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly MediaService $mediaService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Member::class);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Member::with(['division:id,name', 'position:id,name', 'publication']);

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(fn ($q) => $q->where('full_name', 'like', "%{$search}%")->orWhere('nim', 'like', "%{$search}%"));
        }

        return response()->json($query->orderBy('full_name')->paginate($validated['per_page'] ?? 15));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Member::class);

        $validated = $request->validate([
            'nim' => ['required', 'string', 'max:50', 'unique:members,nim'],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'generation' => ['required', 'integer', 'min:1990', 'max:2100'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'position_id' => ['nullable', 'integer', 'exists:positions,id'],
            'full_bio' => ['nullable', 'string'],
            'status' => ['nullable', 'string', 'in:active,inactive,alumni'],
            'is_published' => ['nullable', 'boolean'],
            'public_bio' => ['nullable', 'string', 'max:500'],
        ]);

        $member = DB::transaction(function () use ($validated, $request) {
            $member = Member::create(collect($validated)->except(['is_published', 'public_bio'])->toArray());

            MemberPublication::create([
                'member_id' => $member->id,
                'is_published' => (bool) ($validated['is_published'] ?? false),
                'public_bio' => $validated['public_bio'] ?? null,
                'consented_at' => ! empty($validated['is_published']) ? now() : null,
            ]);

            $this->auditLogService->record($request->user(), 'create', 'members', $member->id, null, $member->toArray());

            return $member->load(['division', 'position', 'publication']);
        });

        return response()->json(['data' => $member], 201);
    }

    public function show(Member $member): JsonResponse
    {
        $this->authorize('view', $member);

        return response()->json(['data' => $member->load(['division', 'position', 'publication'])]);
    }

    public function update(Request $request, Member $member): JsonResponse
    {
        $this->authorize('update', $member);

        $validated = $request->validate([
            'nim' => ['sometimes', 'string', 'max:50', 'unique:members,nim,'.$member->id],
            'full_name' => ['sometimes', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'generation' => ['sometimes', 'integer', 'min:1990', 'max:2100'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'position_id' => ['nullable', 'integer', 'exists:positions,id'],
            'full_bio' => ['nullable', 'string'],
            'status' => ['sometimes', 'string', 'in:active,inactive,alumni'],
            'is_published' => ['sometimes', 'boolean'],
            'public_bio' => ['nullable', 'string', 'max:500'],
        ]);

        $member = DB::transaction(function () use ($validated, $member, $request) {
            $old = $member->toArray();
            $member->update(collect($validated)->except(['is_published', 'public_bio'])->toArray());

            if (array_key_exists('is_published', $validated) || array_key_exists('public_bio', $validated)) {
                $pub = $member->publication()->firstOrNew(['member_id' => $member->id]);
                if (array_key_exists('is_published', $validated)) {
                    $pub->is_published = (bool) $validated['is_published'];
                    $pub->consented_at = $pub->is_published ? ($pub->consented_at ?? now()) : null;
                }
                if (array_key_exists('public_bio', $validated)) {
                    $pub->public_bio = $validated['public_bio'];
                }
                $pub->save();
            }

            $this->auditLogService->record($request->user(), 'update', 'members', $member->id, $old, $member->fresh()->toArray());

            return $member->load(['division', 'position', 'publication']);
        });

        return response()->json(['data' => $member]);
    }

    public function uploadPhoto(UploadMemberPhotoRequest $request, Member $member): JsonResponse
    {
        $this->authorize('update', $member);

        $member = $this->mediaService->uploadMemberPhoto($member, $request->file('photo'), $request->user());

        return response()->json([
            'message' => 'Foto anggota berhasil diunggah.',
            'data' => $member,
        ]);
    }

    public function destroy(Request $request, Member $member): JsonResponse
    {
        $this->authorize('delete', $member);

        if ($member->tasks()->exists() || $member->activities()->exists()) {
            return response()->json(['message' => 'Anggota tidak dapat dihapus karena masih memiliki penugasan atau kegiatan.'], 422);
        }

        DB::transaction(function () use ($request, $member) {
            $old = $member->toArray();
            $member->delete();
            $this->auditLogService->record($request->user(), 'delete', 'members', $old['id'], $old, null);
        });

        return response()->json(['message' => 'Anggota dihapus.']);
    }
}
