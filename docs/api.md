# API DOCUMENTATION

**ORBIT — Organization Management & Monitoring System**  
**Status:** Backend implementation reference (remediasi REM-05 s.d. REM-12 dan Phase 3 F-01/F-02/F-07)
**Acuan:** `routes/web.php`, `docs/requirement.md`, `docs/database.md`, `docs/architecture.md`, `docs/rules.md`

Dokumen ini merangkum kontrak HTTP backend ORBIT. Seluruh response menggunakan JSON kecuali endpoint unduhan file. Tanggal/waktu dikirim dalam format ISO-8601.

---

## 1. Konvensi Umum

- **Base URL:** mengikuti `APP_URL` (contoh lokal `http://127.0.0.1:8000`).
- **Autentikasi internal:** session cookie Laravel (`web` guard, model `Admin`). Tidak ada registrasi publik dan tidak ada akun anggota.
- **Peran internal:**
  - `ketua`: baca (`GET`) seluruh data internal dan boleh menonaktifkan akun `sekretaris`.
  - `sekretaris`: baca/tulis data operasional dan mengelola akun admin lain (kecuali menonaktifkan/mengaktifkan diri sendiri).
- **Status error umum:**
  - `401 Unauthorized`: belum login, atau admin nonaktif mengakses endpoint internal.
  - `403 Forbidden`: terautentikasi tetapi peran/policy tidak mengizinkan aksi.
  - `404 Not Found`: resource tidak ada atau data publik tidak memenuhi syarat publikasi.
  - `422 Unprocessable Entity`: validasi Form Request gagal (`errors`), aturan bisnis service ditolak (`message`), atau kegagalan penyimpanan file upload (pesan generik; data database tidak berubah).
  - `500 Internal Server Error`: kegagalan tak terduga; endpoint tertentu mengembalikan pesan generik tanpa detail internal (termasuk kegagalan generate laporan).
- **Audit log:** aksi penting mencatat `admin_id`, `role_name`, `action`, `module`, `target_id`, `old_values`, `new_values`, `created_at` pada `audit_logs` (append-only; tidak ada endpoint tulis audit log). Lihat batasan append-only pada bagian 4.11.
- **Privasi anggota:** response publik tidak pernah memuat `nim`, `phone`, `email`, `full_bio`, `photo_path`, atau `logo_path`.
- **Path file privat:** disimpan di disk `local`; akses hanya melalui endpoint unduh terautentikasi atau endpoint media publik yang dibatasi aturan publikasi.
- **Pagination:** endpoint daftar mengembalikan struktur paginator Laravel (`data`, `current_page`, `per_page`, `total`, dll.) atau resource collection dengan `data` dan `meta`/`links` untuk endpoint publik tertentu.

---

## 2. Endpoint Publik (Tanpa Autentikasi)

| Method | Path | Deskripsi |
| :--- | :--- | :--- |
| `GET` | `/` | Health/status aplikasi: `{"app":"ORBIT","status":"ok"}` |
| `GET` | `/public/organization` | Profil organisasi yang **published**, daftar divisi, dan daftar jabatan |
| `GET` | `/public/organization/logo` | File logo organisasi hanya jika profil published memiliki `logo_path` dan file ada; selain itu `404` |
| `GET` | `/public/members` | Direktori anggota publik (`status=active` dan `member_publications.is_published=true`) |
| `GET` | `/public/members/statistics` | Statistik anggota `active` yang telah dipublikasikan per angkatan |
| `GET` | `/public/members/{member}/photo` | Foto anggota hanya jika anggota aktif, publikasi `is_published=true`, dan file ada; selain itu `404` |
| `GET` | `/public/activities` | Daftar kegiatan dengan `is_public=true` |
| `GET` | `/public/contents` | Daftar konten publik berstatus `published` |
| `GET` | `/public/contents/{slug}` | Detail konten publik berstatus `published`; draft/tidak ada → `404` |

### 2.1 `GET /public/organization`

