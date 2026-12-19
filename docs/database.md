# DATABASE DESIGN DOCUMENT

**ORBIT — Organization Management & Monitoring System**  
**Versi:** 2.0 (Final — MySQL InnoDB & Laravel 12)  
**Status:** Finalized  
**Acuan:** `AGENTS.md`, `docs/requirement.md`, `docs/architecture.md`

---

## 1. Tujuan & Prinsip Perancangan

Database ORBIT menggunakan **MySQL 8.0+ dengan storage engine InnoDB** untuk menjamin integritas referensial (*foreign keys*), dukungan transaksi ACID, dan performa query.
Prinsip utama:
- Penamaan tabel dan kolom menggunakan `snake_case` sesuai konvensi Laravel Eloquent.
- Seluruh 25 entitas awal dipertahankan sesuai rancangan awal tanpa penghapusan sepihak, ditambah tabel `lpj_document_versions` untuk riwayat revisi dokumen LPJ (total 26 tabel domain).
- Pemisahan tegas antara data privat anggota (`members`) dan persetujuan publik (`member_publications`).
- Metadata dokumen (`lpj_documents`, `financial_attachments`, `reports`) disimpan di database, sedangkan file fisik disimpan di Laravel Storage.
- Tabel `audit_logs` bersifat *append-only* dari sisi aplikasi.

---

## 2. Daftar 26 Entitas & Struktur Relasi

