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
| **Frontend** | Vue.js 3 + Vite | Vue 3 (Composition API) + Vite | Presentation Layer (Public Website & Internal Dashboard), reusable components, Pinia (jika diperlukan), Vue Router (jika diperlukan) |
| **UI Styling** | Tailwind CSS | Tailwind CSS v3/v4 (kompatibel Vite) | Design tokens, layout responsif, komponen UI konsisten |
| **Database** | MySQL (InnoDB) | MySQL 8.0+ (InnoDB) | Penyimpanan relasional, foreign key, transaksi ACID |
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
- **Routes (`routes/web.php`, `routes/api.php`):** Memisahkan rute publik, rute autentikasi admin, dan rute internal dashboard.
- **Middleware:** `auth` (memastikan admin login), `role:sekretaris` / `role:ketua` (pembatasan peran).
- **Form Requests (`app/Http/Requests`):** Validasi input ketat di sisi server (termasuk validasi file PDF/DOCX dan ukuran maksimum).
- **Controllers (`app/Http/Controllers`):** Tipis (*thin controllers*), hanya menerima request, memanggil Service, dan mengembalikan response JSON/View.
- **Service Layer (`app/Services`):** Menampung seluruh logika bisnis (perhitungan progres otomatis & penyesuaian manual, alur ekstraksi & verifikasi LPJ, perhitungan saldo keuangan, pencatatan audit log).
- **Policies (`app/Policies`):** Menegakkan otorisasi `Ketua` (*view-only*) vs `Sekretaris` (*create/update/delete*).
- **Models (`app/Models`):** Eloquent ORM dengan relasi eksplisit dan `$fillable`/`$guarded` yang ketat.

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

- **Autentikasi:** Menggunakan sistem autentikasi bawaan Laravel berbasis **Session Cookie** (`web` guard). Tidak ada fitur registrasi publik.
- **Aktor & Peran:**
  - `Pengunjung`: Tanpa login, hanya akses rute publik.
  - `Ketua`: Login Admin, hanya akses `GET` / *read-only* pada seluruh modul internal.
  - `Sekretaris`: Login Admin, akses penuh operasional (CRUD anggota, proker, tugas, jadwal, progres, LPJ, keuangan, evaluasi, laporan, konten publik).

---

## 9. File Storage & LPJ Document Processing Architecture

- **File Storage:** Menggunakan Laravel Storage (`storage/app/private` untuk dokumen LPJ, lampiran keuangan, dan arsip laporan; `storage/app/public` hanya untuk aset publik seperti foto profil anggota yang disetujui publik).
- **LPJ Processing:**
  1. Sekretaris mengunggah PDF/DOCX → validasi MIME & ukuran → file asli disimpan permanen.
  2. Service ekstraksi (parser PDF/DOCX) mengekstrak data ke `lpj_extractions`, `lpj_committee_members`, dan `lpj_financial_items` dengan status `pending_verification`.
  3. Sekretaris meninjau, mengoreksi, dan mengonfirmasi verifikasi.
  4. **Aturan Ketat:** Ekstraksi LPJ tidak otomatis membuat record di `financial_transactions`.

---

## 10. Audit Logging & Security Architecture

- **Audit Log:** Service `AuditLogService` mencatat `admin_id`, `role`, `action`, `module`, `target_id`, `old_values`, `new_values`, dan `created_at` ke tabel `audit_logs`.
- **Append-Only:** Tidak ada endpoint/UI untuk `UPDATE` atau `DELETE` pada `audit_logs`.
- **Keamanan:** Password di-hash menggunakan `bcrypt`/`argon2id` (`Hash::make`), proteksi CSRF aktif, validasi file ketat, dan data sensitif anggota (`nim`, `phone`, `full_bio`) difilter di backend sebelum dikirim ke endpoint publik.

---

## 11. Deployment & Environment Configuration

- **Environment:** `.env` menyimpan konfigurasi `APP_ENV`, `DB_CONNECTION=mysql`, `DB_HOST`, `DB_DATABASE`, `SESSION_DRIVER=database` (atau `file`), dan `FILESYSTEM_DISK=local`.
- **Deployment:** Aplikasi Laravel + asset hasil build `npm run build` (Vite) dijalankan pada web server (Nginx/Apache + PHP-FPM) dengan MySQL 8.0+.

---

## 12. Architecture Decision Records (ADR)

- **ADR-001:** Memilih **Laravel 12 + Vue 3 (Vite) terintegrasi** dibanding SPA terpisah untuk keamanan session cookie dan kesederhanaan deployment.
- **ADR-002:** Memilih **MySQL InnoDB** untuk menjamin integritas referensial 25 entitas dan dukungan transaksi.
- **ADR-003:** Memilih **Tailwind CSS** untuk konsistensi *design system* antara Public Website dan Internal Dashboard.
