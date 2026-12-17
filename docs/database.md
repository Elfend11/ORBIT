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
- Seluruh 25 entitas dipertahankan sesuai rancangan awal tanpa penghapusan sepihak.
- Pemisahan tegas antara data privat anggota (`members`) dan persetujuan publik (`member_publications`).
- Metadata dokumen (`lpj_documents`, `financial_attachments`, `reports`) disimpan di database, sedangkan file fisik disimpan di Laravel Storage.
- Tabel `audit_logs` bersifat *append-only* dari sisi aplikasi.

---

## 2. Daftar 25 Entitas & Struktur Relasi

| No | Nama Tabel | Fungsi Utama | Primary Key | Foreign Key Utama | Unique / Index Penting |
| :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | `roles` | Definisi peran admin (`ketua`, `sekretaris`) | `id` | - | `UNIQUE(name)` |
| 2 | `admins` | Akun admin terautentikasi | `id` | `role_id` -> `roles.id` | `UNIQUE(email)` |
| 3 | `organization_profiles` | Profil resmi organisasi (1 instalasi) | `id` | `updated_by` -> `admins.id` | - |
| 4 | `divisions` | Data divisi organisasi | `id` | - | `UNIQUE(name)` |
| 5 | `positions` | Data jabatan organisasi | `id` | - | `UNIQUE(name)` |
| 6 | `members` | Biodata lengkap anggota (tanpa akun login) | `id` | `division_id` -> `divisions.id`, `position_id` -> `positions.id` | `UNIQUE(nim)`, `INDEX(generation)`, `INDEX(status)` |
| 7 | `member_publications` | Persetujuan & filter tampilan publik anggota | `id` | `member_id` -> `members.id` | `UNIQUE(member_id)`, `INDEX(is_published)` |
| 8 | `work_programs` | Program kerja organisasi | `id` | `created_by` -> `admins.id` | `INDEX(status)`, `INDEX(period_year)` |
| 9 | `tasks` | Tugas dalam program kerja (4 status) | `id` | `work_program_id` -> `work_programs.id` | `INDEX(status)` |
| 10 | `task_members` | Pivot tugas dan anggota penanggung jawab | `id` | `task_id` -> `tasks.id`, `member_id` -> `members.id` | `UNIQUE(task_id, member_id)` |
| 11 | `progress_adjustments` | Riwayat penyesuaian progres manual | `id` | `work_program_id` -> `work_programs.id`, `adjusted_by` -> `admins.id` | `INDEX(work_program_id)` |
| 12 | `activities` | Data kegiatan organisasi | `id` | `work_program_id` -> `work_programs.id` | `INDEX(status)` |
| 13 | `activity_schedules` | Jadwal pelaksanaan kegiatan | `id` | `activity_id` -> `activities.id` | `INDEX(start_datetime)` |
| 14 | `activity_responsibles` | Pivot kegiatan dan anggota penanggung jawab | `id` | `activity_id` -> `activities.id`, `member_id` -> `members.id` | `UNIQUE(activity_id, member_id)` |
| 15 | `lpj_documents` | Metadata & path file asli LPJ (PDF/DOCX) | `id` | `activity_id` -> `activities.id`, `uploaded_by` -> `admins.id` | `INDEX(verification_status)` |
| 16 | `lpj_extractions` | Hasil ekstraksi terstruktur LPJ | `id` | `lpj_document_id` -> `lpj_documents.id`, `verified_by` -> `admins.id` | `UNIQUE(lpj_document_id)` |
| 17 | `lpj_committee_members` | Daftar panitia hasil ekstraksi LPJ | `id` | `lpj_extraction_id` -> `lpj_extractions.id` | `INDEX(lpj_extraction_id)` |
| 18 | `lpj_financial_items` | Rincian keuangan hasil ekstraksi LPJ (terpisah dari kas) | `id` | `lpj_extraction_id` -> `lpj_extractions.id` | `INDEX(lpj_extraction_id)` |
| 19 | `financial_categories` | Kategori pemasukan/pengeluaran | `id` | - | `UNIQUE(name, type)` |
| 20 | `financial_transactions` | Transaksi kas organisasi | `id` | `category_id` -> `financial_categories.id`, `activity_id` -> `activities.id` (nullable), `created_by` -> `admins.id` | `INDEX(type)`, `INDEX(transaction_date)` |
| 21 | `financial_attachments` | Lampiran bukti transaksi keuangan | `id` | `transaction_id` -> `financial_transactions.id` | `INDEX(transaction_id)` |
| 22 | `evaluations` | Evaluasi program kerja atau kegiatan | `id` | `work_program_id` -> `work_programs.id` (nullable), `activity_id` -> `activities.id` (nullable), `created_by` -> `admins.id` | - |
| 23 | `reports` | Arsip laporan organisasi | `id` | `generated_by` -> `admins.id` | `INDEX(report_type)` |
| 24 | `public_contents` | Konten public website (`draft`/`published`) | `id` | `updated_by` -> `admins.id` | `UNIQUE(slug)`, `INDEX(status)` |
| 25 | `audit_logs` | Jejak aktivitas admin (*append-only*) | `id` | `admin_id` -> `admins.id` | `INDEX(module, created_at)` |

---

## 3. Nilai Status Konsisten (Enum / String Tervalidasi)

- **`tasks.status`:** `Belum Dikerjakan`, `Sedang Dikerjakan`, `Menunggu Verifikasi`, `Selesai`.
- **`lpj_documents.verification_status`:** `uploaded`, `extracted`, `verified`, `rejected`.
- **`financial_transactions.type` & `financial_categories.type`:** `income`, `expense`.
- **`public_contents.status`:** `draft`, `published`.

---

## 4. Aturan Integritas & Keamanan Database

1. **Cascade & Restrict:** Gunakan `onDelete('restrict')` pada relasi historis (`admins` -> `audit_logs`, `work_programs` -> `tasks`) agar data penting tidak terhapus tidak sengaja.
2. **Privasi Anggota:** Endpoint publik hanya boleh membaca `members` yang memiliki `member_publications.is_published = true` dan wajib mengecualikan kolom `nim`, `phone`, serta `full_bio`.
3. **Pemisahan Keuangan LPJ:** `lpj_financial_items` tidak memiliki *foreign key* langsung ke `financial_transactions` untuk mencegah pencatatan ganda otomatis.
4. **Audit Log:** Hanya operasi `INSERT` yang diizinkan di level aplikasi pada tabel `audit_logs`.
