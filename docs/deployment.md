# DEPLOYMENT & MIGRATION RUNBOOK

**ORBIT — Organization Management & Monitoring System**  
**Status:** Prosedur operasional untuk environment target; **belum dijalankan pada MySQL 8.0+ / production**  
**Acuan:** `docs/database.md`, `docs/architecture.md`, `docs/api.md`, `docs/rules.md`

Dokumen ini adalah runbook untuk backup, review migration, rollout, rollback, backfill, pemulihan kegagalan, dan validasi staging MySQL 8.0+. Tidak ada perintah di dokumen ini yang boleh dijalankan terhadap database pengguna/development tanpa backup, persetujuan, dan target yang benar.

**Peringatan status:** Seluruh pengujian otomatis saat ini berjalan pada SQLite in-memory. Database development yang tersedia adalah MariaDB 10.4.32 dan **bukan** target MySQL 8.0+. Kompatibilitas MySQL 8.0+ (trigger `SIGNAL`, `ALTER` enum, `lockForUpdate`, unique/FK InnoDB, hak akses trigger dengan binary log) **belum terverifikasi**. Jangan menyatakan ORBIT siap production sampai checklist staging di bagian 10 selesai.

---

## 1. Inventaris Migration

Migration lama (10 file `2026_01_01_*` dan `0001_01_01_*`) dianggap sudah `Ran` pada database development. Tujuh migration remediasi berikut berstatus **pending** dan harus ditinjau sebelum rollout:

| Urutan | Migration | Dampak utama | Risiko / catatan |
| :--- | :--- | :--- | :--- |
| 1 | `2026_12_19_000001_add_fr19_fields_to_work_programs_table.php` | Menambah `objective`, `target`, `division_id` nullable + FK restrict | `division_id` lama bernilai `NULL`; perlu backfill manual (bagian 7). `down()` menghapus kolom dan data terkait |
| 2 | `2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php` | Kolom revisi/penolakan/review LPJ, unique `(parent_document_id, revision_number)`, enum status 5 nilai | `down()` ditolak bila ada metadata reviewed/rejected atau revisi |
| 3 | `2026_12_19_000003_create_lpj_document_versions_table.php` | Membuat `lpj_document_versions` + backfill versi awal LPJ | Backfill idempoten dan tervalidasi; `down()` ditolak bila tabel berisi data |
| 4 | `2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table.php` | Kolom draft/publish profil + backfill profil lama sebagai terbit | `down()` ditolak bila masih ada draft belum terbit |
| 5 | `2026_12_19_000005_add_export_format_to_reports_table.php` | Kolom `format` default `json` pada `reports` | `down()` menghapus informasi format |
| 6 | `2026_12_19_000006_add_audit_log_append_only_triggers.php` | Trigger `audit_logs_prevent_update` dan `audit_logs_prevent_delete` | Butuh hak `TRIGGER`; gagal membuat trigger akan membersihkan trigger parsial dan melempar exception |
| 7 | `2026_12_19_000007_add_lpj_immutability_triggers.php` | Empat trigger imutabilitas LPJ `verified` dan `lpj_document_versions` | Butuh hak `TRIGGER`; pola cleanup/verifikasi sama dengan `000006` |

Total seluruh migration di repositori: **17 file** (10 lama + 7 remediasi).

---

## 2. Prasyarat & Hak Akses Database

### 2.1 Environment target

- MySQL **8.0+** dengan storage engine InnoDB untuk seluruh tabel domain.
- PHP 8.2+ dengan ekstensi `pdo_mysql`, `fileinfo`, `gd`, dan `zip`.
- Aplikasi memakai `.env`/secret store target; jangan menyalin `.env` development atau kredensial ke Git.
- Direktori `storage/app/private` berada di luar web root dan tidak diekspos melalui symbolic link publik.

### 2.2 Pemisahan akun database (disarankan)

| Peran akun | Hak minimum | Catatan |
| :--- | :--- | :--- |
| Aplikasi runtime | `SELECT, INSERT, UPDATE, DELETE` pada schema aplikasi | Tidak memerlukan hak DDL/`TRIGGER`; trigger tetap aktif saat aplikasi menulis data. Pertimbangkan mencabut hak DDL dari akun runtime. |
| Deployment/migrasi | `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, TRIGGER` pada schema aplikasi | Hanya digunakan saat `php artisan migrate` / rollback. `TRIGGER` diperlukan untuk `CREATE TRIGGER`/`DROP TRIGGER`. |