| No | Nama Tabel | Fungsi Utama | Primary Key | Foreign Key Utama | Unique / Index Penting |
| :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | `roles` | Definisi peran admin (`ketua`, `sekretaris`) | `id` | - | `UNIQUE(name)` |
| 2 | `admins` | Akun admin terautentikasi (dikelola Sekretaris; Ketua hanya dapat menonaktifkan Sekretaris) | `id` | `role_id` -> `roles.id` | `UNIQUE(email)` |
| 3 | `organization_profiles` | Profil resmi organisasi (1 instalasi); menyimpan data terbit dan draft terpisah (`draft_payload`, `draft_logo_path`, `is_published`, `published_at`, `published_by`) | `id` | `updated_by` -> `admins.id`, `published_by` -> `admins.id` (nullable) | - |
| 4 | `divisions` | Data divisi organisasi | `id` | - | `UNIQUE(name)` |
| 5 | `positions` | Data jabatan organisasi | `id` | - | `UNIQUE(name)` |
| 6 | `members` | Biodata lengkap anggota (tanpa akun login) | `id` | `division_id` -> `divisions.id`, `position_id` -> `positions.id` | `UNIQUE(nim)`, `INDEX(generation)`, `INDEX(status)` |
| 7 | `member_publications` | Persetujuan & filter tampilan publik anggota | `id` | `member_id` -> `members.id` | `UNIQUE(member_id)`, `INDEX(is_published)` |
| 8 | `work_programs` | Program kerja organisasi; dilengkapi `objective`, `target`, dan `division_id` | `id` | `division_id` -> `divisions.id` (restrict), `created_by` -> `admins.id` | `INDEX(status)`, `INDEX(period_year)` |
| 9 | `tasks` | Tugas dalam program kerja (4 status) dengan metadata verifikasi `verified_at`/`verified_by` | `id` | `work_program_id` -> `work_programs.id` | `INDEX(status)` |
| 10 | `task_members` | Pivot tugas dan anggota penanggung jawab | `id` | `task_id` -> `tasks.id`, `member_id` -> `members.id` | `UNIQUE(task_id, member_id)` |
| 11 | `progress_adjustments` | Riwayat penyesuaian progres manual (nilai otomatis, nilai penyesuaian, alasan, admin, waktu) | `id` | `work_program_id` -> `work_programs.id`, `adjusted_by` -> `admins.id` | `INDEX(work_program_id)` |
| 12 | `activities` | Data kegiatan organisasi | `id` | `work_program_id` -> `work_programs.id` | `INDEX(status)` |
| 13 | `activity_schedules` | Jadwal pelaksanaan kegiatan | `id` | `activity_id` -> `activities.id` | `INDEX(start_datetime)` |
| 14 | `activity_responsibles` | Pivot kegiatan dan anggota penanggung jawab | `id` | `activity_id` -> `activities.id`, `member_id` -> `members.id` | `UNIQUE(activity_id, member_id)` |
| 15 | `lpj_documents` | Metadata, path file asli LPJ (PDF/DOCX), state machine dan revisi | `id` | `activity_id` -> `activities.id`, `uploaded_by` -> `admins.id`, `parent_document_id` -> `lpj_documents.id` (nullable), `reviewed_by`/`rejected_by` -> `admins.id` (nullable) | `INDEX(verification_status)` |
| 16 | `lpj_extractions` | Hasil ekstraksi terstruktur LPJ | `id` | `lpj_document_id` -> `lpj_documents.id`, `verified_by` -> `admins.id` | `UNIQUE(lpj_document_id)` |
| 17 | `lpj_committee_members` | Daftar panitia hasil ekstraksi LPJ | `id` | `lpj_extraction_id` -> `lpj_extractions.id` | `INDEX(lpj_extraction_id)` |
| 18 | `lpj_financial_items` | Rincian keuangan hasil ekstraksi LPJ (terpisah dari kas) | `id` | `lpj_extraction_id` -> `lpj_extractions.id` | `INDEX(lpj_extraction_id)` |
| 19 | `financial_categories` | Kategori pemasukan/pengeluaran | `id` | - | `UNIQUE(name, type)` |
| 20 | `financial_transactions` | Transaksi kas organisasi | `id` | `category_id` -> `financial_categories.id`, `activity_id` -> `activities.id` (nullable), `created_by` -> `admins.id` | `INDEX(type)`, `INDEX(transaction_date)` |
| 21 | `financial_attachments` | Lampiran bukti transaksi keuangan | `id` | `transaction_id` -> `financial_transactions.id` | `INDEX(transaction_id)` |
| 22 | `evaluations` | Evaluasi program kerja atau kegiatan | `id` | `work_program_id` -> `work_programs.id` (nullable), `activity_id` -> `activities.id` (nullable), `created_by` -> `admins.id` | - |
| 23 | `reports` | Arsip laporan organisasi dalam format `json` (default), `pdf`, `xlsx`, atau `docx` | `id` | `generated_by` -> `admins.id` | `INDEX(report_type)` |
| 24 | `public_contents` | Konten public website (`draft`/`published`) | `id` | `updated_by` -> `admins.id` | `UNIQUE(slug)`, `INDEX(status)` |
| 25 | `audit_logs` | Jejak aktivitas admin (*append-only* di aplikasi dan database) | `id` | `admin_id` -> `admins.id` | `INDEX(module, created_at)` |
| 26 | `lpj_document_versions` | Riwayat versi file dokumen LPJ (*append-only*); menyimpan path file asli per revisi | `id` | `lpj_document_id` -> `lpj_documents.id` (cascade), `uploaded_by` -> `admins.id` (restrict) | `UNIQUE(lpj_document_id, revision_number)` |

---

## 3. Nilai Status Konsisten (Enum / String Tervalidasi)

- **`tasks.status`:** `Belum Dikerjakan`, `Sedang Dikerjakan`, `Menunggu Verifikasi`, `Selesai`. Nilai `Selesai` hanya boleh ditetapkan melalui verifikasi Sekretaris (`verified_at`, `verified_by`).
- **`lpj_documents.verification_status`:** `uploaded`, `extracted`, `reviewed`, `verified`, `rejected` (state machine dengan revisi berantai melalui `parent_document_id` dan `lpj_document_versions`).
- **`financial_transactions.type` & `financial_categories.type`:** `income`, `expense`.
- **`public_contents.status`:** `draft`, `published`.
- **`reports.format`:** `json`, `pdf`, `xlsx`, `docx`.
- **`work_programs.status`:** `planned`, `ongoing`, `completed`, `cancelled`.

---

## 4. Aturan Integritas & Keamanan Database

