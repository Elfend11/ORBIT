<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Member;
use App\Models\MemberPublication;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MemberService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Member::with(['division:id,name', 'position:id,name', 'publication']);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(fn ($q) => $q->where('full_name', 'like', "%{$search}%")->orWhere('nim', 'like', "%{$search}%"));
        }

        return $query->orderBy('full_name')->paginate($filters['per_page'] ?? 15);
    }

    public function create(array $data, Admin $admin): Member
    {
        return DB::transaction(function () use ($data, $admin) {
            $member = Member::create(collect($data)->except(['is_published', 'public_bio'])->toArray());

            MemberPublication::create([
                'member_id' => $member->id,
                'is_published' => (bool) ($data['is_published'] ?? false),
                'public_bio' => $data['public_bio'] ?? null,
                'consented_at' => ! empty($data['is_published']) ? now() : null,
            ]);

            $this->auditLogService->record($admin, 'create', 'members', $member->id, null, $member->toArray());

            return $member->load(['division', 'position', 'publication']);
        });
    }

    public function update(Member $member, array $data, Admin $admin): Member
    {
        return DB::transaction(function () use ($member, $data, $admin) {
            $old = $member->toArray();
            $member->update(collect($data)->except(['is_published', 'public_bio'])->toArray());

            if (array_key_exists('is_published', $data) || array_key_exists('public_bio', $data)) {
                $pub = $member->publication()->firstOrNew(['member_id' => $member->id]);
                if (array_key_exists('is_published', $data)) {
                    $pub->is_published = (bool) $data['is_published'];
                    $pub->consented_at = $pub->is_published ? ($pub->consented_at ?? now()) : null;
                }
                if (array_key_exists('public_bio', $data)) {
                    $pub->public_bio = $data['public_bio'];
                }
                $pub->save();
            }

            $this->auditLogService->record($admin, 'update', 'members', $member->id, $old, $member->fresh()->toArray());

            return $member->load(['division', 'position', 'publication']);
        });
    }

    public function delete(Member $member, Admin $admin): void
    {
        if ($member->tasks()->exists() || $member->activities()->exists()) {
            throw new RuntimeException('Anggota tidak dapat dihapus karena masih memiliki penugasan atau kegiatan.');
        }

        DB::transaction(function () use ($member, $admin) {
            $old = $member->toArray();
            $member->delete();
            $this->auditLogService->record($admin, 'delete', 'members', $old['id'], $old, null);
        });
    }
}