**Catatan binary log MySQL 8:** bila binary logging aktif, pembuatan trigger dapat memerlukan hak tambahan (misalnya `SUPER` atau kebijakan definer/hak dinamis yang sesuai, atau `log_bin_trust_function_creators=1` sesuai kebijakan DBA). Jangan memberikan `SUPER` secara permanen tanpa persetujuan DBA. Verifikasi konfigurasi ini di staging sebelum rollout; migration `000006`/`000007` akan gagal dengan pesan yang menyebut hak akses trigger dan membersihkan trigger parsial bila pembuatan ditolak.

### 2.3 Preflight read-only

Jalankan pada target sebelum backup/rollout (catat hasilnya):

```sql
SELECT VERSION(), @@version_comment, @@sql_mode, @@log_bin, @@log_bin_trust_function_creators;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
ORDER BY TABLE_NAME;

SELECT migration, batch FROM migrations ORDER BY id;

SELECT COUNT(*) AS lpj_total,
       SUM(verification_status = 'verified') AS lpj_verified,
       SUM(verification_status IN ('uploaded', 'extracted', 'verified', 'rejected')) AS status_lama_dikenal
FROM lpj_documents;

SELECT COUNT(*) AS work_program_total FROM work_programs;
SELECT COUNT(*) AS organization_profile_total FROM organization_profiles;

SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
ORDER BY TRIGGER_NAME;
```

Pastikan tidak ada tabel non-InnoDB, tidak ada migration remediasi yang tercatat tanpa benar-benar dijalankan, dan tidak ada trigger dengan nama yang sama dari percobaan sebelumnya.

---

## 3. Backup Sebelum Perubahan

1. Hentikan penulisan aplikasi atau masuk maintenance mode setelah persetujuan.
2. Backup logis database dengan opsi yang menyertakan trigger/routine dan konsisten untuk InnoDB:

   ```powershell
   mysqldump --single-transaction --routines --triggers --events --hex-blob `
     --default-character-set=utf8mb4 `
     -h <host> -P <port> -u <user> -p <schema> > "<backup-dir>\orbit-pre-migration.sql"
   ```

3. Backup direktori file privat secara terpisah (misalnya `storage/app/private`) karena dump database tidak memuat file LPJ, lampiran, arsip laporan, foto, atau logo.
4. Simpan checksum dan catat waktu backup. Uji restore ke database staging terisolasi sebelum menyentuh target.
5. Jangan melanjutkan bila backup gagal atau ukurannya tidak wajar.

---

## 4. Review Migration Sebelum Rollout

- [ ] Baca ulang `docs/database.md` bagian 5 dan seluruh file `database/migrations/2026_12_19_000001`–`000007`.
- [ ] Pastikan target adalah MySQL 8.0+ (bukan MariaDB 10.4) dan seluruh tabel domain InnoDB.
- [ ] Pastikan tidak ada migration remediasi yang sudah tercatat `Ran` secara tidak sengaja.
- [ ] Periksa hak akses akun migrasi (`TRIGGER`, `ALTER`, `CREATE`, `DROP`, `INDEX`, `REFERENCES`) dan kebijakan trigger/binary log.
- [ ] Catat baseline jumlah baris tabel terdampak: `lpj_documents`, `lpj_document_versions` (jika ada), `organization_profiles`, `work_programs`, `reports`, `audit_logs`.
- [ ] Pastikan backup database dan file privat selesai serta dapat direstore.
- [ ] Siapkan jendela maintenance dan rencana rollback/restore.

**Catatan atomicity DDL:** MySQL melakukan implicit commit pada DDL. Laravel tidak membungkus migrasi DDL lintas tabel dalam satu transaksi rollback. Kegagalan di tengah migration dapat meninggalkan perubahan parsial; karena itu backup dan prosedur pemulihan bagian 6 wajib dipahami sebelum eksekusi.

---

## 5. Urutan Rollout & Verifikasi

1. Pastikan backup dan persetujuan tercatat.
2. Hentikan penulisan aplikasi.
3. Jalankan migration hanya ke target yang benar:

   ```powershell
   php artisan migrate --force
   ```

