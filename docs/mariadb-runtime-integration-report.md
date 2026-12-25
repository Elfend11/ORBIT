# ORBIT - MariaDB Runtime Integration Test Report (Tahap 3)

## 1. Ringkasan Eksekutif

**Keputusan:** **BLOCKED** — MariaDB runtime integration tervalidasi **tidak dapat dijalankan** karena environment MariaDB target (127.0.0.1:3307 / `orbit_mariadb_test`) tidak tersedia pada sesi ini.

Tidak ada test MariaDB yang dijalankan terhadap database yang belum terverifikasi. Tidak ada perubahan kode, tidak ada perubahan `.env`, tidak ada akses ke MySQL port 3306/database `orbit`.

## 2. Identitas Environment

| Item | Hasil |
|---|---|
| Repository | `C:\xampp\htdocs\orbit` (`origin=https://github.com/Rivgoo/orbit`) |
| Branch / commit | `main` / `3ef3dda` (HEAD) |
| Working tree | Dirty (6 modified tracked source/config/test + 2 untracked docs existing audit); tidak ada perubahan Tahap 3 |
| PHP | 8.5.5 (workspace) |
| Target MariaDB | 11.4.14, host `127.0.0.1`, port `3307`, db `orbit_mariadb_test`, user `orbit_test`, driver `mariadb` |
| Port 3307 | **NOT LISTENING** (`Test-NetConnection 127.0.0.1:3307` => `TcpTestSucceeded: False`) |
| Port 3306 | LISTEN (process `mysqld.exe`, `c:\xampp\mysql\bin\mysqld.exe`, PID 6336) — **tidak disentuh** |
| D:\laragon / C:\laragon | Tidak tersedia pada environment ini (D: tidak ada) |
| `.env` | Tidak dibaca/diubah |

## 3. Hasil Koneksi MariaDB

| Pemeriksaan | Status | Bukti |
|---|---|---|
| TCP 127.0.0.1:3307 | FAIL/BLOCKED | `TcpTestSucceeded: False` |
| SELECT VERSION() | NOT TESTED | Koneksi 3307 tidak tersedia |
| SELECT DATABASE() | NOT TESTED | Koneksi 3307 tidak tersedia |
| Verifikasi identitas server/datadir/user | NOT TESTED | Koneksi 3307 tidak tersedia |
| Konfirmasi bukan MySQL 3306 | PASS | Port 3306 adalah XAMPP MySQL (`c:\xampp\mysql\bin\mysqld.exe`); tidak ada listener 3307 |

## 4. Audit Test Harness (Read-Only)

| Komponen | Status | Temuan |
|---|---|---|
| `phpunit.mariadb.xml` | PASS | Force env: `DB_CONNECTION=mariadb`, host `127.0.0.1`, port `3307`, db `orbit_mariadb_test`, user `orbit_test`, `APP_ENV=testing`, cache/session/queue testing |
| `tests/MariaDb/Support/MariaDbTestGuard.php` | PASS (fail-closed) | Memverifikasi driver/host/port/db/user; menolak 3306/`orbit`; verifikasi runtime `VERSION()` prefix `11.4.14-MariaDB`, `DATABASE()`, `@@port`, `CURRENT_USER()`, `@@datadir` mengandung `mariadb-orbit-test/data`, `@@read_only=0` |
| `tests/MariaDb/MariaDbIntegrationTestCase.php` | PASS | Memanggil `MariaDbTestGuard::assertSafeTarget()` di `setUp`; pakai `DatabaseTransactions`; storage privat terisolasi |
| `tests/MariaDb/MariaDbConcurrencyTestCase.php` | PASS | Memanggil guard; reset data aplikasi ter-guard; worker PHP proses terpisah; cleanup runtime dir + terminate workers; storage terisolasi |
| `MariaDbTestGuard::resetApplicationData()` | PASS (scoped) | Guard target dulu; menolak saat transaction terbuka; truncate hanya tabel aplikasi di `orbit_mariadb_test` (exclude `migrations`); preserve migration records + trigger count; `FOREIGN_KEY_CHECKS` toggled terkontrol |
| Synthetic data/cleanup | PASS | Integration: rollback transaction. Concurrency: guarded truncate app tables only setelah verifikasi target. Temp files/storage dirs dibersihkan. |