Response `200`:

```json
{
  "profile": {
    "name": "ORBIT",
    "tagline": "Organize. Collaborate. Monitor.",
    "description": "...",
    "vision": "...",
    "mission": "...",
    "logo_url": "/public/organization/logo",
    "email": "...",
    "phone": "...",
    "address": "..."
  },
  "divisions": [{"id": 1, "name": "...", "description": "..."}],
  "positions": [{"id": 1, "name": "...", "level": 1, "description": "..."}]
}
```

- `profile` bernilai `null` jika belum ada profil `is_published=true`.
- `draft_payload` dan `draft_logo_path` tidak pernah dikirim pada endpoint publik.
- `logo_url` bernilai `null` jika profil belum memiliki `logo_path`.

### 2.2 `GET /public/members`

Query opsional: `generation` (integer 1990–2100), `division_id` (integer, exists), `per_page` (1–50, default 15).

Hanya anggota `active` dengan publikasi `is_published=true`. Field publik per item: `id`, `full_name`, `photo_url`, `generation`, `division`, `position`, `public_bio`.

- `photo_url` berupa URL relatif `/public/members/{id}/photo` jika `photo_path` terisi; `null` jika tidak.
- Tidak ada field `nim`, `email`, `phone`, `full_bio`, atau `photo_path`.

### 2.3 `GET /public/members/statistics`

Response `200`: `total_active_members` dan `by_generation` (`generation`, `total`). Hanya anggota berstatus `active` dengan `member_publications.is_published = true` yang dihitung; anggota tanpa baris publikasi atau dengan `is_published = false` tidak dihitung.

---

## 3. Autentikasi

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `POST` | `/auth/login` | Publik | Login admin (`email`, `password`); rate-limited setelah kegagalan berulang |
| `POST` | `/auth/logout` | Admin terautentikasi | Logout dan invalidasi session |

- Login berhasil meregenerasi session, memperbarui `last_login_at`, dan mencatat audit `login` modul `auth`.
- Kredensial salah, admin nonaktif, atau rate limit menghasilkan `422` dengan error validasi `email`.
- Logout mencatat audit `logout` modul `auth` dan menginvalidasi session.

---

## 4. Endpoint Internal

Semua endpoint di bawah prefix `/internal` memerlukan session admin aktif dengan peran `ketua` atau `sekretaris`. Rute tulis berada pada middleware `role:sekretaris`; otorisasi resource tetap ditegakkan oleh Policy melalui `$this->authorize(...)`.

