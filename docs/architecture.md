# SYSTEM ARCHITECTURE DOCUMENT

**ORBIT — Organization Management & Monitoring System**  
*Tagline: Organize. Collaborate. Monitor.*  
**Versi:** 2.0 (Final Technology Stack)  
**Status:** Finalized  
**Acuan:** `AGENTS.md`, `docs/requirement.md`, `docs/database.md`

---

## 1. System Overview

ORBIT adalah sistem informasi berbasis web untuk **satu organisasi per instalasi** yang memisahkan dua lingkungan utama:
1. **Public Website:** Media informasi resmi organisasi (Beranda, Profil, Visi & Misi, Struktur Organisasi, Direktori Anggota Publik terbatas, Statistik Angkatan, Informasi Kegiatan Publik) yang dapat diakses Pengunjung tanpa autentikasi.
2. **Internal Management Dashboard:** Lingkungan pengelolaan administrasi, program kerja, penugasan, jadwal, progres, LPJ, keuangan, evaluasi, laporan, konten publik, dan audit log yang hanya dapat diakses oleh Admin terautentikasi (`Ketua` sebagai *read-only* dan `Sekretaris` sebagai pengelola operasional utama).

---

## 2. Architecture Principles

1. **Separation of Concerns:** Pemisahan jelas antara Presentation Layer (Vue 3), Application Layer (Laravel Controllers/Requests), Business Logic Layer (Laravel Services), dan Data Access Layer (Eloquent ORM).
2. **Security by Design & Least Privilege:** Otorisasi ditegakkan di backend melalui Laravel Middleware dan Policy; peran `Ketua` hanya memiliki akses baca (*read-only*).
3. **Single Source of Truth:** Aturan bisnis dan validasi berada di backend Laravel; frontend Vue 3 tidak menduplikasi aturan bisnis.
4. **Data Integrity & Traceability:** Operasi kritis menggunakan database transaction (`DB::transaction`) dan dicatat ke `audit_logs` secara *append-only*.

---

## 3. Technology Stack (Final)

| Komponen | Teknologi Final | Versi / Spesifikasi | Peran dalam Sistem |
| :--- | :--- | :--- | :--- |
| **Backend** | Laravel Framework | Laravel 12 (PHP 8.2+) | Routing, Controllers, Form Requests, Services, Policies, Eloquent ORM, Storage, Queue/Jobs |
| **Ekspor Laporan** | Dompdf / PhpSpreadsheet / PhpWord | `dompdf/dompdf` v3.1.6, `phpoffice/phpspreadsheet` v5.13.0, `phpoffice/phpword` v1.4.0 | Render laporan PDF, XLSX, dan DOCX dari payload laporan yang sama dengan JSON |
| **Frontend** | Vue.js 3 + Vite | Vue 3 (Composition API) + Vite | Presentation Layer (Public Website & Internal Dashboard), reusable components, Pinia (jika diperlukan), Vue Router (jika diperlukan) |
| **UI Styling** | Tailwind CSS | Tailwind CSS v3/v4 (kompatibel Vite) | Design tokens, layout responsif, komponen UI konsisten |
| **Database** | MySQL (InnoDB) | MySQL 8.0+ (InnoDB) | Penyimpanan relasional, foreign key, transaksi ACID, trigger append-only audit log |
| **Testing** | PHPUnit / Pest | Bawaan Laravel 12 | Unit, Feature, Authorization, dan Security testing |

---

## 4. Keputusan Integrasi Frontend–Backend

### Evaluasi Pendekatan
1. **Vue SPA Terpisah + Laravel REST API (Sanctum Token/Cookie):** Memerlukan manajemen CORS, duplikasi routing, dan kompleksitas deployment terpisah.
2. **Vue 3 Terintegrasi dalam Laravel via Vite (Monolith Modular):** Laravel menangani routing utama, session cookie, CSRF protection, dan menyajikan *entry point* Blade yang me-mount aplikasi Vue 3 melalui Vite.

