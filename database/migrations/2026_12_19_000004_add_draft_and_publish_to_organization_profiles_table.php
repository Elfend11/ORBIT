<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $missingColumns = [];
        foreach (['draft_payload', 'draft_logo_path', 'is_published', 'published_at', 'published_by'] as $column) {
            if (! Schema::hasColumn('organization_profiles', $column)) {
                $missingColumns[] = $column;
            }
        }

        if ($missingColumns !== []) {
            Schema::table('organization_profiles', function (Blueprint $table) use ($missingColumns) {
                if (in_array('draft_payload', $missingColumns, true)) {
                    $table->json('draft_payload')->nullable()->after('address');
                }
                if (in_array('draft_logo_path', $missingColumns, true)) {
                    $table->string('draft_logo_path', 255)->nullable()->after('draft_payload');
                }
                if (in_array('is_published', $missingColumns, true)) {
                    $table->boolean('is_published')->default(false)->after('draft_logo_path');
                }
                if (in_array('published_at', $missingColumns, true)) {
                    $table->timestamp('published_at')->nullable()->after('is_published');
                }
                if (in_array('published_by', $missingColumns, true)) {
                    $table->foreignId('published_by')->nullable()->after('published_at')->constrained('admins')->nullOnDelete();
                }
            });
        }

        if (! $this->hasPublishedByForeignKey()) {
            Schema::table('organization_profiles', function (Blueprint $table) {
                $table->foreign('published_by')->references('id')->on('admins')->nullOnDelete();
            });
        }

        $totalProfilesBefore = DB::table('organization_profiles')->count();

        $legacyQuery = fn () => DB::table('organization_profiles')
            ->whereNull('draft_payload')
            ->whereNull('draft_logo_path');

        $legacyProfileCount = $legacyQuery()->count();

        $legacyQuery()->orderBy('id')->chunkById(100, function ($profiles) {
            foreach ($profiles as $profile) {
                $updates = ['is_published' => true];

                if (empty($profile->published_at)) {
                    $updates['published_at'] = $profile->updated_at ?? $profile->created_at ?? now();
                }

                if (empty($profile->published_by) && ! empty($profile->updated_by)) {
                    $updates['published_by'] = $profile->updated_by;
                }

                DB::table('organization_profiles')
                    ->where('id', $profile->id)
                    ->update($updates);
            }
        });

        $totalProfilesAfter = DB::table('organization_profiles')->count();
        $unpublishedLegacyCount = $legacyQuery()->where('is_published', false)->count();
        $publishedLegacyCount = $legacyQuery()->where('is_published', true)->count();

        if ($totalProfilesAfter !== $totalProfilesBefore
            || $unpublishedLegacyCount !== 0
            || $publishedLegacyCount !== $legacyProfileCount) {
            throw new \RuntimeException(
                'Validasi backfill organization_profiles gagal: total profil '
                . $totalProfilesBefore
                . ' -> '
                . $totalProfilesAfter
                . ', profil legacy terbit '
                . $publishedLegacyCount
                . '/'
                . $legacyProfileCount
                . '. Perbaiki data lalu jalankan ulang migration; kolom tidak di-drop otomatis.'
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('organization_profiles', 'draft_payload')
            || Schema::hasColumn('organization_profiles', 'draft_logo_path')) {
            $draftCount = DB::table('organization_profiles')
                ->where(function ($query) {
                    $query->whereNotNull('draft_payload')->orWhereNotNull('draft_logo_path');
                })
                ->count();

            if ($draftCount > 0) {
                throw new \RuntimeException(
                    'Rollback migration 2026_12_19_000004 dibatalkan: masih ada '
                    . $draftCount
                    . ' profil organisasi dengan draft yang belum diterbitkan. Terbitkan atau arsipkan draft secara manual sebelum rollback.'
                );
            }
        }

        Schema::table('organization_profiles', function (Blueprint $table) {
            $table->dropForeign(['published_by']);
            $table->dropColumn(['draft_payload', 'draft_logo_path', 'is_published', 'published_at', 'published_by']);
        });
    }

    private function hasPublishedByForeignKey(): bool
    {
        if (! Schema::hasColumn('organization_profiles', 'published_by')) {
            return false;
        }

        foreach (Schema::getForeignKeys('organization_profiles') as $foreignKey) {
            $columns = $foreignKey['columns'] ?? [];
            if (in_array('published_by', $columns, true)) {
                return true;
            }
        }

        return false;
    }
};