### 4.1 Akun & Dashboard

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/me` | Ketua, Sekretaris | Data admin aktif (`id`, `name`, `email`, `role`) |
| `GET` | `/internal/dashboard/summary` | Ketua, Sekretaris | Ringkasan monitoring dashboard |
| `GET` | `/internal/admins` | Ketua, Sekretaris | Daftar akun admin |
| `GET` | `/internal/admins/{admin}` | Ketua, Sekretaris | Detail akun admin |
| `POST` | `/internal/admins` | Sekretaris | Membuat akun admin |
| `PUT` | `/internal/admins/{admin}` | Sekretaris | Mengubah nama/email/password/peran admin |
| `POST` | `/internal/admins/{admin}/deactivate` | Sekretaris (admin lain); Ketua (khusus target Sekretaris) | Menonaktifkan akun admin |
| `POST` | `/internal/admins/{admin}/activate` | Sekretaris (admin lain) | Mengaktifkan kembali akun admin |

**Manajemen akun admin:**

- `GET /internal/admins` mendukung filter `role` (`ketua|sekretaris`), `is_active` (boolean), `search` (nama/email), `per_page` (1–100, default 15).
- `POST /internal/admins` payload: `name` (required, max 150), `email` (required, email unik), `password` (required, min 8), `role` (`ketua|sekretaris`), `is_active` (opsional boolean, default true).
- `PUT /internal/admins/{admin}` payload opsional: `name`, `email` (unik kecuali diri sendiri), `password` (min 8 bila diisi), `role`. `is_active` tidak diubah melalui endpoint ini.
- Password selalu di-hash; response tidak pernah memuat field `password`. Audit `create`/`update` tidak memuat password; update password hanya menandai `password_changed: true`.
- Menonaktifkan diri sendiri ditolak (`403`). Menonaktifkan akun yang sudah nonaktif atau mengaktifkan akun yang sudah aktif menghasilkan `422`.
- Audit actions: `create`, `update`, `deactivate`, `activate` pada modul `admins`.

### 4.2 Divisi, Jabatan, dan Anggota

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/divisions` | Ketua, Sekretaris | Daftar divisi |
| `POST` | `/internal/divisions` | Sekretaris | Membuat divisi |
| `PUT` | `/internal/divisions/{division}` | Sekretaris | Mengubah divisi |
| `DELETE` | `/internal/divisions/{division}` | Sekretaris | Menghapus divisi (ditolak `422` bila masih dipakai; melibatkan cek terkunci dalam transaksi dan pemetaan pelanggaran FK) |
| `GET` | `/internal/positions` | Ketua, Sekretaris | Daftar jabatan |
| `POST` | `/internal/positions` | Sekretaris | Membuat jabatan |
| `PUT` | `/internal/positions/{position}` | Sekretaris | Mengubah jabatan |
| `DELETE` | `/internal/positions/{position}` | Sekretaris | Menghapus jabatan (ditolak `422` bila masih dipakai) |
| `GET` | `/internal/members` | Ketua, Sekretaris | Daftar anggota internal (termasuk data privat) |
| `GET` | `/internal/members/{member}` | Ketua, Sekretaris | Detail anggota |
| `POST` | `/internal/members` | Sekretaris | Membuat anggota + `member_publications` |
| `PUT` | `/internal/members/{member}` | Sekretaris | Mengubah anggota dan/atau status publikasi |
| `POST` | `/internal/members/{member}/photo` | Sekretaris | Upload/ganti foto anggota (`multipart/form-data`, field `photo`) |
| `DELETE` | `/internal/members/{member}` | Sekretaris | Menghapus anggota (ditolak `422` bila masih punya tugas/kegiatan) |

- Anggota tidak memiliki akun/login. Field anggota mencakup `nim`, `full_name`, `email`, `phone`, `generation`, `division_id`, `position_id`, `full_bio`, `status` (`active|inactive|alumni`), `is_published`, `public_bio`, dan `photo_path` (internal).
- Upload foto: format JPG/JPEG/PNG/WebP, gambar tervalidasi (`image`), maksimal 2 MB (2048 KB). File disimpan sebagai `members/photos/YYYY/MM/{uuid}.{ext}` di disk privat. Kegagalan penyimpanan file mengembalikan `422` dengan pesan generik; foto lama dan metadata tetap utuh. Bila transaksi database gagal setelah file baru tersimpan, file baru dihapus. Foto lama dihapus setelah penggantian berhasil. Audit: `upload_photo` modul `members`.
- Foto publik hanya tersedia melalui `GET /public/members/{member}/photo` sesuai aturan publikasi.

