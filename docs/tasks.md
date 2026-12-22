# IMPLEMENTATION ROADMAP & TASKS

**ORBIT — Organization Management & Monitoring System**  
**Versi:** 1.0 (Final)  
**Status:** In Progress (backend implemented; MySQL 8.0+ validation pending)

**Acuan:** `AGENTS.md`, `docs/requirement.md`, `docs/architecture.md`, `docs/database.md`, `docs/design.md`, `docs/rules.md`

---

## Milestone 1 — Project Initialization

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M1-01 | Inisialisasi Laravel 12 | Install kerangka Laravel 12 dan konfigurasi dasar PHP 8.2+ | Critical | - | `php artisan --version` berjalan normal | Done |
| M1-02 | Setup Vue 3 & Vite | Konfigurasi `@vitejs/plugin-vue` dan entry point Vue 3 Composition API | Critical | M1-01 | `npm run dev` dan `npm run build` sukses | Deferred (Frontend) |
| M1-03 | Setup Tailwind CSS | Install dan konfigurasi Tailwind CSS dengan design tokens dari `design.md` | High | M1-02 | Utility classes Tailwind ter-render di Vue | Deferred (Frontend) |
| M1-04 | Konfigurasi Environment & MySQL | Siapkan `.env.example`, koneksi MySQL InnoDB, dan struktur direktori `Services`/`Policies` | Critical | M1-01 | Koneksi database teruji tanpa error | Done |

## Milestone 2 — Database Foundation

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M2-01 | Implementasi 25 Migrations | Buat seluruh migration tabel sesuai `docs/database.md` dengan InnoDB & FK | Critical | M1-04 | `php artisan migrate` sukses tanpa error | Done |
| M2-02 | Implementasi Models & Relasi | Buat 25 Eloquent Models beserta relasi dan `$fillable` | Critical | M2-01 | Seluruh relasi dapat diakses via Tinker/test | Done |
| M2-03 | Database Seeders | Buat seeder untuk `roles` (`ketua`, `sekretaris`), akun admin awal, dan data master | High | M2-02 | `php artisan db:seed` mengisi data awal | Done |

## Milestone 3 — Authentication & Authorization

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M3-01 | Login & Session Admin | Implementasi login/logout Admin berbasis session cookie (tanpa registrasi publik) | Critical | M2-03 | Admin dapat login/logout; tidak ada route register | Done |
| M3-02 | Middleware & Policies RBAC | Implementasi `RoleMiddleware` dan Policies (`Ketua` read-only, `Sekretaris` full) | Critical | M3-01 | `Ketua` mendapat `403` pada aksi tulis | Done |

## Milestone 4 — Public Website

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M4-01 | Halaman Publik Organisasi | Beranda, Profil, Visi & Misi, Struktur Organisasi, Kegiatan Publik (`published`) | High | M2-02, M1-03 | Pengunjung dapat mengakses tanpa login | Done |
| M4-02 | Direktori & Statistik Anggota Publik | Tampilkan anggota `is_published=true` (tanpa NIM/HP/bio penuh) & statistik angkatan | High | M4-01 | Data sensitif tidak pernah dikirim di response | Done |

## Milestone 5 — Internal Dashboard

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M5-01 | Layout Dashboard & Navigasi | Sidebar, Topbar, badge peran, dan proteksi UI berdasarkan role | High | M3-02, M1-03 | Tampilan responsif untuk Ketua & Sekretaris | Deferred (Frontend) |
| M5-02 | Ringkasan Monitoring Dashboard | Statistik program kerja, progres, jadwal terdekat, dan ringkasan saldo | Medium | M5-01 | Data ringkasan tampil akurat | Done |

## Milestone 6 — Organization Management

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M6-01 | Manajemen Anggota, Divisi & Jabatan | CRUD divisi, jabatan, anggota, dan toggle `member_publications` | High | M5-01 | Sekretaris bisa CRUD; Ketua hanya lihat | Done |
| M6-02 | Manajemen Program Kerja & Penugasan | CRUD program kerja, tugas (4 status), dan `task_members` | High | M6-01 | Status tugas hanya 4 nilai yang valid | Done |
| M6-03 | Manajemen Jadwal Kegiatan | CRUD kegiatan, jadwal, dan `activity_responsibles` | Medium | M6-02 | Jadwal terhubung ke proker & penanggung jawab | Done |

## Milestone 7 — Progress Monitoring

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M7-01 | Perhitungan Progres Otomatis | Service hitung `(Selesai / Total) × 100%` saat status tugas berubah | High | M6-02 | Progres terupdate otomatis & akurat | Done |
| M7-02 | Penyesuaian Progres Manual | Form penyesuaian progres dengan alasan wajib & simpan ke `progress_adjustments` | High | M7-01 | Riwayat perubahan tercatat; nilai otomatis tetap ada | Done |