4. Verifikasi pasca-migration:
   - `php artisan migrate:status` menunjukkan seluruh 17 migration `Ran`.
   - Jumlah baris tabel lama tidak berkurang tanpa alasan; tidak ada data yatim.
   - Query validasi backfill bagian 6.1 dan 6.2 mengembalikan hasil yang diharapkan.
   - Trigger terpasang lengkap:

     ```sql
     SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE
     FROM information_schema.TRIGGERS
     WHERE TRIGGER_SCHEMA = DATABASE()
       AND TRIGGER_NAME IN (
         'audit_logs_prevent_update',
         'audit_logs_prevent_delete',
         'lpj_documents_prevent_verified_update',
         'lpj_documents_prevent_verified_delete',
         'lpj_document_versions_prevent_update',
         'lpj_document_versions_prevent_delete'
       )
     ORDER BY TRIGGER_NAME;
     ```

     Harus ada **6 trigger**. Tidak boleh ada trigger parsial dengan nama tersebut yang hilang.
   - Uji langsung pada data uji/transaksi yang di-rollback: `UPDATE`/`DELETE` pada `audit_logs` ditolak; `UPDATE`/`DELETE` pada `lpj_documents` berstatus `verified` ditolak; `UPDATE`/`DELETE` pada `lpj_document_versions` ditolak; `INSERT` audit log dan pembuatan revisi LPJ baru tetap berhasil. Catat SQL error yang diharapkan (`SQLSTATE 45000`).
   - Uji endpoint inti: login, dashboard, upload/download LPJ, generate/download laporan, upload foto/lampiran, audit log.
5. Buka kembali aplikasi setelah verifikasi selesai. Jika verifikasi gagal, jangan lanjut ke production; gunakan bagian 6/8.

---

## 6. Validasi Backfill & Kegagalan Parsial

### 6.1 Backfill `lpj_document_versions` (migration `000003`)

Migration mem-backfill satu baris versi per `lpj_documents` dengan `file_path` tidak null, memakai `revision_number = COALESCE(lpj_documents.revision_number, 1)`. Backfill idempoten per `(lpj_document_id, revision_number)`, tidak memakai `INSERT IGNORE`, dan melempar exception bila validasi gagal.

Query validasi yang sama secara konsep:

```sql
-- Jumlah dokumen dengan file_path yang harus memiliki versi
SELECT COUNT(*) AS expected_versions
FROM lpj_documents
WHERE file_path IS NOT NULL;

-- Jumlah baris versi aktual; untuk database legacy baru harus sama dengan expected_versions
SELECT COUNT(*) AS actual_versions
FROM lpj_document_versions;

-- Dokumen yang belum memiliki versi yang sesuai (harus 0)
SELECT COUNT(*) AS missing_versions
FROM lpj_documents d
LEFT JOIN lpj_document_versions v
  ON v.lpj_document_id = d.id
 AND v.revision_number = COALESCE(d.revision_number, 1)
WHERE d.file_path IS NOT NULL
  AND v.id IS NULL;
```

Jika `actual_versions` lebih besar dari `expected_versions` (misalnya ada baris tambahan), migration sengaja gagal dan tidak menghapus tabel. Perbaiki data secara manual setelah investigasi, lalu jalankan ulang migration.

### 6.2 Backfill `organization_profiles` (migration `000004`)

Seluruh profil lama (yang `draft_payload` dan `draft_logo_path`-nya null) di-backfill `is_published = true`, `published_at` dari `updated_at`/`created_at` bila kosong, dan `published_by` dari `updated_by` bila tersedia. Validasi memastikan jumlah profil tidak berubah, tidak ada profil legacy yang tetap `is_published = false`, dan jumlah profil legacy terbit sama dengan jumlah sebelum backfill.

```sql
SELECT COUNT(*) AS legacy_total,
       SUM(is_published = 1) AS legacy_published,
       SUM(is_published = 0 OR is_published IS NULL) AS legacy_unpublished
FROM organization_profiles
WHERE draft_payload IS NULL AND draft_logo_path IS NULL;

SELECT COUNT(*) AS total_profiles FROM organization_profiles;
```

`legacy_unpublished` harus `0`; `legacy_published` harus sama dengan `legacy_total`.

### 6.3 Pemulihan kegagalan parsial