### Keputusan Final
**Dipilih: Vue 3 Terintegrasi dalam Laravel menggunakan Vite** (dengan komunikasi data via Axios ke endpoint internal Laravel yang dilindungi session & CSRF, atau Inertia/hybrid mounting per halaman/area).
- **Alasan:**
  - Keamanan autentikasi lebih tinggi menggunakan **Laravel Session Cookie (`HttpOnly`, `SameSite=Lax`) + CSRF Token**, tanpa menyimpan token sensitif di `localStorage`.
  - Deployment lebih sederhana (satu repository, satu server aplikasi).
  - Konsisten dengan kebutuhan ORBIT yang hanya melayani satu organisasi per instalasi.

---

## 5. Backend Architecture (Laravel 12)

Struktur lapisan backend:
- **Routes (`routes/web.php`, `routes/api.php`):** Memisahkan rute publik, rute autentikasi admin, dan rute internal dashboard. Seluruh rute internal menggunakan prefix `/internal`; rute publik menggunakan `/public`.
- **Middleware:** `auth` (memastikan admin login), `role:ketua,sekretaris` pada rute internal baca, dan `role:sekretaris` pada rute tulis (termasuk manajemen akun admin). Middleware hanya menangani autentikasi dan pembatasan peran; otorisasi bisnis per resource ditegakkan oleh Laravel Policies melalui `$this->authorize(...)` di controller.
- **Form Requests (`app/Http/Requests`):** Validasi input ketat di sisi server (termasuk validasi file PDF/DOCX, gambar JPG/PNG/WebP maks 2 MB, format ekspor laporan `json/pdf/xlsx/docx`, dan `division_id` wajib pada program kerja).
- **Controllers (`app/Http/Controllers`):** Tipis (*thin controllers*), hanya menerima request, memanggil `authorize`, memanggil Service, dan mengembalikan response JSON/file.
- **Service Layer (`app/Services`):** Menampung seluruh logika bisnis: `TaskService` (verifikasi tugas), `AdminService` (manajemen akun admin), `OrganizationProfileService` (draft/publish profil), `MediaService` (upload/ganti/hapus media privat), `ProgressService`, `LpjService` (state machine & revisi LPJ), `FinanceService`, `EvaluationService`, `ReportService` + `ReportExportService` (ekspor PDF/XLSX/DOCX), `AuditLogService`.
- **Policies (`app/Policies`):** `OperationalPolicy` untuk resource operasional (view/create/update/delete), `AdminPolicy` untuk manajemen akun admin, `AuditLogPolicy` read-only. Semua controller internal memanggil `$this->authorize(...)`; route `/internal/operational-check` sementara telah dihapus.
- **Models (`app/Models`):** Eloquent ORM dengan relasi eksplisit dan `$fillable`/`$guarded` yang ketat. `App\Models\User` dan `UserFactory` telah dihapus karena anggota tidak memiliki akun; migration lama tabel `users` dibiarkan tanpa perubahan.
- **Form Requests & validasi error konsisten:** Pelanggaran aturan bisnis pada service dikembalikan sebagai `422` JSON dengan `message`, sedangkan otorisasi menghasilkan `401`/`403`.

---

## 6. Frontend Architecture (Vue.js 3 + Vite + Tailwind CSS)

- Menggunakan **Vue 3 Composition API** (`<script setup>`).
- **Dua Lingkungan Antarmuka:**
  - `Public`: Layout bersih untuk Pengunjung (Beranda, Profil, Visi Misi, Struktur, Direktori Publik, Statistik, Kegiatan).
  - `Dashboard`: Layout dengan Sidebar + Topbar untuk Admin (`Ketua` dan `Sekretaris`). UI menyembunyikan tombol aksi tulis untuk `Ketua`, namun penegakan keamanan tetap di backend.
- **State Management & HTTP:** Pinia (untuk state global seperti profil admin aktif dan notifikasi) dan Axios (terkonfigurasi otomatis dengan CSRF token Laravel).

---

## 7. Database Architecture (MySQL InnoDB)

- Menggunakan **MySQL dengan engine InnoDB** untuk mendukung *foreign key constraints* dan transaksi ACID.
- Seluruh 25 entitas pada `docs/database.md` dipertahankan.
- Operasi yang mengubah banyak tabel (mis. verifikasi tugas + hitung ulang progres, atau verifikasi LPJ) wajib dibungkus `DB::transaction()`.