### 4.3 Profil Organisasi (Draft & Publish)

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/organization-profile` | Ketua, Sekretaris | Melihat profil internal termasuk `draft_payload` |
| `PUT` | `/internal/organization-profile` | Sekretaris | Menyimpan draft profil (tidak mengubah data terbit) |
| `POST` | `/internal/organization-profile/logo` | Sekretaris | Upload/ganti logo ke draft (`multipart/form-data`, field `logo`) |
| `POST` | `/internal/organization-profile/publish` | Sekretaris | Menerbitkan draft profil + logo draft |

- Payload draft (`OrganizationProfileRequest`): `name` (required, max 200), `tagline` (max 255), `description`, `vision`, `mission`, `email` (email, max 150), `phone` (max 50), `address`.
- `draft_payload` dan `draft_logo_path` hanya untuk internal; keduanya tidak pernah muncul pada endpoint publik. Draft tidak mengubah kolom profil terbit sampai `publish` berhasil.
- Upload logo: format JPG/JPEG/PNG/WebP, gambar tervalidasi, maksimal 2 MB; disimpan sebagai `organization/logo/YYYY/MM/{uuid}.{ext}`. Logo draft membutuhkan profil yang sudah tersimpan; jika belum ada → `422`. Kegagalan penyimpanan file mengembalikan `422`; logo draft lama dan metadata tetap utuh.
- `publish` memerlukan `draft_payload` valid dengan `name` terisi; jika tidak → `422`. Publish dalam transaksi: menyalin field draft ke kolom terbit, mengisi `is_published=true`, `published_at`, `published_by`, mempromosikan `draft_logo_path` menjadi `logo_path`, mengosongkan draft, dan mencatat audit `publish`. Logo terbit lama dihapus dengan aman setelah transaksi sukses.
- Audit actions: `save_draft`, `upload_logo`, `publish` pada modul `organization_profiles`.
- `publish` gagal tidak mengubah data terbit yang sudah ada.

### 4.4 Program Kerja, Tugas, dan Monitoring Progres

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/work-programs` | Ketua, Sekretaris | Daftar program kerja |
| `GET` | `/internal/work-programs/{workProgram}` | Ketua, Sekretaris | Detail program kerja + tugas + penyesuaian |
| `POST` | `/internal/work-programs` | Sekretaris | Membuat program kerja |
| `PUT` | `/internal/work-programs/{workProgram}` | Sekretaris | Mengubah program kerja |
| `DELETE` | `/internal/work-programs/{workProgram}` | Sekretaris | Menghapus program kerja (ditolak `422` bila masih punya relasi) |
| `POST` | `/internal/work-programs/{workProgram}/adjust-progress` | Sekretaris | Penyesuaian progres manual dengan alasan wajib |
| `POST` | `/internal/work-programs/{workProgram}/tasks` | Sekretaris | Membuat tugas pada program kerja |
| `PUT` | `/internal/tasks/{task}` | Sekretaris | Mengubah tugas |
| `POST` | `/internal/tasks/{task}/verify` | Sekretaris | Memverifikasi tugas |
| `POST` | `/internal/tasks/{task}/reject` | Sekretaris | Menolak tugas dengan alasan wajib dan mengembalikan status ke `Sedang Dikerjakan` |
| `DELETE` | `/internal/tasks/{task}` | Sekretaris | Menghapus tugas |

**Program kerja:**

- Payload wajib saat membuat: `title` (max 200), `division_id` (required, exists), `period_year` (required, 2000–2100). Opsional: `description`, `objective`, `target`, `start_date`, `end_date` (≥ `start_date`), `status` (`planned|ongoing|completed|cancelled`).
- Update menggunakan aturan `sometimes`.
- **Kompatibilitas data legacy:** program kerja lama dapat memiliki `division_id = null` (kolom nullable sampai backfill manual). Data tersebut tetap dapat dibaca dengan `division: null`; sistem tidak mengarang divisi. Pembuatan program kerja baru tetap mewajibkan `division_id`, dan update dapat mengisi `division_id` untuk melengkapi data legacy.
- Progres otomatis dihitung `(tugas Selesai / total tugas) × 100%`. Penyesuaian manual membutuhkan `adjusted_progress_value` (0–100) dan `reason` (min 5 karakter); `progress_adjustments` menyimpan nilai otomatis, nilai penyesuaian, alasan, admin, dan timestamp; `auto_progress` tetap tersimpan dan tidak ditimpa diam-diam.

**Tugas & verifikasi:**

