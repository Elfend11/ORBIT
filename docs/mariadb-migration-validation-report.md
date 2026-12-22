# ORBIT — LAPORAN VALIDASI MIGRATION, TRIGGER, DAN ROLLBACK MARIADB

**Tanggal:** 22 Desember 2026  
**Repository:** `D:\laragon\www\orbit`  
**Baseline Git:** `ec25c19` (`Protect last active secretary account`)  
**Tahap:** Validasi migration, trigger, rollback guard, rollback terbatas, dan integritas database pada instance MariaDB terisolasi  
**Status keseluruhan:** **VERIFIED** untuk scope validasi migration/trigger/rollback  
**Keterbatasan scope:** regression suite aplikasi dijalankan pada SQLite in-memory; regression aplikasi penuh terhadap MariaDB belum dijalankan dan direkomendasikan sebagai tahap terpisah.

---

## 1. Ringkasan Eksekutif

Seluruh **17 migration** berhasil dijalankan pada database uji terisolasi `orbit_mariadb_test` di **MariaDB 11.4.14-MariaDB port 3307**. Tidak ada migration yang gagal atau memerlukan penyesuaian untuk MariaDB dalam pengujian ini.

Hasil utama:

| Komponen | Hasil Aktual | Status |
| :--- | :--- | :--- |
| Target database | `orbit_mariadb_test` di `127.0.0.1:3307`, driver Laravel `mariadb` | **VERIFIED** |
| Identitas server | MariaDB `11.4.14-MariaDB`, datadir `D:\laragon\mariadb-orbit-test\data\` | **VERIFIED** |
| Isolasi target | Bukan MySQL 8.0.30 port 3306; `orbit_mariadb_test` tidak ada di MySQL 3306 | **VERIFIED** |
| Migration | 17/17 berhasil, 0 gagal, 0 memerlukan penyesuaian | **VERIFIED** |
| Tabel & engine | 35 base table, seluruhnya InnoDB, 0 non-InnoDB, seluruhnya `utf8mb4_unicode_ci` | **VERIFIED** |
| Constraint & index | 35 PK, 39 FK, 15 UNIQUE, 5 CHECK, 100 index unik | **VERIFIED** |
| Trigger | 6/6 trigger terbentuk sesuai definisi | **VERIFIED** |
| SQLSTATE 45000 | 6/6 operasi terlarang ditolak `ERROR 1644 (45000)`; update LPJ belum terverifikasi diizinkan | **VERIFIED** |
| Rollback guard | Guard 000002 (3 kondisi), 000003, dan 000004 menolak rollback dan mempertahankan schema | **VERIFIED** |
| Rollback terbatas | Rollback migration trigger 000007 lalu re-apply berhasil pada database uji | **VERIFIED** |
| Integritas database | `mariadb-check` 35/35 tabel OK; 0 baris sintetis tersisa | **VERIFIED** |
| Regression aplikasi | SQLite in-memory: 211 passed, 1 skipped, 2076 assertions, exit 0 | **VERIFIED (SQLite)** |
| MySQL 8.0.30 `orbit` | Tetap 35 tabel, 0 trigger, 14 migration; tidak berubah | **VERIFIED** |
| Perubahan kode/konfigurasi | Tidak ada perubahan `.env`, `config/database.php`, aplikasi, frontend, migration; tidak ada commit/push | **VERIFIED** |

---

## 2. Identitas dan Isolasi Database Aktual

### 2.1 MariaDB target

| Item | Nilai Aktual |
| :--- | :--- |
| Host / port | `127.0.0.1:3307` |
| Produk / versi | `11.4.14-MariaDB` (`MariaDB Server`) |
| Database | `orbit_mariadb_test` |
| Character set / collation | `utf8mb4` / `utf8mb4_unicode_ci` |
| Storage engine default | `InnoDB` |
| Data directory | `D:\laragon\mariadb-orbit-test\data\` |
| Proses | `mariadbd.exe` PID `5672`, listener hanya `127.0.0.1:3307` |
| User aplikasi uji | `orbit_test` (hak minimum pada `orbit_mariadb_test.*`) |
| Driver Laravel | `mariadb` |

Target guard dijalankan sebelum migration, rollback guard, dan rollback terbatas. Guard memverifikasi driver `mariadb`, port `3307`, nama database `orbit_mariadb_test`, dan datadir berada di bawah `mariadb-orbit-test/data`. Hasil guard:

```text
TARGET_GUARD_OK driver=mariadb version=11.4.14-MariaDB port=3307 db=orbit_mariadb_test datadir=D:\laragon\mariadb-orbit-test\data\ engine=InnoDB
```

Koneksi Laravel dijalankan dengan override environment level proses PowerShell sementara (`DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). File `.env` tidak diubah. Credential dibaca saat runtime dari lokasi lokal di luar repository dan tidak ditampilkan dalam laporan ini.