1. **Cascade & Restrict:** Gunakan `onDelete('restrict')` pada relasi historis (`admins` -> `audit_logs`, `work_programs` -> `tasks`) agar data penting tidak terhapus tidak sengaja.
2. **Privasi Anggota:** Endpoint publik hanya boleh membaca `members` yang memiliki `member_publications.is_published = true`, berstatus `active` untuk direktori/foto, dan wajib mengecualikan kolom `nim`, `phone`, `email`, serta `full_bio`.
3. **Pemisahan Keuangan LPJ:** `lpj_financial_items` tidak memiliki *foreign key* langsung ke `financial_transactions` untuk mencegah pencatatan ganda otomatis.
4. **Audit Log:** Hanya operasi `INSERT` yang diizinkan. Model `AuditLog` menolak `update`/`delete` dengan `LogicException`, tidak ada endpoint tulis audit log, dan migration `2026_12_19_000006` menambahkan trigger database `BEFORE UPDATE`/`BEFORE DELETE` yang mengabort perubahan langsung pada `audit_logs` (SQLite `RAISE(ABORT, ...)`, MySQL/MariaDB `SIGNAL SQLSTATE '45000'`).
5. **Draft Profil Organisasi:** `organization_profiles` menyimpan data terbit pada kolom utama dan draft pada `draft_payload`/`draft_logo_path`. Draft tidak pernah diekspos ke endpoint publik; publish mempromosikan draft dan menghapus draft setelah sukses dalam transaksi.
6. **Media Privat:** Foto anggota (`members/photos/YYYY/MM/{uuid}.{ext}`) dan logo organisasi (`organization/logo/YYYY/MM/{uuid}.{ext}`) disimpan di disk privat `local`; URL publik hanya tersedia melalui endpoint publik yang memeriksa status publikasi dan keberadaan file.
7. **Lampiran & Arsip:** File LPJ, lampiran keuangan, dan arsip laporan disimpan di disk privat `local`; path file tidak boleh diekspos pada resource publik.

---

## 5. Perubahan Skema Remediasi Backend (Belum Dijalankan pada Database Pengguna)

Enam migration berikut telah dibuat dan teruji pada SQLite in-memory, tetapi **belum dijalankan** pada database development/pengguna sesuai instruksi (`.env` dan data pengguna tidak diubah):

| Migration | Perubahan |
| :--- | :--- |
| `2026_12_19_000001_add_fr19_fields_to_work_programs_table.php` | Menambah `objective`, `target`, dan `division_id` (FK restrict ke `divisions`) pada `work_programs`. |
| `2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php` | Menambah `parent_document_id`, `revision_number`, `rejection_reason`, `rejected_at`, `rejected_by`, `reviewed_at`, `reviewed_by` pada `lpj_documents`; memperluas status menjadi `uploaded`, `extracted`, `reviewed`, `verified`, `rejected`. |
| `2026_12_19_000003_create_lpj_document_versions_table.php` | Membuat `lpj_document_versions` (riwayat versi file LPJ append-only) dan mem-backfill versi awal dari `lpj_documents` yang sudah ada. |
| `2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table.php` | Menambah `draft_payload` (JSON), `draft_logo_path`, `is_published` (default false), `published_at`, `published_by`; mem-backfill seluruh profil lama sebagai `is_published=true` agar data publik lama tetap tampil. |
| `2026_12_19_000005_add_export_format_to_reports_table.php` | Menambah kolom `format` (default `json`) pada `reports`. |
| `2026_12_19_000006_add_audit_log_append_only_triggers.php` | Menambah trigger `BEFORE UPDATE` dan `BEFORE DELETE` pada `audit_logs` untuk SQLite dan MySQL/MariaDB; trigger dihapus pada `down()`. |

**Catatan status migrasi:** database development yang tersedia melaporkan MariaDB 10.4.32 (bukan target MySQL 8.0+) dan tetap berada pada 10 migration lama yang sudah `Ran`; enam migration di atas berstatus pending pada database tersebut. Validasi MySQL 8.0+ (termasuk trigger `SIGNAL` dan perubahan enum) tetap menjadi blocker M12-03 dan harus dijalankan setelah backup serta persetujuan pada environment target.