- Status sah: `Belum Dikerjakan`, `Sedang Dikerjakan`, `Menunggu Verifikasi`, `Selesai`.
- Membuat/mengubah tugas tidak boleh langsung menetapkan `Selesai` (validasi `422` pada `status`).
- `POST /internal/tasks/{task}/verify` hanya berlaku bila status saat ini `Menunggu Verifikasi`; selain itu `422` dengan pesan `Tugas hanya dapat diverifikasi dari status Menunggu Verifikasi.`
- Verifikasi sukses (dalam transaksi): status menjadi `Selesai`, mengisi `verified_at` dan `verified_by`, menghitung ulang progres, dan mencatat audit action `verify` modul `tasks`. Mengubah status menjauh dari `Selesai` menghapus metadata verifikasi (`verified_at`, `verified_by`).
- `POST /internal/tasks/{task}/reject` hanya untuk Sekretaris (route `role:sekretaris`, Policy `update`, `401`/`403` untuk guest/Ketua). Payload wajib: `reason` (string, wajib, maks 1000 karakter; spasi saja ditolak `422` dengan pesan `Alasan penolakan wajib diisi.`). Hanya berlaku dari status `Menunggu Verifikasi`; status lain termasuk `Selesai` ditolak `422` dengan pesan `Tugas hanya dapat ditolak dari status Menunggu Verifikasi.`
- Penolakan sukses (dalam transaksi, baris tugas dikunci `lockForUpdate()`): status kembali ke `Sedang Dikerjakan`, `verified_at`/`verified_by` dikosongkan, progres program kerja dihitung ulang, dan audit action `reject` modul `tasks` mencatat nilai tugas sebelum/sesudah beserta `rejection_reason`, admin, dan timestamp. Response `200`: `message` = `Tugas berhasil ditolak dan dikembalikan ke status Sedang Dikerjakan.` dan `data` = tugas terbaru beserta `members` dan `verifier`. Tugas yang ditolak dapat diperbaiki dan diajukan kembali ke `Menunggu Verifikasi`; status `Selesai` tetap hanya melalui verifikasi. Riwayat penolakan bersifat append-only melalui `audit_logs` (tanpa perubahan skema `tasks`).

### 4.5 Kegiatan

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/activities` | Ketua, Sekretaris | Daftar kegiatan |
| `GET` | `/internal/activities/{activity}` | Ketua, Sekretaris | Detail kegiatan |
| `POST` | `/internal/activities` | Sekretaris | Membuat kegiatan + jadwal + penanggung jawab |
| `PUT` | `/internal/activities/{activity}` | Sekretaris | Mengubah kegiatan + jadwal + penanggung jawab |
| `DELETE` | `/internal/activities/{activity}` | Sekretaris | Menghapus kegiatan (ditolak `422` bila masih punya evaluasi) |

Payload mencakup `title`, `work_program_id` (opsional), `description`, `location`, `status`, `is_public`, `schedules` (`start_datetime`, `end_datetime`, `location`), dan `responsible_ids`.

### 4.6 LPJ, Ekstraksi, dan Revisi

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/lpj-documents` | Ketua, Sekretaris | Daftar LPJ; filter `activity_id`, `status` (`uploaded|extracted|reviewed|verified|rejected`), `per_page` |
| `GET` | `/internal/lpj-documents/{lpjDocument}` | Ketua, Sekretaris | Detail LPJ + hasil ekstraksi |
| `GET` | `/internal/lpj-documents/{lpjDocument}/download` | Ketua, Sekretaris | Unduh file dokumen asli (nama file disanitasi) |
| `POST` | `/internal/lpj-documents` | Sekretaris | Upload LPJ (`activity_id`, file `document` PDF/DOCX, maks 10 MB) |
| `POST` | `/internal/lpj-documents/{lpjDocument}/extract` | Sekretaris | Jalankan ekstraksi; status → `extracted` |
| `PUT` | `/internal/lpj-documents/{lpjDocument}/extraction` | Sekretaris | Koreksi hasil ekstraksi (status → `reviewed`) |
| `POST` | `/internal/lpj-documents/{lpjDocument}/verify` | Sekretaris | Verifikasi hasil yang sudah direview (status → `verified`) |
| `POST` | `/internal/lpj-documents/{lpjDocument}/reject` | Sekretaris | Tolak dengan `reason` wajib |
| `POST` | `/internal/lpj-documents/{lpjDocument}/reupload` | Sekretaris | Upload ulang dokumen pada LPJ |
| `POST` | `/internal/lpj-documents/{lpjDocument}/revise` | Sekretaris | Buat revisi LPJ baru (`parent_document_id`, `revision_number`) |