### 2.2 MySQL 8.0.30 pembanding (hanya read-only)

| Item | Sebelum pengujian | Sesudah pengujian |
| :--- | :--- | :--- |
| Versi / port | `8.0.30` / `3306` | `8.0.30` / `3306` |
| Data directory | `D:\laragon\data\mysql-8\` | `D:\laragon\data\mysql-8\` |
| Engine default | `InnoDB` | `InnoDB` |
| Proses | PID `2108` & `18620` | PID `2108` & `18620` (start time tidak berubah) |
| Tabel database `orbit` | 35 | 35 |
| Trigger database `orbit` | 0 | 0 |
| Baris `orbit.migrations` | 14 | 14 |
| Keberadaan `orbit_mariadb_test` | 0 | 0 |

MySQL 3306 hanya diakses menggunakan query read-only (`--no-defaults`, tanpa operasi tulis). Tidak ada migration, rollback, atau operasi tulis lain yang dijalankan pada database `orbit`.

---

## 3. Hasil 17 Migration

Migration dijalankan dengan `php artisan migrate --force` setelah target guard lulus. Sebelum migration pertama, `migrate:status` menampilkan `ERROR Migration table not found.` — kondisi yang diharapkan karena tabel `migrations` belum ada. Setelah tabel migration dibuat, seluruh migration berjalan berurutan.

**Exit code migration:** `0`  
**Jumlah migration berhasil:** `17`  
**Gagal:** `0`  
**Memerlukan penyesuaian:** `0`

| No | Migration | Batch awal | Hasil |
| :-: | :--- | :-: | :--- |
| 1 | `0001_01_01_000000_create_users_table` | 1 | BERHASIL |
| 2 | `0001_01_01_000001_create_cache_table` | 1 | BERHASIL |
| 3 | `0001_01_01_000002_create_jobs_table` | 1 | BERHASIL |
| 4 | `2026_01_01_000001_create_roles_and_admins_tables` | 1 | BERHASIL |
| 5 | `2026_01_01_000002_create_organization_and_members_tables` | 1 | BERHASIL |
| 6 | `2026_01_01_000003_create_work_programs_and_tasks_tables` | 1 | BERHASIL |
| 7 | `2026_01_01_000004_create_activities_tables` | 1 | BERHASIL |
| 8 | `2026_01_01_000005_create_lpj_tables` | 1 | BERHASIL |
| 9 | `2026_01_01_000006_create_financial_tables` | 1 | BERHASIL |
| 10 | `2026_01_01_000007_create_governance_tables` | 1 | BERHASIL |
| 11 | `2026_12_19_000001_add_fr19_fields_to_work_programs_table` | 1 | BERHASIL |
| 12 | `2026_12_19_000002_enhance_lpj_state_machine_and_revisions` | 1 | BERHASIL |
| 13 | `2026_12_19_000003_create_lpj_document_versions_table` | 1 | BERHASIL |
| 14 | `2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table` | 1 | BERHASIL |
| 15 | `2026_12_19_000005_add_export_format_to_reports_table` | 1 | BERHASIL |
| 16 | `2026_12_19_000006_add_audit_log_append_only_triggers` | 1 | BERHASIL |
| 17 | `2026_12_19_000007_add_lpj_immutability_triggers` | 1 | BERHASIL |

Dependency migration diperiksa sebelum eksekusi: urutan pembuatan tabel inti, tabel LPJ, financial, governance, lalu migration perubahan `2026_12_19_*` konsisten dengan foreign key dan tabel yang direferensikan. Tidak ada migration yang diubah.

Catatan setelah rollback terbatas dan re-apply 000007: migration `2026_12_19_000007_add_lpj_immutability_triggers` tercatat kembali dengan `batch = 2` dan `id = 18` (gap auto-increment akibat rollback/re-apply). Ini perilaku normal MariaDB/InnoDB, bukan kerusakan data.

---

## 4. Verifikasi Tabel, Engine, Constraint, dan Index

### 4.1 Tabel dan engine

| Pemeriksaan | Hasil |
| :--- | :--- |
| Base table di `orbit_mariadb_test` | **35** |
| Tabel engine InnoDB | **35** |
| Tabel non-InnoDB | **0** |
| Collation tabel | Seluruhnya `utf8mb4_unicode_ci` |
| Baris tabel `migrations` | **17** |

Daftar tabel (seluruhnya InnoDB):

`activities`, `activity_responsibles`, `activity_schedules`, `admins`, `audit_logs`, `cache`, `cache_locks`, `divisions`, `evaluations`, `failed_jobs`, `financial_attachments`, `financial_categories`, `financial_transactions`, `job_batches`, `jobs`, `lpj_committee_members`, `lpj_document_versions`, `lpj_documents`, `lpj_extractions`, `lpj_financial_items`, `member_publications`, `members`, `migrations`, `organization_profiles`, `password_reset_tokens`, `positions`, `progress_adjustments`, `public_contents`, `reports`, `roles`, `sessions`, `task_members`, `tasks`, `users`, `work_programs`.

### 4.2 Constraint dan index

| Jenis | Jumlah |
| :--- | :-: |
| PRIMARY KEY | 35 |
| FOREIGN KEY | 39 |
| UNIQUE | 15 |
| CHECK | 5 |
| Index terdistinct (`TABLE_NAME:INDEX_NAME`) | 100 |

Verifikasi khusus:

| Objek | Hasil |
| :--- | :--- |
| `lpj_documents_parent_revision_unique` | Ada, UNIQUE pada (`parent_document_id`, `revision_number`) |
| `lpj_doc_versions_doc_rev_unique` | Ada, UNIQUE pada (`lpj_document_id`, `revision_number`) |
| FK `lpj_document_versions` | Kedua FK (`lpj_document_id`, `uploaded_by`) memakai `RESTRICT` |
| FK `lpj_documents.parent_document_id` | `SET NULL` |
| FK `lpj_documents.rejected_by` / `reviewed_by` | `SET NULL` |
| FK `lpj_documents.uploaded_by` | `RESTRICT` |
| FK `lpj_documents.activity_id` | `RESTRICT` |
| FK `organization_profiles.published_by` / `updated_by` | `SET NULL` |

### 4.3 Kolom hasil migration

| Tabel | Kolom yang diverifikasi | Hasil |
| :--- | :--- | :--- |
| `lpj_documents` | `verification_status` enum `'uploaded','extracted','reviewed','verified','rejected'`, default `'uploaded'` | Sesuai |
| `lpj_documents` | `parent_document_id`, `revision_number`, `rejection_reason`, `rejected_at`, `rejected_by`, `reviewed_at`, `reviewed_by` | Lengkap |
| `lpj_document_versions` | Tabel versi dengan kolom file, revisi, uploader, `created_at`, unique constraint | Lengkap |
| `organization_profiles` | `draft_payload`, `draft_logo_path`, `is_published`, `published_at`, `published_by` | Lengkap |
| `reports` | `format` varchar(10) default `'json'` | Sesuai |
| `work_programs` | `objective`, `target`, `division_id` | Lengkap |

---

## 5. Hasil Verifikasi Enam Trigger

Enam trigger terverifikasi di `information_schema.TRIGGERS` untuk schema `orbit_mariadb_test`:

| Trigger | Tabel | Timing / Event |
| :--- | :--- | :--- |
| `audit_logs_prevent_update` | `audit_logs` | `BEFORE UPDATE` |
| `audit_logs_prevent_delete` | `audit_logs` | `BEFORE DELETE` |
| `lpj_documents_prevent_verified_update` | `lpj_documents` | `BEFORE UPDATE` |
| `lpj_documents_prevent_verified_delete` | `lpj_documents` | `BEFORE DELETE` |
| `lpj_document_versions_prevent_update` | `lpj_document_versions` | `BEFORE UPDATE` |
| `lpj_document_versions_prevent_delete` | `lpj_document_versions` | `BEFORE DELETE` |

Definisi trigger audit dan versi dokumen menggunakan `SIGNAL SQLSTATE '45000'`. Trigger `lpj_documents` memeriksa `OLD.verification_status = 'verified'` sebelum melakukan `SIGNAL SQLSTATE '45000'`.

---

## 6. Hasil Pengujian SQLSTATE 45000

Pengujian dilakukan pada database uji dalam satu transaksi MariaDB menggunakan data sintetis (role, admin, activity, LPJ verified, LPJ uploaded, versi dokumen, audit log). Seluruh data sintetis kemudian di-`ROLLBACK`. Karena skrip dijalankan dengan mode `--force` untuk melanjutkan semua kasus setelah error yang diharapkan, exit code skrip adalah `0`; setiap penolakan tetap tercatat sebagai `ERROR 1644 (45000)`.

| Kasus uji | Operasi | Hasil aktual |
| :--- | :--- | :--- |
| Audit log update | `UPDATE audit_logs ...` | Ditolak: `ERROR 1644 (45000)` — `audit_logs are append-only and cannot be updated` |
| Audit log delete | `DELETE FROM audit_logs ...` | Ditolak: `ERROR 1644 (45000)` — `audit_logs are append-only and cannot be deleted` |
| LPJ verified update | `UPDATE lpj_documents ... WHERE id=verified` | Ditolak: `ERROR 1644 (45000)` — `verified LPJ documents are immutable` |
| LPJ verified delete | `DELETE FROM lpj_documents ... WHERE id=verified` | Ditolak: `ERROR 1644 (45000)` — `verified LPJ documents cannot be deleted` |
| LPJ version update | `UPDATE lpj_document_versions ...` | Ditolak: `ERROR 1644 (45000)` — `LPJ document versions are immutable and cannot be updated` |
| LPJ version delete | `DELETE FROM lpj_document_versions ...` | Ditolak: `ERROR 1644 (45000)` — `LPJ document versions are immutable and cannot be deleted` |
| LPJ belum terverifikasi (`uploaded`) update | `UPDATE lpj_documents ... WHERE id=draft` | Diizinkan: `ROW_COUNT() = 1` |

Setelah `ROLLBACK`, pemeriksaan baris sintetis menunjukkan:

| Tabel | Baris sintetis tersisa |
| :--- | :-: |
| `admins` (email uji) | 0 |
| `activities` (judul uji) | 0 |
| `audit_logs` (module testing) | 0 |
| `lpj_documents` (path uji) | 0 |
| `lpj_document_versions` (path uji) | 0 |

---

## 7. Hasil Pemeriksaan Rollback Guard dan Rollback Terbatas

### 7.1 Rollback guard (tanpa perubahan schema)

Guard diuji dengan memanggil `down()` migration terkait di dalam transaksi menggunakan data sintetis pemicu. Setelah setiap pengujian, transaksi di-rollback.

| Migration | Kondisi pemicu | Hasil guard | Schema setelah guard |
| :--- | :--- | :--- | :--- |
| `2026_12_19_000002_enhance_lpj_state_machine_and_revisions` | Dokumen berstatus/metadata `reviewed` | **PASS** — `RuntimeException`, rollback dibatalkan | Kolom `parent_document_id` dan `reviewed_at` tetap ada (`PRESERVED`) |
| `2026_12_19_000002_enhance_lpj_state_machine_and_revisions` | Dokumen memiliki metadata penolakan (`rejection_reason`/`rejected_at`/`rejected_by`) | **PASS** — `RuntimeException`, rollback dibatalkan | Tetap |
| `2026_12_19_000002_enhance_lpj_state_machine_and_revisions` | Dokumen revisi dengan `parent_document_id` | **PASS** — `RuntimeException`, rollback dibatalkan | Kolom `parent_document_id` dan `revision_number` tetap ada (`PRESERVED`) |
| `2026_12_19_000003_create_lpj_document_versions_table` | Riwayat versi `lpj_document_versions` berisi data | **PASS** — `RuntimeException`, rollback dibatalkan | Tabel `lpj_document_versions` tetap ada (`PRESERVED`) |
| `2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table` | Profil memiliki draft belum diterbitkan (`draft_payload`) | **PASS** — `RuntimeException`, rollback dibatalkan | Kolom `draft_payload` dan `published_by` tetap ada (`PRESERVED`) |

Pemeriksaan setelah rollback transaksi: baris sintetis pada `roles`, `admins`, `lpj_documents`, `lpj_document_versions`, dan `organization_profiles` semuanya `0`.

### 7.2 Rollback terbatas dan re-apply pada database uji

Rollback penuh **tidak** dijalankan. Pengujian rollback hanya dilakukan pada migration terakhir yang aman untuk diuji, yaitu migration trigger `2026_12_19_000007_add_lpj_immutability_triggers`, pada database uji setelah target guard lulus.

| Langkah | Hasil aktual |
| :--- | :--- |
| `php artisan migrate:rollback --step=1 --force` | Exit `0`; migration `2026_12_19_000007_add_lpj_immutability_triggers` berhasil di-rollback |
| Trigger setelah rollback | **2** trigger audit tersisa (`audit_logs_prevent_delete`, `audit_logs_prevent_update`); 4 trigger LPJ terhapus |
| Baris migration setelah rollback | **16** |
| `php artisan migrate --force` (re-apply) | Exit `0`; migration 000007 berhasil dijalankan ulang |
| Trigger setelah re-apply | **6** trigger kembali lengkap |
| Baris migration setelah re-apply | **17** (migration 000007 pada batch `2`) |

---

## 8. Hasil Pemeriksaan Integritas Database

| Pemeriksaan | Hasil |
| :--- | :--- |
| `mariadb-check --check orbit_mariadb_test` | **35/35 tabel OK**, exit code `0` |
| Jumlah tabel akhir | 35 |
| Jumlah tabel non-InnoDB | 0 |
| Jumlah trigger akhir | 6 |
| Jumlah baris `migrations` akhir | 17 |
| Jumlah FK akhir | 39 |
| Jumlah unique constraint akhir | 15 |
| Jumlah index terdistinct akhir | 100 |
| Total baris aplikasi sintetis tersisa pada tabel pemeriksaan | **0** |
| MySQL 8.0.30 `orbit` | Tidak berubah: 35 tabel, 0 trigger, 14 migration, tanpa `orbit_mariadb_test` |

Proses dan listener akhir tetap sama: MySQL `3306` PID `18620` (proses `mysqld` PID `2108` & `18620`), MariaDB `127.0.0.1:3307` PID `5672`.

---

## 9. Hasil Regression yang Benar-Benar Dijalankan

Regression suite yang tersedia dijalankan dalam konfigurasi aman:

- Command: `php artisan test`
- Environment proses: `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `ORBIT_MYSQL_SMOKE` tidak diset.
- Alasan tidak menjalankan MySQL smoke test: `MySqlSmokeTest` diarahkan ke koneksi `mysql` database `orbit` pengembangan; test tersebut otomatis di-skip tanpa `ORBIT_MYSQL_SMOKE=1` sehingga database MySQL 3306 tidak tersentuh.