## Milestone 8 — LPJ Management

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M8-01 | Upload & Penyimpanan LPJ | Upload PDF/DOCX ke disk `private` (local private storage) dan simpan metadata ke `lpj_documents` | High | M6-03 | File non-PDF/DOCX ditolak; file asli aman | Done |
| M8-02 | Ekstraksi, Review & Verifikasi LPJ | Ekstraksi ke `lpj_extractions`, review/koreksi Sekretaris, dan konfirmasi verifikasi | High | M8-01 | Tidak otomatis membuat transaksi keuangan | Done |

## Milestone 9 — Financial Management

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M9-01 | Kategori, Transaksi & Saldo | CRUD kategori, pemasukan/pengeluaran, lampiran, dan hitung saldo | High | M5-01 | Saldo = Total Pemasukan - Total Pengeluaran | Done |

### Catatan Implementasi Milestone 9 (Financial Management)

- **Service:** `app/Services/FinanceService.php`; **Controller:** `app/Http/Controllers/Internal/FinanceController.php`; **Form Requests:** `app/Http/Requests/Finance/{CategoryRequest,TransactionRequest,AttachmentRequest}.php`.
- **Migration tambahan:** tidak ada (menggunakan 3 tabel financial existing dari M2).
- **Integrasi Dashboard:** `DashboardService` kini memanggil `FinanceService::summary()` sebagai sumber ringkasan keuangan (total pemasukan, total pengeluaran, saldo).
- **Penyimpanan lampiran:** private disk `local` (`storage/app/private/finance/YYYY/MM/{uuid}.{ext}`), nama file UUID, validasi MIME/ekstensi/ukuran maks 10MB.
- **Keputusan teknis:** nominal disimpan sebagai `decimal(15,2)`; kategori divalidasi unik `(name,type)`; kategori yang dipakai transaksi tidak bisa dihapus; transaksi dan lampiran dicatat via `AuditLogService`; file dihapus setelah transaksi DB berhasil agar tidak menyisakan file yatim; periode ringkasan memakai agregasi DB (`DATE_FORMAT` untuk MySQL, `strftime` untuk SQLite testing).
- **Pemisahan LPJ:** `LpjFinancialItem` tetap terpisah dari `financial_transactions`; tidak ada konversi otomatis pada upload/ekstraksi/review/verifikasi LPJ.
- **Testing:** `FinancialManagementTest.php` — 13 tests, 134 assertions (SQLite in-memory). Seluruh Feature suite — 48 tests, 368 assertions, 0 failed.

### Catatan Implementasi Milestone 10 (Evaluation & Reporting)

- **Service:** `app/Services/EvaluationService.php` dan `app/Services/ReportService.php`; **Controller:** `app/Http/Controllers/Internal/EvaluationController.php` dan `app/Http/Controllers/Internal/ReportController.php`.
- **Form Request:** `app/Http/Requests/Evaluation/EvaluationRequest.php`, `app/Http/Requests/Report/GenerateReportRequest.php`, `app/Http/Requests/Report/UpdateReportRequest.php`.
- **Migration tambahan:** tidak ada; struktur `evaluations` dan `reports` existing sudah mencukupi (relasi nullable ke proker/kegiatan, `parameters` JSON, `file_path` nullable).
- **Endpoint:** CRUD evaluasi di `/internal/evaluations`; generate/update/delete di `/internal/reports/generate` dan `/internal/reports/{report}`; list/detail/download di `/internal/reports` dan `/internal/reports/{report}/download`.
- **Keputusan teknis:** laporan dihasilkan dari data aktual (program kerja, kegiatan, tugas, evaluasi, dan ringkasan keuangan via `FinanceService::summary()`), disimpan sebagai file JSON privat di `storage/app/private/reports/YYYY/MM/{uuid}.json`; metadata dan ringkasan di tabel `reports`. Tidak ada perubahan pada `financial_transactions` saat generate laporan.
- **RBAC & audit:** Ketua read-only; Sekretaris write; guest ditolak; seluruh aksi penting dicatat via `AuditLogService` (`create/update/delete` evaluasi, `generate_report/update_report/delete_report` laporan).
- **Testing:** `EvaluationReportingTest.php` — 9 tests, 103 assertions (SQLite in-memory). Seluruh Feature suite — 57 tests, 471 assertions, 0 failed.

## Milestone 10 — Evaluation & Reporting

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M10-01 | Manajemen Evaluasi | CRUD evaluasi (hasil, kendala, solusi, rekomendasi) | Medium | M6-03 | Evaluasi terhubung ke proker/kegiatan | Done |
| M10-02 | Pembuatan & Arsip Laporan | Generate, arsip, dan unduh laporan oleh Sekretaris/Ketua | Medium | M9-01, M10-01 | Ketua bisa lihat & unduh; Sekretaris kelola | Done |

## Milestone 11 — Audit Log & Public Content

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M11-01 | Audit Log Append-Only | `AuditLogService` mencatat aksi penting; halaman lihat audit log | Critical | M3-02 | Tidak ada endpoint/UI untuk edit/hapus audit log | Done |
| M11-02 | Pengelolaan Konten Publik | CRUD konten publik (`draft`/`published`) oleh Sekretaris | Medium | M4-01, M5-01 | Hanya konten `published` tampil di publik | Done |

