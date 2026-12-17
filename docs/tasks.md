# IMPLEMENTATION ROADMAP & TASKS

**ORBIT — Organization Management & Monitoring System**  
**Versi:** 1.0 (Final)  
**Status:** Ready for Implementation  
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
| M8-01 | Upload & Penyimpanan LPJ | Upload PDF/DOCX ke disk `private` dan simpan metadata ke `lpj_documents` | High | M6-03 | File non-PDF/DOCX ditolak; file asli aman | Not Started |
| M8-02 | Ekstraksi, Review & Verifikasi LPJ | Ekstraksi ke `lpj_extractions`, form koreksi Sekretaris, dan konfirmasi verifikasi | High | M8-01 | Tidak otomatis membuat transaksi keuangan | Not Started |

## Milestone 9 — Financial Management

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M9-01 | Kategori, Transaksi & Saldo | CRUD kategori, pemasukan/pengeluaran, lampiran, dan hitung saldo | High | M5-01 | Saldo = Total Pemasukan - Total Pengeluaran | Not Started |

## Milestone 10 — Evaluation & Reporting

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M10-01 | Manajemen Evaluasi | CRUD evaluasi (hasil, kendala, solusi, rekomendasi) | Medium | M6-03 | Evaluasi terhubung ke proker/kegiatan | Not Started |
| M10-02 | Pembuatan & Arsip Laporan | Generate, arsip, dan unduh laporan oleh Sekretaris/Ketua | Medium | M9-01, M10-01 | Ketua bisa lihat & unduh; Sekretaris kelola | Not Started |

## Milestone 11 — Audit Log & Public Content

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M11-01 | Audit Log Append-Only | `AuditLogService` mencatat aksi penting; halaman lihat audit log | Critical | M3-02 | Tidak ada endpoint/UI untuk edit/hapus audit log | Not Started |
| M11-02 | Pengelolaan Konten Publik | CRUD konten publik (`draft`/`published`) oleh Sekretaris | Medium | M4-01, M5-01 | Hanya konten `published` tampil di publik | Not Started |

## Milestone 12 — Testing & Finalization

| ID | Nama Task | Deskripsi | Prioritas | Dependencies | Acceptance Criteria | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| M12-01 | Unit & Feature Testing | Uji service layer, endpoint CRUD, perhitungan progres, dan saldo | Critical | M11-01, M11-02 | Seluruh test PHPUnit/Pest lulus | Not Started |
| M12-02 | Authorization & Security Testing | Uji RBAC (`Ketua` 403 pada write), privasi publik, upload file, & audit log | Critical | M12-01 | Tidak ada kebocoran akses atau data sensitif | Not Started |
| M12-03 | Dokumentasi & Persiapan Deployment | Finalisasi `README.md` dan checklist deployment | Medium | M12-02 | Aplikasi siap dijalankan di environment target | Not Started |

---

## Traceability Matrix (Dokumentasi -> Implementasi)

| Kebutuhan (`requirement.md`) | Arsitektur (`architecture.md`) | Database (`database.md`) | Desain (`design.md`) | Tasks (`tasks.md`) |
| :--- | :--- | :--- | :--- | :--- |
| Public Website | Public Environment | `organization_profiles`, `members`, `member_publications`, `public_contents` | Public Website Layout | M4-01, M4-02, M11-02 |
| Auth & RBAC | Session Cookie + Policies | `roles`, `admins` | Topbar & Role Badge | M3-01, M3-02 |
| Anggota, Proker, Tugas, Jadwal | Service Layer + Eloquent | `divisions`, `positions`, `members`, `work_programs`, `tasks`, `activities` | Tables, Forms, Badges | M6-01, M6-02, M6-03 |
| Monitoring Progres | `ProgressService` | `tasks`, `progress_adjustments` | Progress Bar & Modal | M7-01, M7-02 |
| LPJ & Ekstraksi | Private Storage + Parser | `lpj_documents`, `lpj_extractions`, `lpj_committee_members`, `lpj_financial_items` | Dropzone & Review UI | M8-01, M8-02 |
| Keuangan | `FinanceService` | `financial_categories`, `financial_transactions`, `financial_attachments` | Finance Cards & Table | M9-01 |
| Evaluasi & Laporan | `ReportService` | `evaluations`, `reports` | Report Table & Export | M10-01, M10-02 |
| Audit Log | `AuditLogService` (Append-only) | `audit_logs` | Audit Table | M11-01 |