| Metrik | Hasil |
| :--- | :--- |
| Exit code | `0` |
| Tests | 212 total |
| Passed | **211** |
| Failed | **0** |
| Skipped | **1** (`MySqlSmokeTest` — memerlukan `ORBIT_MYSQL_SMOKE=1`) |
| Assertions | **2076** |
| Durasi | 25.18 detik |
| Database test | SQLite in-memory |

Test yang relevan dengan validasi ini dan lulus antara lain:

- `MigrationSafetyTest` — 11 test lulus, termasuk rollback guard LPJ, backfill/rollback versi dokumen, rollback draft profil, trigger audit, trigger LPJ, dan idempotensi/recovery migration.
- `AuditLogImmutabilityTest` — trigger database menolak update/delete dan mengizinkan insert.
- `LpjStateMachineTest` — state machine LPJ, revisi, dan imutabilitas dokumen/versi terverifikasi.
- `DatabaseFoundationTest` — tabel ORBIT dan constraint riwayat versi.
- `LpjManagementTest` dan `LpjFormatSupportTest` — alur LPJ, ekstraksi, dan format dokumen.

**Batas klaim:** regression suite di atas berjalan pada SQLite in-memory, bukan MariaDB. Hasil ini merupakan bukti regresi aplikasi yang ada, bukan bukti bahwa seluruh alur aplikasi telah diuji end-to-end pada MariaDB 11.4.14.