### Catatan Implementasi Milestone 11 (Audit Log & Public Content)

- **Service:** `app/Services/AuditLogQueryService.php` (read/query only) dan `app/Services/PublicContentService.php` (CRUD + audit). `AuditLogService` tetap insert-only (`record()` saja); tidak ada method update/delete.
- **Controller:** `app/Http/Controllers/Internal/AuditLogController.php` dan `app/Http/Controllers/Internal/PublicContentController.php`.
- **Form Request:** `app/Http/Requests/Audit/AuditLogFilterRequest.php`, `app/Http/Requests/PublicContent/PublicContentRequest.php`, `app/Http/Requests/PublicContent/PublicContentUpdateRequest.php`.
- **Migration tambahan:** tidak ada; tabel `audit_logs` dan `public_contents` dari `2026_01_01_000007_create_governance_tables.php` sudah mencukupi.
- **Endpoint audit log:** `GET /internal/audit-logs` (pagination, filter `module`, `action`, `admin_id`, `target_id`, `date_from`, `date_to`, `search`) dan `GET /internal/audit-logs/{auditLog}` (detail). Tidak ada endpoint POST/PUT/PATCH/DELETE; model `AuditLog` memblokir update/delete via guard `LogicException`, policy menolak update/delete untuk semua role.
- **Endpoint konten:** `GET/POST /internal/public-contents` dan `GET/PUT/DELETE /internal/public-contents/{publicContent}`; write hanya Sekretaris, Ketua read-only, guest ditolak.
- **Keputusan teknis:** query audit log memakai eager loading `admin:id,name,email`, urutan `created_at` terbaru + `id` sebagai tie-breaker. Validasi slug unik memakai `unique:public_contents,slug` dengan `ignore($publicContent->id)` saat update. Status default `draft` bila tidak dikirim; `content` wajib diisi pada create (sesuai ketentuan M11-02), `sometimes` pada update. Audit log `create/update/delete` untuk `public_contents` menyimpan `old_values` dan `new_values` lengkap.
- **Integrasi public API:** kontrak `GET /public/contents` dan `GET /public/contents/{slug}` tidak diubah; hanya `published` yang tampil, draft 404, slug tidak ditemukan 404, perubahan status langsung tercermin di public API.
- **Testing:** `AuditLogPublicContentTest.php` — 13 tests, 161 assertions (SQLite in-memory). Seluruh Feature suite — 70 tests, 632 assertions, 0 failed. Warning deprecation PDO `MYSQL_ATTR_SSL_CA` pada PHP 8.5 tidak berpengaruh pada hasil test.
- **Keterbatasan:** halaman/UI audit log dan pengelolaan konten tidak dibuat (scope backend only); `AuditLogQueryService` sengaja dipisah dari `AuditLogService` agar tidak menambah operasi tulis pada audit log.

## Milestone 12 - Testing & Finalization

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M12-01 | Unit & Feature Testing | Uji service layer, endpoint CRUD, perhitungan progres, dan saldo | Critical | M11-01, M11-02 | Seluruh test PHPUnit/Pest lulus | Done |
| M12-02 | Authorization & Security Testing | Uji RBAC (`Ketua` 403 pada write), privasi publik, upload file, & audit log | Critical | M12-01 | Tidak ada kebocoran akses atau data sensitif | Done |
| M12-03 | Dokumentasi & Persiapan Deployment | Finalisasi `README.md` dan checklist deployment | Medium | M12-02 | Aplikasi siap dijalankan di environment target | In Progress (validasi target pending) |

### Catatan Validasi Milestone 12 (M12-01 & M12-02)

- Perintah: `$env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; php artisan test` (PowerShell; `.env` tidak diubah).
- Hasil akhir: **109 tests lulus** (20 Unit, 89 Feature), **1.047 assertions**, exit code `0`; tidak ada test gagal maupun warning deprecation.
- Cakupan keamanan mencakup autentikasi dan pembatasan peran, operasi Ketua terhadap resource yang benar-benar ada, privasi payload publik, validasi upload LPJ/lampiran, akses unduh file privat, serta audit log append-only.
- Menambahkan uji CRUD resource inti oleh Sekretaris dan validasi empat status tugas; memperketat uji bahwa semua upaya tulis Ketua terhadap data yang ada menghasilkan `403` tanpa mengubah data atau menambah audit log.
- Mengganti konstanta SSL PDO yang deprecated pada PHP 8.5 dengan konstanta `Pdo\Mysql::ATTR_SSL_CA` saat tersedia, mempertahankan fallback untuk versi PHP sebelumnya.
- `README.md` kini menjelaskan ORBIT, setup backend, akun awal tanpa password default, test SQLite aman, penyimpanan privat, dan checklist sebelum deployment.
- Validasi SQLite tersebut adalah hasil M12-01/02; validasi koneksi environment development dan smoke test M12-03 dicatat terpisah di bawah ini.