---

## 8. Authentication & Role-Based Access Control (RBAC)

- **Autentikasi:** Menggunakan sistem autentikasi bawaan Laravel berbasis **Session Cookie** (`web` guard, model `Admin`). Tidak ada fitur registrasi publik; tidak ada akun anggota.
- **Aktor & Peran:**
  - `Pengunjung`: Tanpa login, hanya akses rute publik.
  - `Ketua`: Login Admin, hanya akses `GET` / *read-only* pada seluruh modul internal, **kecuali** hak menonaktifkan akun `Sekretaris`. Ketua tidak dapat membuat, mengubah, mengaktifkan, atau menghapus data operasional/akun lain.
  - `Sekretaris`: Login Admin, akses penuh operasional (CRUD anggota, proker, tugas, jadwal, progres, LPJ, keuangan, evaluasi, laporan, konten publik) serta manajemen akun admin lain (buat, ubah, aktifkan, nonaktifkan). Self-deactivation dan self-activation ditolak.
  - Admin nonaktif (`is_active=false`) ditolak saat login, ditolak middleware (`401`), dan ditolak seluruh Policy.
- **Manajemen Akun Admin:** Endpoint `/internal/admins` (list/detail untuk kedua peran; create/update/activate khusus Sekretaris; deactivate oleh Sekretaris untuk admin lain atau oleh Ketua khusus target Sekretaris). Password selalu di-hash, tidak pernah dikembalikan di response, dan tidak pernah ditulis ke audit log (hanya flag `password_changed`).

---

## 9. File Storage, Media & LPJ Document Processing Architecture

- **File Storage:** File privat (dokumen LPJ, versi revisi LPJ, lampiran keuangan, arsip laporan, foto anggota, dan logo organisasi) disimpan di disk privat `local` (`storage/app/private`). Tidak ada symbolic link `public/storage` yang mengekspos file privat. Aset publik hanya dilayani melalui endpoint publik terproteksi aturan publikasi:
  - `GET /public/members/{member}/photo`: hanya `200` jika anggota `active`, `member_publications.is_published=true`, dan file ada; selain itu `404`.
  - `GET /public/organization/logo`: hanya `200` jika profil `is_published=true` memiliki `logo_path` dan file ada; selain itu `404`.
  - Resource publik hanya mengembalikan URL relatif (`photo_url`, `logo_url`), bukan path penyimpanan privat.
- **Upload Media:** Sekretaris mengunggah foto anggota (`POST /internal/members/{member}/photo`, field `photo`) dan logo organisasi ke draft (`POST /internal/organization-profile/logo`, field `logo`); format JPG/JPEG/PNG/WebP, maks 2 MB. File lama yang diganti dihapus dengan aman setelah transaksi berhasil; logo draft dipromosikan menjadi `logo_path` saat publish dan logo terbit lama dibersihkan.
- **LPJ Processing & State Machine:**
  1. Sekretaris mengunggah PDF/DOCX → validasi MIME & ukuran → file asli disimpan permanen di disk privat; metadata file asli juga dicatat pada `lpj_document_versions` (append-only, dengan `revision_number`).
  2. Status dokumen mengikuti `uploaded` → `extracted` → `reviewed` → `verified`, dengan `rejected` untuk penolakan beralasan. Sekretaris dapat mengunggah ulang (`reupload`) atau membuat revisi berantai (`revise`, `parent_document_id`).
  3. Service ekstraksi mengisi `lpj_extractions`, `lpj_committee_members`, dan `lpj_financial_items`; hasil ekstraksi wajib ditinjau dan dikoreksi manusia sebelum verifikasi.
  4. LPJ berstatus `verified` bersifat immutable; koreksi dilakukan melalui LPJ baru yang terkait (`parent_document_id`), bukan mengubah dokumen terverifikasi.
  5. **Aturan Ketat:** Ekstraksi LPJ tidak otomatis membuat record di `financial_transactions`; pencatatan transaksi keuangan tetap melalui alur terpisah dengan konfirmasi.