## 5. Cakupan Test MariaDB yang Tersedia (Belum Dapat Dijalankan)

### 5.1 Application Integration (`MariaDbApplicationIntegrationTest.php`)
- `test_authentication_rbac_and_audit_trail_against_mariadb`
- `test_admin_account_management_guards_roles_passwords_and_last_secretary`
- `test_organization_profile_draft_publish_and_private_logo`
- `test_divisions_positions_members_consent_private_photos_and_public_directory`
- `test_work_program_task_verification_rejection_progress_and_override_history`
- `test_activity_schedules_responsibles_public_filter_and_deletion_guards`
- `test_lpj_upload_extraction_review_verification_rejection_reupload_and_revision`

### 5.2 Finance/Reporting/Public/Dashboard (`MariaDbFinanceReportingIntegrationTest.php`)
- `test_finance_categories_transactions_balance_attachments_and_audit`
- `test_evaluations_crud_validation_filters_and_audit`
- `test_reports_generate_json_pdf_xlsx_docx_archive_download_and_manage`
- `test_public_contents_draft_published_visibility_crud_and_audit`
- `test_dashboard_summary_and_audit_log_queries_are_consistent_on_mariadb`

### 5.3 Hardening/Real DB Errors (`MariaDbHardeningTest.php`)
- `test_innodb_configuration_all_tables_migrations_and_triggers_are_effective_on_mariadb`
- `test_real_sqlstate_45000_trigger_error_is_rendered_as_safe_422_json`
- `test_deadlock_and_lock_timeout_query_exceptions_are_rendered_as_controlled_409_json`
- `test_real_mariadb_lock_wait_timeout_is_mapped_to_409_without_leaking_sql`
- `test_real_mariadb_deadlock_is_retried_and_both_workers_complete`

## 6. Hasil Test per Modul

| Modul | Status | Catatan |
|---|---|---|
| Authentication dan RBAC | BLOCKED | Port 3307 tidak tersedia |
| Admin management | BLOCKED | Port 3307 tidak tersedia |
| Organization profile | BLOCKED | Port 3307 tidak tersedia |
| Member management | BLOCKED | Port 3307 tidak tersedia |
| Division dan position | BLOCKED | Port 3307 tidak tersedia |
| Work program | BLOCKED | Port 3307 tidak tersedia |
| Task management | BLOCKED | Port 3307 tidak tersedia |
| Task verification/rejection | BLOCKED | Port 3307 tidak tersedia |
| Agenda | BLOCKED | Port 3307 tidak tersedia |
| LPJ + document versioning | BLOCKED | Port 3307 tidak tersedia |
| Finance | BLOCKED | Port 3307 tidak tersedia |
| Report export PDF/XLSX/DOCX | BLOCKED (MariaDB) | Suite MariaDB tidak dapat dijalankan; export test SQLite PASS (lihat Regression) |
| Evaluation | BLOCKED | Port 3307 tidak tersedia |
| Public content dan consent | BLOCKED | Port 3307 tidak tersedia |
| Private storage | BLOCKED (MariaDB) | Suite MariaDB tidak dapat dijalankan |
| Audit log | BLOCKED | Port 3307 tidak tersedia |
| Dashboard | BLOCKED | Port 3307 tidak tersedia |

## 7. Concurrency / Transaction / Hardening