### Catatan Validasi M12-03 (Environment Development)

- Konfigurasi dan schema aktif mengarah ke database `orbit`. Server XAMPP yang tersedia melaporkan **MariaDB 10.4.32**, bukan MySQL 8.0+ yang ditetapkan sebagai target; hasil ini tidak dapat dianggap sebagai validasi MySQL 8.
- Pada validasi sebelum remediasi backend, `php artisan migrate:status` menunjukkan seluruh 10 migration lama tercatat `Ran`, tanpa migration pending. Tidak ada migration dijalankan atau diubah pada database development/pengguna; tujuh migration remediasi `2026_12_19_000001`–`000007` yang ditambahkan kemudian berstatus belum dijalankan.
- Pemeriksaan metadata read-only menemukan 34 tabel InnoDB, 32 foreign key, 13 unique constraint, kolom transaksi keuangan `DECIMAL(15,2)`, progres `DECIMAL(5,2)`, serta kolom JSON MariaDB berupa `LONGTEXT` dengan constraint `JSON_VALID`.
- Smoke test terisolasi: `$env:ORBIT_MYSQL_SMOKE='1'; php artisan test tests\Feature\MySqlSmokeTest.php` — **1 test lulus, 63 assertions, exit code 0** pada MariaDB tersebut. Alur mencakup login, dashboard, public API, CRUD organisasi, tugas dan progres, LPJ upload/download, transaksi dan saldo, evaluasi, laporan dan JSON persistence, audit log, serta konten publik. Probe unique/FK turut lulus.
- Semua data smoke test berada dalam transaksi; test memastikan data admin uji hilang setelah rollback. File uji menggunakan direktori storage privat terpisah yang dibersihkan saat teardown. Tidak ada data organisasi existing yang diubah secara permanen.
- Asersi awal pada smoke test mengharapkan field `status` dari public content API. Field itu memang tidak diekspos oleh `PublicContentResource`; asersi diperbaiki agar memverifikasi slug dan judul yang memang merupakan kontrak publik. Tidak ditemukan bug aplikasi dari kegagalan tersebut.
- `README.md` memisahkan validasi yang sudah dilakukan, hal yang belum diverifikasi, dan konfigurasi yang wajib dilakukan pada environment target.
- **M12-03 tetap In Progress** karena MySQL 8.0+ target belum tersedia untuk validasi. Deployment tidak dilakukan; `.env` dan migration lama tidak diubah.

### Catatan Remediasi Backend (REM-05 s.d. REM-12)

- **Status keseluruhan:** implementasi backend selesai dan teruji pada SQLite in-memory; **tujuh migration baru belum dijalankan** pada database development/pengguna dan validasi MySQL 8.0+ tetap pending. `.env`, database pengguna, dan frontend tidak diubah; tidak ada commit/push. Status final per finding dan hasil pengujian terbaru dicatat pada bagian "Tindak Lanjut Final Remediasi Backend" di bawah.

| ID | Cakupan | Hasil |
| :--- | :--- | :--- |
| REM-05 / REM-06 | Profil organisasi draft terpisah dari data terbit; draft tidak pernah publik; backfill profil lama sebagai published | Done (backend) |
| REM-07 | Laporan mendukung `json` (default), `pdf`, `xlsx`, dan `docx` | Done (backend) |
| REM-08 | Upload foto anggota & logo organisasi ke disk privat; endpoint publik hanya melayani media yang memenuhi aturan publikasi | Done (backend) |
| REM-09 | Otorisasi Laravel Policies (`$this->authorize`) di seluruh controller internal; middleware hanya auth/peran; route `/internal/operational-check` dihapus | Done (backend) |
| REM-10 | Audit log append-only di level aplikasi dan database (trigger `BEFORE UPDATE`/`BEFORE DELETE`) | Done (backend), migration pending dijalankan |
| REM-11 | Target MySQL 8.0+ | Blocked: environment development hanya MariaDB 10.4.32; migration baru belum dijalankan; `.env` tidak diubah |
| REM-12 | Hapus `app/Models/User.php` dan `UserFactory` setelah audit dependensi | Done; migration/tabel `users` lama dibiarkan |