---

## 10. Temuan dan Rekomendasi Perbaikan

### Temuan

1. **Kompatibilitas migration MariaDB:** seluruh 17 migration berhasil pada MariaDB 11.4.14 tanpa perubahan kode. Pembuatan tabel, foreign key, unique constraint, index, enum, kolom baru, serta trigger berjalan sesuai definisi.
2. **Trigger penegakan aturan:** enam trigger bekerja sesuai aturan; semua update/delete terlarang menghasilkan SQLSTATE `45000`, sedangkan update LPJ berstatus `uploaded` tetap diizinkan.
3. **Rollback guard:** guard pada migration 000002, 000003, dan 000004 berhasil mencegah rollback destruktif saat ada data yang dilindungi, dan schema tetap utuh setelah percobaan rollback.
4. **Rollback trigger reversibel:** migration 000007 dapat di-rollback tanpa memengaruhi trigger audit dan dapat di-apply ulang dengan lengkap (6 trigger).
5. **Gap auto-increment migration:** `id = 18` pada baris migration 000007 setelah re-apply adalah perilaku normal auto-increment MariaDB setelah rollback, bukan masalah integritas.
6. **Keterbatasan regression:** suite aplikasi yang dijalankan memakai SQLite in-memory; `MySqlSmokeTest` di-skip dan tidak dijalankan terhadap MySQL pengembangan maupun MariaDB uji.