| Skenario | Tindakan aman |
| :--- | :--- |
| Migration gagal sebelum selesai dan **tidak** tercatat `Ran` | Jangan menambah baris manual ke tabel `migrations`. Identifikasi DDL yang sudah terbentuk (`SHOW CREATE TABLE ...`, `information_schema`), perbaiki penyebab, lalu jalankan ulang migration bila idempoten/aman. Bila DDL parsial tidak aman dijalankan ulang (mis. `000001`, `000002`, `000005` yang menambah kolom tanpa pengecekan kolom), pulihkan dari backup atau selesaikan DDL parsial secara manual bersama DBA sebelum retry. |
| `000003` gagal saat create/backfill | Jika tabel sudah terbentuk, jalankan ulang migration: create dilewati, backfill melanjutkan baris yang belum ada, lalu validasi dijalankan ulang. Jika validasi tetap gagal, perbaiki data dan retry; tabel tidak di-drop otomatis. |
| `000004` gagal setelah sebagian kolom terbentuk | Migration memeriksa kolom yang belum ada dan menambahkan sisanya, lalu backfill/validasi berjalan ulang. Jika FK `published_by` sudah ada, migration tidak membuatnya ulang. |
| `000006`/`000007` gagal membuat trigger | Migration membersihkan trigger parsial dengan best-effort lalu melempar exception yang menyebut hak akses `TRIGGER`/binary log. Periksa `information_schema.TRIGGERS` agar tidak ada trigger parsial, perbaiki hak akses/konfigurasi, lalu jalankan ulang migration. |
| Migration tercatat `Ran` tetapi verifikasi trigger/backfill gagal | Jangan mengedit tabel `migrations` atau menganggap selesai. Hentikan rollout, investigasi, dan pulihkan dari backup atau siapkan migration perbaikan terpisah yang direview. |

---

## 7. Backfill Data Legacy `work_programs.division_id`

Migration `000001` menambahkan `division_id` sebagai nullable agar program kerja lama tidak hilang. Aplikasi:

- tetap mewajibkan `division_id` saat membuat program kerja baru,
- dapat membaca program kerja lama dengan `division_id = null` (`division: null`), tanpa mengarang divisi,
- dapat mengisi `division_id` melalui update setelah verifikasi bisnis.

Prosedur backfill:

1. Identifikasi baris legacy:

   ```sql
   SELECT id, title, period_year, status, created_at
   FROM work_programs
   WHERE division_id IS NULL
   ORDER BY id;
   ```

2. Mintalah verifikasi bisnis (Sekretaris/penanggung jawab data) untuk menentukan divisi yang benar untuk setiap baris. Jangan menebak berdasarkan nama atau data lain tanpa konfirmasi.
3. Terapkan update dalam transaksi setelah backup, dengan daftar `id -> division_id` yang disetujui. Contoh pola (ganti placeholder):

   ```sql
   START TRANSACTION;
   UPDATE work_programs SET division_id = <division_id_tujuan>, updated_at = NOW()
   WHERE id = <work_program_id> AND division_id IS NULL;
   -- ulangi untuk setiap baris yang disetujui
   COMMIT;
   ```

4. Verifikasi `SELECT COUNT(*) FROM work_programs WHERE division_id IS NULL` menjadi `0` sebelum mempertimbangkan perubahan skema tambahan. Mengubah kolom menjadi `NOT NULL` bukan bagian dari tujuh migration yang ada dan memerlukan migration terpisah yang direview/disetujui.

---

## 8. Rollback: Batasan & Prosedur

**Utamakan restore backup** dibanding rollback bertahap pada production, terutama karena DDL MySQL tidak atomik lintas statement dan beberapa `down()` bersifat destruktif.

| Migration | Perilaku `down()` | Risiko |
| :--- | :--- | :--- |
| `000007` | Menghapus 4 trigger imutabilitas LPJ | Proteksi database terhadap perubahan LPJ `verified`/versi nonaktif setelah rollback |
| `000006` | Menghapus 2 trigger append-only audit log | Proteksi database audit log nonaktif setelah rollback |
| `000005` | Menghapus kolom `reports.format` | Kehilangan metadata format laporan |
| `000004` | Menolak bila ada draft belum terbit; jika kosong menghapus kolom draft/publish | Data draft/publish dan status publikasi hilang; profil lama dapat kembali tanpa kolom publish |
| `000003` | Menolak bila `lpj_document_versions` berisi data; jika kosong drop tabel | Riwayat versi LPJ hilang bila dipaksa kosong |
| `000002` | Menolak bila ada metadata reviewed/rejected atau relasi revisi; jika kosong menghapus kolom dan mengembalikan enum 4 nilai | Data review/revisi/penolakan hilang; nilai enum `reviewed` tidak didukung setelah rollback |
| `000001` | Menghapus FK, `division_id`, `objective`, `target` | Data program kerja terkait hilang |

Checklist sebelum rollback:

- [ ] Backup terbaru database dan file privat tersedia dan sudah diuji restore.
- [ ] Pahami bahwa `php artisan migrate:rollback --step=7` menjalankan `down()` dari `000007` sampai `000001` secara berurutan; kegagalan salah satu migration menghentikan urutan.
- [ ] Bila `000004`/`000003`/`000002` menolak rollback, jangan menghapus data secara paksa tanpa persetujuan dan ekspor/arsip data yang dimaksud.
- [ ] Setelah rollback apa pun, verifikasi status migration, trigger, dan jumlah data; jika ragu, restore dari backup.
- [ ] Rollback `000006`/`000007` hanya boleh dilakukan bila aplikasi versi lama memang tidak membutuhkan proteksi trigger dan sudah disetujui.

---

## 9. Proteksi Audit Log & Imutabilitas LPJ: Batasan Operasional

- Trigger database menolak `UPDATE` dan `DELETE` langsung pada `audit_logs`, `UPDATE`/`DELETE` pada `lpj_documents` berstatus `verified`, dan seluruh `UPDATE`/`DELETE` pada `lpj_document_versions`.
- `INSERT` tetap diizinkan (diperlukan aplikasi); tidak ada trigger `BEFORE INSERT` pada audit log.
- `TRUNCATE TABLE` pada MySQL/MariaDB **tidak** dipicu oleh trigger `BEFORE DELETE`; batasi hak `DROP`/`TRUNCATE` hanya untuk akun DBA, bukan akun aplikasi.
- DBA dengan hak istimewa dapat menonaktifkan/menghapus trigger atau mengubah data di luar aplikasi. Perlindungan ini adalah kontrol aplikasi/database biasa, bukan jaminan kriptografis/WORM. Lindungi dengan backup, retensi terpisah bila diperlukan, dan kontrol akses akun database.
- Jangan mengubah status LPJ `verified` atau data history secara langsung di database. Koreksi bisnis dilakukan melalui revisi LPJ baru.

---

## 10. Checklist Validasi Staging MySQL 8.0+

Jalankan **hanya** pada server/database staging MySQL 8.0+ yang terisolasi dan berwenang, bukan database development/pengguna.

- [ ] Provision MySQL 8.0+ terisolasi; buat schema bernilai persis `orbit` (dipakai oleh asersi `MySqlSmokeTest`) dan akun uji terpisah.
- [ ] Uji **fresh install**: jalankan seluruh 17 migration dari nol pada schema kosong; verifikasi tidak ada error trigger/enum/FK dan seluruh tabel InnoDB.
- [ ] Uji **upgrade path**: restore snapshot database legacy (10 migration lama) ke staging terisolasi, jalankan tujuh migration remediasi, verifikasi backfill dan trigger.
- [ ] Verifikasi 6 trigger ada di `information_schema.TRIGGERS` dan uji langsung penolakan `UPDATE`/`DELETE` audit log, LPJ `verified`, dan `lpj_document_versions` dengan `SQLSTATE 45000`; pastikan `INSERT` audit log dan revisi LPJ baru tetap berhasil.
- [ ] Verifikasi perubahan enum `lpj_documents.verification_status` menerima lima status dan unique `(parent_document_id, revision_number)` menolak duplikat.
- [ ] Verifikasi foreign key restrict `work_programs.division_id`/`lpj_document_versions.lpj_document_id` dan perilaku `lockForUpdate`/race delete divisi.
- [ ] Verifikasi gagal simpan file upload mengembalikan `422` dan tidak meninggalkan record/file yatim; uji juga kegagalan generate laporan.
- [ ] Jalankan smoke test opt-in pada staging yang sudah dimigrasikan (test membungkus datanya dalam transaksi dan rollback di akhir; tetap gunakan staging terisolasi):

  ```powershell
  $env:ORBIT_MYSQL_SMOKE = '1'
  $env:DB_CONNECTION = 'mysql'
  $env:DB_HOST = '<staging-host>'
  $env:DB_PORT = '<staging-port>'
  $env:DB_DATABASE = 'orbit'
  $env:DB_USERNAME = '<staging-user>'
  $env:DB_PASSWORD = '<staging-password>'
  php artisan test tests\Feature\MySqlSmokeTest.php
  ```

  Catat hasil aktual. Jangan menjalankan perintah ini dengan kredensial database pengguna/development.
- [ ] Verifikasi backup/restore staging, prosedur rollback yang ditolak saat data terlindungi, dan pemulihan kegagalan parsial.
- [ ] Catat versi MySQL 8, konfigurasi binary log/trigger, hasil test, dan approver. Baru setelah itu M12-03 dapat ditinjau ulang.

**Belum ada klaim validasi MySQL 8.0+ atau production sampai checklist ini dieksekusi dan hasilnya dicatat.**