- **Endpoint baru/berubah:** `/internal/admins` (CRUD/aktivasi/nonaktifkan), `/internal/tasks/{task}/verify`, `/internal/organization-profile` (draft/publish/logo), `/internal/members/{member}/photo`, `/public/members/{member}/photo`, `/public/organization/logo`, dan `POST /internal/reports/generate` menerima `format`. Kontrak lengkap: `docs/api.md`.
- **Aturan yang dipertahankan:** `work_programs.division_id` wajib (REM-01); state machine LPJ + revisi chain + `lpj_document_versions` append-only (REM-02); tipe kategori keuangan tidak dapat diubah saat dipakai transaksi (REM-03); Ketua read-only kecuali menonaktifkan Sekretaris; Sekretaris pengelola operasional; anggota tanpa akun; tugas `Selesai` hanya melalui verifikasi Sekretaris; ekstraksi LPJ tidak otomatis membuat transaksi keuangan.
- **Migration baru (belum dijalankan):** `2026_12_19_000001_add_fr19_fields_to_work_programs_table.php`, `2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php`, `2026_12_19_000003_create_lpj_document_versions_table.php`, `2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table.php`, `2026_12_19_000005_add_export_format_to_reports_table.php`, `2026_12_19_000006_add_audit_log_append_only_triggers.php`, `2026_12_19_000007_add_lpj_immutability_triggers.php`.
- **Pengujian remediasi awal (SQLite in-memory, sebelum audit final):** `php artisan test` → **147 passed, 1 skipped, 1500 assertions, 0 failed** (exit code 0). Test yang di-skip adalah `MySqlSmokeTest` (opt-in `ORBIT_MYSQL_SMOKE=1`). Hasil terbaru setelah audit final ada di bagian berikutnya.
- **Test baru remediasi:** `TaskVerificationTest`, `AdminAccountManagementTest`, `MediaManagementTest`, `AuditLogImmutabilityTest`; perluasan `OrganizationProfileTest`, `EvaluationReportingTest`, dan `AuthorizationPolicyTest`.
- **Dokumentasi:** `docs/api.md` dibuat; `docs/database.md`, `docs/architecture.md`, `docs/tasks.md`, dan `README.md` diperbarui. `docs/design.md` tidak diubah.
- **M12-03 tetap In Progress:** tujuh migration remediasi harus divalidasi/dijalankan pada MySQL 8.0+ setelah backup dan persetujuan; smoke test MySQL 8 belum dapat dijalankan pada environment saat ini. Runbook rollout/rollback/backfill/staging ada di `docs/deployment.md`.

### Tindak Lanjut Final Remediasi Backend (H-01, M-01 s.d. M-07, L-01 s.d. L-03)

- **Cakupan:** audit dan penutupan gap backend saja. Frontend, `.env`, database pengguna/development, dan `docs/design.md` tidak diubah; tidak ada commit/push; tidak ada dependensi baru.
- **Status finding:**

| ID | Temuan | Status akhir |
| :--- | :--- | :--- |
| H-01 | Rollback `000002` berisiko kehilangan metadata reviewed/rejected/revisi | **Done/terverifikasi (SQLite)** — rollback menolak bila ada `reviewed_at`/`reviewed_by`/status reviewed, metadata rejected, atau baris revisi (`parent_document_id`); test ditambahkan pada `MigrationSafetyTest`. Eksekusi rollback pada MySQL 8.0+ masih pending. |
| M-01 | Reupload LPJ harus membersihkan ekstraksi lama/kegagalan | **Done/terverifikasi (SQLite)** — perilaku reupload & cleanup ekstraksi tercakup test LPJ yang lulus. |
| M-02 | Duplikasi revisi LPJ harus dicegah dengan lock + unique constraint | **Done/terverifikasi (SQLite; lock/unique MySQL pending)** — aturan aplikasi, transaksi, dan unique `(parent_document_id, revision_number)` teruji pada SQLite. |
| M-03 | Penghapusan divisi harus aman terhadap relasi/race | **Done/terverifikasi (SQLite; lock/FK MySQL pending)** — `DivisionController::destroy` memakai transaksi + `lockForUpdate()`, cek anggota/program kerja, dan memetakan pelanggaran FK ke `422`. |
| M-04 | Imutabilitas LPJ `verified` & versi harus ditegakkan aplikasi + database | **Done/terverifikasi (SQLite; trigger MySQL pending)** — model, service, dan trigger `000007` teruji pada SQLite. |
| M-05 | Trigger audit/LPJ harus pulih dari pembuatan parsial | **Done/terverifikasi (SQLite; trigger MySQL pending)** — migration `000006`/`000007` membersihkan trigger parsial sebelum/sesudah kegagalan, memverifikasi keberadaan semua trigger, dan memberi error actionable; diuji untuk audit log (`000006`) dan LPJ (`000007`). |
| M-06 | Backfill LPJ versions & profil harus tervalidasi, idempoten, dapat dilanjutkan | **Done/terverifikasi (SQLite; DDL/backfill MySQL pending)** — backfill per baris, validasi jumlah/kelengkapan, tanpa `INSERT IGNORE`; diuji idempoten/resume/kegagalan pada SQLite. |
| M-07 | Aturan akun admin (peran, self, last secretary, audit) | **Done/terverifikasi (SQLite; lock/race MySQL pending)** - `AdminAccountManagementTest` 17 test lulus; guard deaktivasi Sekretaris aktif terakhir ditambahkan di `AdminService` dan diuji. Lihat "Tindak Lanjut C-01 / M-07" di bawah. |
| L-01 | `work_programs.division_id` nullable untuk data legacy | **Done/terverifikasi (SQLite)** — data legacy tetap terbaca dengan `division: null` tanpa divisi rekaan; API create tetap wajib `division_id`; prosedur backfill manual didokumentasikan di `docs/deployment.md` dan `docs/database.md`. |
| L-02 | Cleanup file baru saat upload gagal/transaksi gagal | **Done/terverifikasi (SQLite)** — `PrivateFile` memverifikasi penulisan dan membersihkan file baru; `MediaService`/`FinanceService`/`LpjService` membersihkan file baru saat kegagalan; `ReportService` membersihkan arsip bila DB gagal; penghapusan file lama memakai containment kanonik `PrivateFile::delete()`. |
| L-03 | Batasan append-only audit log | **Done/terverifikasi (SQLite; trigger MySQL pending)** — didokumentasikan: `UPDATE`/`DELETE` ditolak trigger, `INSERT` tetap diizinkan, `TRUNCATE` tidak dicegat, DBA berhak istimewa di luar kontrol aplikasi. |