### Rekomendasi

1. **Lakukan tahap terpisah untuk regression aplikasi penuh pada MariaDB uji** jika ingin klaim kompatibilitas runtime aplikasi end-to-end. Tahap tersebut harus tetap memakai database terisolasi `orbit_mariadb_test` di port 3307 dengan target guard dan tanpa menyentuh MySQL `orbit` di 3306.
2. **Pertahankan rollback penuh sebagai prosedur terkendali**, bukan pengujian otomatis destruktif. Jika kelak diperlukan, lakukan setelah backup dan review guard migration.
3. **Pertahankan `MySqlSmokeTest` tetap opt-in** (`ORBIT_MYSQL_SMOKE=1`) dan jangan pernah mengarahkannya ke database pengguna tanpa persetujuan eksplisit.
4. **Tidak diperlukan perubahan pada migration, kode aplikasi, `.env`, atau `config/database.php`** berdasarkan hasil validasi tahap ini.
5. **Catat status database uji:** `orbit_mariadb_test` saat ini berisi schema lengkap 35 tabel + 6 trigger + 17 migration dan **0 baris aplikasi**, siap untuk tahap pengujian berikutnya yang terisolasi.

---

## 11. Status dan Kepatuhan Batasan

**Status keseluruhan: VERIFIED** untuk scope validasi migration, trigger, SQLSTATE 45000, rollback guard, rollback terbatas, dan integritas database pada MariaDB 11.4.14 terisolasi.

Kepatuhan batasan:

| Batasan | Kepatuhan |
| :--- | :--- |
| Tidak menulis ke database `orbit` di MySQL 3306 | Dipatuhi — hanya query read-only |
| Tidak menjalankan migration/rollback pada database pengembangan/pengguna | Dipatuhi — hanya `orbit_mariadb_test` port 3307 |
| Tidak DROP database atau menghapus data di luar schema pengujian | Dipatuhi |
| Tidak mengubah `.env`, `config/database.php`, kode aplikasi, frontend | Dipatuhi — `git diff --name-only` untuk path tersebut kosong |
| Tidak mengubah migration sebelum analisis kegagalan | Dipatuhi — tidak ada perubahan migration |
| Tidak rollback penuh membabi buta | Dipatuhi — hanya rollback terbatas 000007 yang reversibel |
| Tidak menampilkan credential | Dipatuhi |
| Tidak commit/push | Dipatuhi |

**Status Git akhir:** hanya file dokumentasi yang belum ter-track (`?? docs/mariadb-compatibility-audit.md`, `?? docs/mariadb-laragon-environment-report.md`, `?? docs/orbit-backend-final-status.md`, dan laporan ini); tidak ada tracked file yang berubah.