- **Laporan:** Generate laporan mendukung format `json` (default), `pdf`, `xlsx`, dan `docx`, disimpan pada `reports/YYYY/MM/{uuid}.{format}` di disk privat. Nama file unduhan disanitasi; path traversal ditolak. Ekspor laporan tidak mengubah data keuangan.

---

## 10. Audit Logging & Security Architecture

- **Audit Log:** Service `AuditLogService` (insert-only) mencatat `admin_id`, `role_name`, `action`, `module`, `target_id`, `old_values`, `new_values`, dan `created_at` ke tabel `audit_logs`. Aksi penting yang tercatat mencakup autentikasi, CRUD operasional, verifikasi tugas (`verify`), manajemen admin (`create/update/deactivate/activate`), upload media (`upload_photo`, `upload_logo`), draft/publish profil (`save_draft`, `publish`), generate laporan (`generate_report`), dan penyesuaian progres (`adjust_progress`).
- **Append-Only:** Tidak ada endpoint/UI untuk `UPDATE` atau `DELETE` pada `audit_logs`. Model `AuditLog` menolak update/delete dengan `LogicException`; Policy read-only; migration `2026_12_19_000006` menambahkan trigger database yang menolak `UPDATE`/`DELETE` langsung (SQLite `RAISE(ABORT)`, MySQL/MariaDB `SIGNAL SQLSTATE '45000'`). Insert tetap diizinkan.
- **Keamanan:** Password di-hash menggunakan `Hash::make` (bcrypt default Laravel), proteksi CSRF aktif, rate limit login, validasi file ketat, path file privat diverifikasi tetap di dalam root storage (`PrivateFile::path`), dan data sensitif anggota (`nim`, `phone`, `email`, `full_bio`, `photo_path`) difilter di backend sebelum dikirim ke endpoint publik. Kebijakan publikasi profil organisasi memastikan `draft_payload` tidak pernah dikirim ke publik.
- **Halaman/UI:** Frontend belum termasuk cakupan remediasi backend; endpoint tersedia untuk dikonsumsi UI pada fase frontend.

---

## 11. Deployment & Environment Configuration

- **Environment:** `.env` menyimpan konfigurasi `APP_ENV`, `DB_CONNECTION=mysql`, `DB_HOST`, `DB_DATABASE`, `SESSION_DRIVER=database` (atau `file`), dan `FILESYSTEM_DISK=local`. `.env` tidak diubah oleh remediasi backend.
- **Deployment:** Aplikasi Laravel + asset hasil build `npm run build` (Vite) dijalankan pada web server (Nginx/Apache + PHP-FPM) dengan MySQL 8.0+. PHP 8.2+ dengan ekstensi `pdo_mysql`, `fileinfo`, `gd`, dan `zip` diperlukan untuk database, validasi file, gambar, dan ekspor XLSX/DOCX.
- **Status Validasi Database:** Test suite memakai SQLite in-memory (aman, tidak menyentuh database pengguna). Environment development yang tersedia melaporkan **MariaDB 10.4.32**, bukan MySQL 8.0+, dan database tersebut belum menjalankan enam migration remediasi (`2026_12_19_000001`–`000006`). Validasi MySQL 8.0+ tetap menjadi blocker M12-03; jangan menjalankan migration pada database pengguna tanpa backup, persetujuan, dan verifikasi target.
- **Dependency Ekspor:** `composer.json`/`composer.lock` mencantumkan `dompdf/dompdf` v3.1.6, `phpoffice/phpspreadsheet` v5.13.0, dan `phpoffice/phpword` v1.4.0; audit Composer tidak melaporkan advisory pada instalasi terverifikasi.

---

## 12. Architecture Decision Records (ADR)

- **ADR-001:** Memilih **Laravel 12 + Vue 3 (Vite) terintegrasi** dibanding SPA terpisah untuk keamanan session cookie dan kesederhanaan deployment.
- **ADR-002:** Memilih **MySQL InnoDB** untuk menjamin integritas referensial 25 entitas dan dukungan transaksi.
- **ADR-003:** Memilih **Tailwind CSS** untuk konsistensi *design system* antara Public Website dan Internal Dashboard.