- **Perubahan implementasi utama:**
  - `phpunit.xml` mengatur default SQLite in-memory sehingga `php artisan test` aman tanpa override shell dan tanpa menyentuh `.env`.
  - Upload LPJ, foto anggota, logo, dan lampiran keuangan menangani kegagalan storage sebagai `422` dengan pesan generik; generate laporan tetap `500` generik dan `ReportExportService` melempar exception bila serialisasi JSON gagal.
  - `LpjService` membaca file ekstraksi melalui `PrivateFile::path()` untuk pengecekan containment.
  - Test baru `StorageFailureHandlingTest.php` (7 test) mencakup kegagalan storage upload, preservasi foto lama, cleanup file saat DB gagal, kegagalan storage laporan, kegagalan encoding JSON laporan, dan penolakan penghapusan file lama di luar containment kanonik; `MigrationSafetyTest.php` diperluas untuk rollback metadata reviewed dan pemulihan/idempotensi trigger `000007`.
- **Hasil pengujian terbaru (SQLite in-memory, default `php artisan test`):**
  - Test terarah: LPJ **22 passed (215 assertions)**; Organisasi/Program Kerja **11 passed (155 assertions)**; Akun Admin **11 passed (127 assertions)**; Audit Log/Migration Safety **12 passed (68 assertions)**; Storage/Media/QA **27 passed (333 assertions)**; Profil Organisasi **7 passed (108 assertions)**; Keuangan **14 passed (136 assertions)**; Auth/RBAC & Policy **15 passed (89 assertions)**; Publik & Konten Publik **17 passed (184 assertions)**.
  - Suite penuh: `php artisan test --compact` → **184 passed, 1 skipped, 1861 assertions, 0 failed**, exit code `0`, durasi `19.31s` (rerun final setelah laporan ditambahkan; run sebelumnya `21.02s`). Test yang di-skip adalah `MySqlSmokeTest` (opt-in `ORBIT_MYSQL_SMOKE=1`; tidak dijalankan pada database pengguna).

### Tindak Lanjut Remediasi Phase 2 (Audit Final)

- **Cakupan:** perbaikan temuan audit final pada statistik publik, formula XLSX, containment penghapusan file privat, penguncian verifikasi tugas, race kategori/tipe keuangan beserta pemetaan `422`, konsistensi dokumen, dan penguatan test. Frontend, `.env`, database pengguna, dependency, dan `docs/design.md` tidak diubah; tidak ada migration yang dijalankan.
- **Temuan yang ditangani:** statistik publik kini hanya menghitung anggota `active` dengan `member_publications.is_published = true`; teks pengguna XLSX ditulis sebagai sel string eksplisit; `PrivateFile::delete()` memakai validasi path relatif + containment kanonik untuk cleanup media/lampiran/LPJ/laporan; `TaskService::verify()` mengunci baris tugas; transaksi/kategori keuangan mengunci baris terkait dan error domain dipetakan ke `422`; `DatabaseFoundationTest` mencakup 26 tabel termasuk `lpj_document_versions`; `MigrationSafetyTest` mencakup pemulihan/idempotensi trigger `000007`; referensi/penomoran dokumen diperbaiki.
- **Tetap blocked/pending:** requirement penolakan tugas (`F-01`) dan format LPJ `.doc` (`F-02`) memerlukan keputusan produk; validasi MySQL 8.0+ untuk migration, enum, trigger `SIGNAL`, lock/unique InnoDB, serta rollback/backfill tetap `BLOCKED` sampai environment target tersedia. Status `docs/requirement.md` Draft tidak diubah tanpa otorisasi.
- **Hasil pengujian Phase 2 (SQLite in-memory):** test terarah **78 passed (843 assertions)**; suite penuh **184 passed, 1 skipped, 1861 assertions, 0 failed**, exit code `0`, durasi `19.31s` (rerun final). Laporan lengkap: `docs/remediation-phase-2-report.md`.
- **Dokumentasi:** `docs/database.md`, `docs/architecture.md`, `docs/api.md`, `docs/tasks.md`, `README.md` diperbarui; `docs/deployment.md` dibuat sebagai runbook backup, rollout, rollback, backfill, hak akses, pemulihan kegagalan, dan checklist staging MySQL 8.
- **Status kesiapan:** backend siap untuk validasi staging pada MySQL 8.0+; **belum siap production**. Validasi MySQL 8.0+ (migration `000001`–`000007`, trigger `SIGNAL`, enum, lock/unique InnoDB, backup/restore) dan smoke test pada target tetap menjadi blocker **M12-03** karena hanya MariaDB 10.4.32 yang tersedia dan migration tidak boleh dijalankan pada database pengguna.