| Uji | Status | Catatan |
|---|---|---|
| LPJ revision/verification/rejection concurrency | BLOCKED | Butuh MariaDB 3307 + worker proses terpisah |
| Sticky manual progress concurrency | BLOCKED | Butuh MariaDB 3307 |
| Concurrent task verification/rejection | BLOCKED | Butuh MariaDB 3307 |
| Finance consistency concurrency | BLOCKED | Butuh MariaDB 3307 |
| Last active Secretary protection concurrency | BLOCKED | Butuh MariaDB 3307 |
| Real SQLSTATE 45000 trigger | BLOCKED | Butuh MariaDB 3307 |
| Real deadlock 1213 | BLOCKED | Butuh MariaDB 3307 |
| Real lock wait timeout 1205 | BLOCKED | Butuh MariaDB 3307 |
| Transaction/rollback behavior (MariaDB) | BLOCKED | Butuh MariaDB 3307 |

Catatan: test concurrency nyata tersedia di harness (proses PHP terpisah via `proc_open`), tetapi tidak dieksekusi karena target DB tidak tersedia/terverifikasi.

## 8. Regression Test

| Suite | Status | Hasil |
|---|---|---|
| MariaDB integration suite | BLOCKED | Port 3307 tidak listening |
| Test LPJ (MariaDB target) | BLOCKED | Port 3307 tidak listening |
| Test Progress (MariaDB target) | BLOCKED | Port 3307 tidak listening |
| Test Task (MariaDB target) | BLOCKED | Port 3307 tidak listening |
| Test Finance (MariaDB target) | BLOCKED | Port 3307 tidak listening |
| Test Admin (MariaDB target) | BLOCKED | Port 3307 tidak listening |
| Test export (MariaDB target) | BLOCKED | Port 3307 tidak listening |
| LPJ PDF/DOCX format (SQLite) | PASS | 7 passed (49 assertions) |
| Evaluation/report export (SQLite) | PASS | 12 passed (182 assertions) |
| Full SQLite regression | PASS | **1 skipped, 211 passed (2076 assertions), 0 failed** |

Baseline SQLite: 211 passed, 1 skipped, 2076 assertions — **sesuai baseline**.

## 9. Bug Ditemukan / Perbaikan

Tidak ada bug baru yang dibuktikan oleh pengujian Tahap 3 karena runtime MariaDB target tidak tersedia.

- Bug ditemukan: **tidak ada (NOT TESTED on MariaDB)**
- Perbaikan kode: **tidak ada**
- File aplikasi yang diubah: **tidak ada**

## 10. Batasan / Kepatuhan

- Tidak mengubah `.env`.
- Tidak menyentuh MySQL port 3306 / database `orbit`.
- Tidak menjalankan migration/rollback.
- Tidak menginstal/membuat instance MariaDB baru.
- Tidak menjalankan test pada DB yang identitasnya belum terverifikasi.
- Tidak ada credential yang ditampilkan.
- Tidak commit/push.

## 11. Rekomendasi Tahap Berikutnya

1. Sediakan/aktifkan instance MariaDB 11.4.14 terisolasi yang sudah dikonfigurasi sebelumnya pada `127.0.0.1:3307` dengan datadir `mariadb-orbit-test/data` dan database `orbit_mariadb_test`.
2. Verifikasi identitas sebelum test: `SELECT VERSION()`, `SELECT DATABASE()`, `@@port`, `CURRENT_USER()`, `@@datadir`.
3. Jalankan `phpunit -c phpunit.mariadb.xml` (suite MariaDB) setelah guard PASS.
4. Jalankan concurrency tests (sudah ada) dan capture hasil nyata (deadlock/lock timeout/SQLSTATE 45000).
5. Jika ada kegagalan nyata, perbaiki minimal dan rerun regression SQLite + MariaDB.

## 12. Keputusan Akhir

**BLOCKED** — Environment MariaDB 3307/orbit_mariadb_test tidak tersedia. Integrasi runtime MariaDB belum tervalidasi; tidak ada klaim PASS. SQLite regression tetap hijau (baseline sama).