- File asli PDF/DOCX disimpan di disk privat dan setiap versi file asli tercatat pada `lpj_document_versions` (append-only).
- **Format yang didukung hanya PDF dan DOCX yang dapat diproses ekstraksi** (`App\Support\LpjFileFormat`): PDF wajib ekstensi `pdf` + MIME `application/pdf`; DOCX wajib ekstensi `docx` + MIME `application/vnd.openxmlformats-officedocument.wordprocessingml.document`. Ukuran maksimal 10 MB (`max:10240` KB). Ekstensi dan tipe MIME wajib konsisten; ketidaksesuaian, format lain termasuk `.doc`/`application/msword`, file rusak/palsu, atau ukuran berlebih ditolak `422` tanpa menyimpan file/metadata. Tidak ada format yang hanya didukung untuk penyimpanan tanpa ekstraksi; aturan yang sama berlaku pada upload, reupload, dan revise.
- Kegagalan penyimpanan file pada upload, reupload, atau revisi mengembalikan `422` dengan pesan generik; metadata/versi lama tidak berubah.
- LPJ `verified` immutable; koreksi dilakukan melalui revisi dokumen baru yang tertaut ke dokumen lama. Database menolak `UPDATE`/`DELETE` langsung pada LPJ `verified` dan seluruh baris `lpj_document_versions` melalui trigger.
- Ekstraksi bersifat otomatis dan tidak dijamin akurat; review/koreksi dan konfirmasi Sekretaris wajib sebelum verifikasi. Ekstraksi LPJ tidak membuat transaksi keuangan otomatis.
- Transisi status: `extract` hanya dari `uploaded` atau `extracted` (menghasilkan status `extracted`); koreksi hasil hanya dari `extracted` atau `reviewed` (menjadi `reviewed`); `verify` hanya dari `reviewed` (menjadi `verified`); `reject` dengan `reason` wajib hanya untuk dokumen belum `verified`/`rejected` (menjadi `rejected`); `reupload` hanya dari `rejected` (reset ke `uploaded`, menghapus ekstraksi/anak lama agar tidak ada hasil basi, menambah revisi, mempertahankan riwayat versi/file); `revise` hanya dari `verified` (membuat dokumen baru `uploaded` dengan `parent_document_id` dan `revision_number` unik per parent).
- Kegagalan ekstraksi mengembalikan `422` dengan pesan generik `Ekstraksi LPJ gagal.` tanpa detail internal.