### Tindak Lanjut Remediasi Phase 3 (F-01, F-02, F-07)

- **Cakupan:** implementasi keputusan yang disetujui untuk `F-01` (penolakan verifikasi tugas), `F-02` (dukungan format LPJ), dan `F-07` (refaktor arsitektur controller ke Form Requests + Service Layer + Policy), beserta sinkronisasi dokumentasi dan pengujian regresi. Frontend, `.env`, database pengguna/development, dependency, migration, dan `docs/design.md` tidak diubah; tidak ada commit/push.
- **F-01 (Task Rejection) — VERIFIED pada SQLite in-memory:**
  - Route baru `POST /internal/tasks/{task}/reject` pada grup `role:sekretaris`; Form Request `RejectTaskRequest` mewajibkan `reason` string maks 1000 karakter.
  - `TaskService::reject()` mengunci baris tugas (`lockForUpdate()`), hanya menerima status `Menunggu Verifikasi`, mengembalikan status ke `Sedang Dikerjakan`, mengosongkan `verified_at`/`verified_by`, menghitung ulang progres, dan mencatat audit `reject` modul `tasks` berisi `rejection_reason` serta nilai lama/baru. Alasan kosong/spasi ditolak `422`; status lain termasuk `Selesai` ditolak `422`; guest/Ketua `401`/`403`. Tugas dapat diperbaiki dan diajukan ulang; `Selesai` tetap hanya melalui verifikasi. Tanpa perubahan skema (`audit_logs` append-only menyimpan riwayat).
  - Test baru pada `TaskVerificationTest`: 8 skenario penolakan; total file 14 passed (104 assertions).
- **F-02 (LPJ Format Support) — VERIFIED pada SQLite in-memory:**
  - Format yang benar-benar dapat divalidasi, dibaca, disimpan, dan diekstraksi hanya **PDF** dan **DOCX**; tidak ada format khusus penyimpanan tanpa ekstraksi. `App\Support\LpjFileFormat` memusatkan allowlist ekstensi + MIME, pencocokan pasangan, batas 10 MB, dan error validasi; aturan diterapkan pada upload, reupload, dan revise serta dicek ulang di service.
  - `.doc`/`application/msword`, format lain, ketidaksesuaian ekstensi-MIME, file rusak/palsu, dan ukuran berlebih ditolak `422` tanpa menyimpan file/metadata; ekstraksi hanya menangani PDF/DOCX (cabang `.doc` dihapus). Status LPJ tetap `uploaded`, `extracted`, `reviewed`, `verified`, `rejected`; versi file append-only.
  - Test baru `LpjFormatSupportTest` (7 test, 49 assertions) mencakup PDF/DOCX nyata, `.doc`, mismatch ekstensi/MIME, file rusak/palsu, ukuran berlebih, dan konsistensi status/versi; test LPJ existing (`LpjManagementTest`, `LpjStateMachineTest`) tetap lulus 18 passed (202 assertions).
- **F-07 (Controller Architecture Refactor) — VERIFIED pada SQLite in-memory:**
  - Service baru: `DivisionService`, `PositionService`, `ActivityService`, `MemberService`, `WorkProgramService`, `PublicWebsiteService`; Form Request baru untuk organisasi (`Organization/*`), admin/filter internal, evaluasi, keuangan, laporan, konten publik, dan endpoint publik.
  - Controller internal terkait dan `PublicWebsiteController` menjadi tipis: validasi di Form Request, logika bisnis/transaksi/audit di Service, otorisasi resource tetap di Policy (`$this->authorize()`), response JSON/status code/pesan dipertahankan. Filter yang sebelumnya belum tervalidasi kini tervalidasi Form Request tanpa mengubah kontrak endpoint yang tidak diwajibkan.
  - Test regresi baru `ControllerRefactoringTest` (6 test, 77 assertions) mencakup validasi filter, filter publik, pesan dependensi hapus divisi/jabatan/anggota/kegiatan/program kerja tanpa audit saat ditolak, unique ignore-self, dan Ketua tetap read-only.