### 4.7 Keuangan

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/finance/categories` | Ketua, Sekretaris | Daftar kategori (filter `type`) |
| `POST` | `/internal/finance/categories` | Sekretaris | Membuat kategori (`name`, `type`: `income|expense`) |
| `PUT` | `/internal/finance/categories/{financialCategory}` | Sekretaris | Mengubah kategori; tipe tidak dapat diubah bila sudah dipakai transaksi |
| `DELETE` | `/internal/finance/categories/{financialCategory}` | Sekretaris | Menghapus kategori; ditolak bila dipakai transaksi |
| `GET` | `/internal/finance/transactions` | Ketua, Sekretaris | Daftar transaksi (filter `type`, `category_id`, `date_from`, `date_to`) |
| `GET` | `/internal/finance/transactions/{financialTransaction}` | Ketua, Sekretaris | Detail transaksi |
| `POST` | `/internal/finance/transactions` | Sekretaris | Membuat transaksi |
| `PUT` | `/internal/finance/transactions/{financialTransaction}` | Sekretaris | Mengubah transaksi |
| `DELETE` | `/internal/finance/transactions/{financialTransaction}` | Sekretaris | Menghapus transaksi |
| `POST` | `/internal/finance/transactions/{financialTransaction}/attachments` | Sekretaris | Upload lampiran transaksi |
| `GET` | `/internal/finance/attachments/{financialAttachment}/download` | Ketua, Sekretaris | Unduh lampiran privat |
| `DELETE` | `/internal/finance/attachments/{financialAttachment}` | Sekretaris | Menghapus lampiran |
| `GET` | `/internal/finance/summary` | Ketua, Sekretaris | Ringkasan total pemasukan, pengeluaran, dan saldo |

Saldo = total pemasukan - total pengeluaran. `type` kategori harus sesuai dengan tipe transaksi. Pemeriksaan kategori/tipe dilakukan di dalam transaksi terkunci; ketidaksesuaian atau perubahan tipe kategori yang berbalapan dengan permintaan transaksi ditolak `422` dengan pesan `Kategori tidak sesuai dengan jenis transaksi.` atau `Kategori keuangan tidak ditemukan.` tanpa membuat/mengubah transaksi. Tipe kategori yang sudah dipakai transaksi tidak dapat diubah (`422`). Lampiran disimpan di disk privat. Kegagalan penyimpanan lampiran mengembalikan `422` dengan pesan generik tanpa membuat record `financial_attachments`.

### 4.8 Evaluasi

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/evaluations` | Ketua, Sekretaris | Daftar evaluasi (filter `work_program_id`, `activity_id`, `date_from`, `date_to`, `search`, `per_page`) |
| `GET` | `/internal/evaluations/{evaluation}` | Ketua, Sekretaris | Detail evaluasi |
| `POST` | `/internal/evaluations` | Sekretaris | Membuat evaluasi (`results` wajib; target proker/kegiatan minimal salah satu) |
| `PUT` | `/internal/evaluations/{evaluation}` | Sekretaris | Mengubah evaluasi |
| `DELETE` | `/internal/evaluations/{evaluation}` | Sekretaris | Menghapus evaluasi |

Field evaluasi: `work_program_id`, `activity_id`, `results`, `obstacles`, `solutions`, `recommendations`.

### 4.9 Konten Publik

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/public-contents` | Ketua, Sekretaris | Daftar konten publik |
| `GET` | `/internal/public-contents/{publicContent}` | Ketua, Sekretaris | Detail konten |
| `POST` | `/internal/public-contents` | Sekretaris | Membuat konten (`slug`, `title`, `content`, `status`: `draft|published`) |
| `PUT` | `/internal/public-contents/{publicContent}` | Sekretaris | Mengubah konten |
| `DELETE` | `/internal/public-contents/{publicContent}` | Sekretaris | Menghapus konten |

Hanya konten `published` yang tampil di endpoint publik.

### 4.10 Laporan & Ekspor

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/reports` | Ketua, Sekretaris | Daftar arsip laporan (filter `report_type`, `date_from`, `date_to`, `search`, `per_page`) |
| `GET` | `/internal/reports/{report}` | Ketua, Sekretaris | Detail laporan |
| `GET` | `/internal/reports/{report}/download` | Ketua, Sekretaris | Unduh file arsip laporan |
| `POST` | `/internal/reports/generate` | Sekretaris | Generate laporan dan arsipkan |
| `PUT` | `/internal/reports/{report}` | Sekretaris | Ubah metadata laporan (`title`, `report_type`) |
| `DELETE` | `/internal/reports/{report}` | Sekretaris | Hapus laporan beserta file arsipnya |

Payload generate (`GenerateReportRequest`):

- `title` (required, max 200)
- `report_type` (required, max 50)
- `format` (opsional: `json` default, `pdf`, `xlsx`, `docx`; nilai lain → `422` pada `format`)
- `sources` (opsional array, minimal 1; nilai: `work_programs`, `activities`, `tasks`, `evaluations`, `finance`; default semua sumber)
- Filter opsional: `date_from`, `date_to` (`Y-m-d`, `date_from <= date_to`), `work_program_id`, `activity_id`.

Perilaku:

- Mengumpulkan data aktual dan ringkasan; payload laporan dipakai untuk seluruh format.
- File disimpan di `reports/YYYY/MM/{uuid}.{format}` pada disk privat; kolom `reports.format` mencatat format.
- Format `json` tetap mempertahankan perilaku lama (file `.json` berisi `meta`, `summary`, `data`).
- `pdf` dirender dengan Dompdf (`%PDF-`), `xlsx` dengan PhpSpreadsheet (dapat dibaca kembali), `docx` dengan PhpWord (dapat dibaca kembali). Nilai teks yang dikendalikan pengguna pada XLSX ditulis sebagai sel string eksplisit sehingga tidak dievaluasi sebagai formula.
- Generate laporan tidak mengubah jumlah/data `financial_transactions`; audit `generate_report` modul `reports` mencatat format.
- Nama file unduhan disanitasi dari `title` dan path di luar root storage privat ditolak (menghasilkan error server).
- Kegagalan generate (termasuk kegagalan penyimpanan file atau serialisasi JSON/ekspor) mengembalikan `500` dengan pesan generik `Laporan gagal dibuat. Silakan coba lagi.` tanpa detail internal; tidak ada record `reports` setengah jadi yang tersimpan.

### 4.11 Audit Log

| Method | Path | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/internal/audit-logs` | Ketua, Sekretaris | Daftar audit log (filter `module`, `action`, `admin_id`, `target_id`, `date_from`, `date_to`, `search`) |
| `GET` | `/internal/audit-logs/{auditLog}` | Ketua, Sekretaris | Detail audit log |

Tidak ada endpoint `POST`/`PUT`/`PATCH`/`DELETE` untuk audit log. Model menolak update/delete dengan `LogicException`, Policy read-only, dan trigger database `2026_12_19_000006` menolak `UPDATE`/`DELETE` langsung pada `audit_logs`; hanya `INSERT` yang diizinkan.

**Batasan append-only:** database tetap mengizinkan `INSERT` langsung (tidak ada trigger `BEFORE INSERT`), `TRUNCATE TABLE` tidak dicegat oleh trigger MySQL/MariaDB, dan DBA dengan hak istimewa dapat menghapus/menonaktifkan trigger atau mengubah data di luar aplikasi. Perlindungan ini bukan jaminan kriptografis/WORM; backup dan kontrol akses database tetap diperlukan.

---

## 5. Catatan Implementasi & Migrasi Belum Dijalankan

- Tujuh migration remediasi `2026_12_19_000001_*` s.d. `2026_12_19_000007_*` telah dibuat dan diuji pada SQLite in-memory, tetapi **belum dijalankan** pada database development/pengguna. Rincian perubahan: `docs/database.md`; prosedur rollout/rollback/backfill: `docs/deployment.md`.
- Database development yang tersedia adalah MariaDB 10.4.32 (bukan MySQL 8.0+); validasi MySQL 8.0+ untuk tujuh migration baru (termasuk trigger `SIGNAL`, perubahan enum, dan perilaku lock/unique InnoDB) masih pending sampai target tersedia.
- `phpunit.xml` kini mengatur default SQLite in-memory, sehingga test aman dapat dijalankan langsung tanpa mengubah `.env`:

```powershell
php artisan test
```

- Override environment shell tetap dimungkinkan (misalnya untuk smoke test opt-in), tetapi jangan arahkan test ke database pengguna:

```powershell
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
php artisan test
```

- Setelah backup dan persetujuan perubahan pada environment target, jalankan migration baru dan ulangi verifikasi endpoint, upload media, ekspor laporan, serta audit log append-only pada MySQL 8.0+. Ikuti checklist di `docs/deployment.md`.