- **Hasil pengujian Phase 3 (SQLite in-memory):** suite penuh `php artisan test --compact` → **205 passed, 1 skipped, 2052 assertions, 0 failed**, exit code `0`, durasi `15.08s` (skip adalah `MySqlSmokeTest` opt-in yang tidak dijalankan pada database pengguna). Laporan lengkap: `docs/remediation-phase-3-report.md`.
- **Dokumentasi:** `docs/requirement.md` (FR-25/FR-26/FR-26A, FR-35, FR-43, BR-08/BR-12, use case 8.4/8.5, kriteria penerimaan; status Draft tidak diubah), `docs/architecture.md`, `docs/api.md`, `docs/rules.md`, `docs/database.md`, `docs/tasks.md`, dan `README.md` disinkronkan.
- **Tetap blocked:** validasi MySQL 8.0+ (migration, enum, trigger `SIGNAL`, lock/unique InnoDB, rollback/backfill, smoke test target) tetap **BLOCKED**; `M12-03` tetap In Progress dan ORBIT belum siap production. Tidak ada migration yang dijalankan.

### Tindak Lanjut C-01 / M-07 (22 Desember 2026)

- **Temuan:** `AdminService::deactivate()` belum melindungi Sekretaris aktif terakhir; Ketua dapat menonaktifkan satu-satunya Sekretaris, sementara pembuatan/aktivasi akun hanya dapat dilakukan Sekretaris aktif. Kondisi ini berisiko membuat tidak ada aktor aplikasi yang dapat memulihkan pengelolaan akun.
- **Perbaikan:** `AdminService::deactivate()` sekarang memanggil guard service-layer di dalam `DB::transaction()`. Guard mengunci baris role Sekretaris bersama, menghitung Sekretaris aktif lain dengan `lockForUpdate()`, dan menolak deaktivasi bila tidak ada Sekretaris aktif lain. Guard yang sama digunakan pada perubahan peran agar invariant konsisten. Pesan penolakan: `Sekretaris aktif terakhir tidak dapat dinonaktifkan. Tambahkan atau aktifkan Sekretaris lain terlebih dahulu.`
- **Authorization:** `AdminPolicy` dan route tidak diubah. Ketua tetap dapat menonaktifkan Sekretaris jika masih ada Sekretaris aktif lain; Sekretaris tetap dapat menonaktifkan admin lain selain dirinya; aktivasi tetap khusus Sekretaris.
- **Test:** `AdminAccountManagementTest` diperluas menjadi **17 test / 151 assertions** untuk mencakup penolakan Sekretaris terakhir, keberhasilan saat ada Sekretaris lain, deaktivasi non-Sekretaris, Sekretaris nonaktif tidak dihitung, rangkaian permintaan deaktivasi tidak menghabiskan seluruh Sekretaris, dan otorisasi aktivasi. Suite penuh: **211 passed, 1 skipped, 2076 assertions, 0 failed**, exit code `0`, durasi `47.33s` (SQLite in-memory).
- **Batasan:** SQLite tidak menjalankan lock InnoDB secara nyata. Mekanisme role-row lock + `lockForUpdate()` untuk dua permintaan deaktivasi benar-benar bersamaan tetap harus divalidasi pada MySQL 8.0+ staging; status MySQL tetap **BLOCKED** dan `M12-03` tetap In Progress.
- **Dokumentasi:** `docs/final-audit-report.md` dan `docs/final-consolidation-report.md` disinkronkan. `docs/requirement.md` tetap Draft dan tidak diubah. Laporan lengkap: `docs/orbit-remediation-followup-report.md`.

---

## Traceability Matrix (Dokumentasi -> Implementasi)

| Kebutuhan (`requirement.md`) | Arsitektur (`architecture.md`) | Database (`database.md`) | Desain (`design.md`) | Tasks (`tasks.md`) |
| :--- | :--- | :--- | :--- | :--- |
| Public Website | Public Environment | `organization_profiles`, `members`, `member_publications`, `public_contents` | Public Website Layout | M4-01, M4-02, M11-02 |
| Auth & RBAC | Session Cookie + Policies | `roles`, `admins` | Topbar & Role Badge | M3-01, M3-02 |
| Anggota, Proker, Tugas, Jadwal | Service Layer + Eloquent | `divisions`, `positions`, `members`, `work_programs`, `tasks`, `activities` | Tables, Forms, Badges | M6-01, M6-02, M6-03 |
| Monitoring Progres | `ProgressService` | `tasks`, `progress_adjustments` | Progress Bar & Modal | M7-01, M7-02 |
| LPJ & Ekstraksi | Private Storage + Parser | `lpj_documents`, `lpj_document_versions`, `lpj_extractions`, `lpj_committee_members`, `lpj_financial_items` | Dropzone & Review UI | M8-01, M8-02 |
| Keuangan | `FinanceService` | `financial_categories`, `financial_transactions`, `financial_attachments` | Finance Cards & Table | M9-01 |
| Evaluasi & Laporan | `ReportService` | `evaluations`, `reports` | Report Table & Export | M10-01, M10-02 |
| Audit Log | `AuditLogService` (Append-only) | `audit_logs` | Audit Table | M11-01 |
