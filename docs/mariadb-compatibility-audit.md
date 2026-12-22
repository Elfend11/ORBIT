# AUDIT KOMPATIBILITAS MARIADB — ORBIT

**Status dokumen:** Laporan audit read-only (Tahap 1 — Static Audit)
**Tanggal audit:** 22 Desember 2026
**Repository:** `D:\laragon\www\orbit`
**Commit baseline:** `ec25c19` (`Protect last active secretary account`)
**Cakupan:** Backend Laravel, konfigurasi database, 17 migration, 6 trigger, transaksi/locking, backfill/rollback, query mentah, test harness, dan dokumentasi terkait.
**Sifat eksekusi:** Tidak ada migration, rollback, query DDL/DML destruktif, smoke test database, perubahan `.env`, perubahan kode, perubahan konfigurasi database, commit, atau push yang dijalankan. Satu-satunya file yang dibuat adalah laporan ini.

---

## 1. Executive Summary

Audit statis menemukan **tidak ada ketidakcocokan MariaDB yang terkonfirmasi** pada backend ORBIT. Seluruh migration menggunakan schema builder portabel Laravel, dengan pengecualian terbatas pada SQL trigger untuk MySQL/MariaDB (`SIGNAL SQLSTATE '45000'`), query `information_schema`, dan `COALESCE` pada join backfill. Pola-pola tersebut secara statis kompatibel dengan MariaDB 10.4 berdasarkan dokumentasi sintaks MariaDB dan implementasi grammar/connector Laravel 12.77.0 yang terpasang.

Namun, **tidak ada verifikasi runtime pada MariaDB yang dapat dilakukan dalam audit ini**:

- Lingkungan Laragon yang diperiksa hanya memiliki biner **MySQL 8.0.30** (`D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqld.exe --version`). Tidak ditemukan `mariadbd.exe` atau biner MariaDB di bawah `D:\laragon`.
- Konteks pengguna menyatakan database lokal adalah MariaDB 10.4.32, sehingga terdapat **ketidaksesuaian bukti environment** yang wajib diselesaikan sebelum pengujian lanjutan.
- `phpunit.xml` memaksa SQLite in-memory. Keberhasilan 211 test SQLite sebelumnya (211 passed, 1 skipped, 2076 assertions, 0 failed) **bukan bukti kompatibilitas MariaDB**.

Kesimpulan kompatibilitas statis:

| Kategori | Jumlah | Keterangan |
|---|---:|---|
| Kompatibel berdasarkan inspeksi statis (tidak ada perubahan wajib untuk sintaks SQL) | 17 temuan `VERIFIED` (kondisi aktual terverifikasi) + 21 temuan `PARTIALLY VERIFIED` (kompatibel statis, belum diuji langsung) | Tidak ada ketidakcocokan terkonfirmasi |
| Tidak kompatibel terkonfirmasi | 0 | Perlu dibuktikan dengan eksekusi pada MariaDB terisolasi |
| Belum terverifikasi / `BLOCKED` | 2 (`BLOCKED`) | Pengujian runtime MariaDB terisolasi tidak tersedia/diotorisasi pada tahap ini |
| `NOT VERIFIED` | 0 | — |
| `NOT APPLICABLE` | 0 | — |

**Jawaban singkat atas pertanyaan utama:**

1. **Apakah ORBIT memungkinkan menggunakan Laragon + MariaDB?** Ya, secara statis sangat mungkin; belum dapat dinyatakan terverifikasi sampai seluruh migration, trigger, transaksi, dan smoke test dijalankan pada MariaDB terisolasi.
2. **Versi minimum yang direkomendasikan:** **MariaDB 10.4.32 sebagai kandidat minimum** (versi lokal yang dinyatakan pengguna), dengan syarat lulus seluruh Rencana Pengujian Tahap 2–5. Karena 10.4 sudah EOL, untuk distribusi disarankan mempertimbangkan **MariaDB 10.6 LTS atau 10.11 LTS** bila pengujian 10.4.32 menemukan kendala.
3. **File yang membutuhkan perubahan (setelah persetujuan):** `config/database.php` (force InnoDB), `tests/Feature/MySqlSmokeTest.php` (dukungan koneksi MariaDB & schema terisolasi), service layer untuk penguatan locking/deadlock (`LpjService`, `ProgressService`, `bootstrap/app.php`), serta dokumentasi target database (`docs/deployment.md`, `README.md`, dll). Tidak ada perubahan sintaks SQL yang terkonfirmasi wajib.
4. **Risiko terhadap data dan aturan bisnis:** Risiko utama bukan perbedaan sintaks MariaDB, melainkan: (a) rollback destruktif tanpa guard pada `000001`/`000005`, (b) backfill yang menerbitkan seluruh profil legacy, (c) race condition pada transisi status LPJ dan progress override yang belum dikunci pada level baris, (d) tidak adanya retry/mapping deadlock, dan (e) belum terujinya trigger/privilege MariaDB.
5. **Langkah implementasi berikutnya:** Sediakan MariaDB 10.4.32 terisolasi (bukan database pengguna, tanpa mengubah `.env` pengguna), jalankan Rencana Pengujian Tahap 2–5, catat hasil aktual, perbarui dokumen setelah bukti terkumpul, lalu implementasikan perbaikan yang disetujui.

---

## 2. Kondisi Environment

| Komponen | Kondisi aktual yang diverifikasi | Bukti / catatan |
|---|---|---|
| OS | Windows 11 (konteks pengguna; tidak diverifikasi ulang) | Sesuai konteks tugas |
| PHP CLI | **8.5.5** (ZTS x64) | `php -v` |
| Ekstensi PHP relevan | `pdo_mysql`, `mysqli`, `pdo_sqlite`, `fileinfo`, `gd`, `zip`, `mbstring`, `openssl`, `dom`, `xml` tersedia | `php -m` |
| Laravel | **12.77.0** | `php artisan --version` |
| Test suite default | SQLite in-memory (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`) | `phpunit.xml` baris 26–27 |
| Biner database Laragon | **MySQL 8.0.30** (`mysqld.exe`, `mysql.exe` di `D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin`) | `mysqld.exe --version`, `mysql.exe --version` |
| Biner MariaDB | **Tidak ditemukan** `mariadbd.exe` maupun `mariadb.exe` di bawah `D:\laragon` | Pencarian rekursif `D:\laragon` |
| Proses database berjalan | Ada proses `mysqld` berjalan; versi proses tidak dapat dipastikan sebagai MariaDB dari hasil pemeriksaan biner | `Get-Process` |
| Database lokal yang dinyatakan pengguna | MariaDB 10.4.32 | Tidak dapat diverifikasi langsung; **bertentangan dengan bukti biner Laragon** |
| Git working tree | Bersih pada awal audit; `HEAD` = `ec25c19` | `git status --short`, `git log` |
| `.env` | Tidak dibaca / tidak diubah; tidak ada nilai rahasia yang ditampilkan | Batasan mutlak audit |

**Catatan penting:** `docs/deployment.md` baris 9 juga mencatat bahwa database development yang tersedia adalah MariaDB 10.4.32 dan bukan target MySQL 8.0+, sementara checklist staging di dokumen tersebut masih berorientasi MySQL 8.0+. Ketidaksesuaian naratif ini harus diselaraskan setelah audit dan pengujian selesai.

---

## 3. Hasil Audit Database Configuration

**File yang diperiksa:** `config/database.php`, `phpunit.xml`, `vendor/laravel/framework/.../MariaDbConnector.php`, `MariaDbConnection`/`MariaDbGrammar`, `MySqlConnector.php`.

**Ringkasan konfigurasi aktual:**

- `config/database.php:19` — default connection: `env('DB_CONNECTION', 'sqlite')`.
- `config/database.php:45–63` — koneksi `mysql`: driver `mysql`, `utf8mb4`, `utf8mb4_unicode_ci`, `strict => true`, `engine => null`.
- `config/database.php:65–83` — koneksi `mariadb`: driver `mariadb`, `utf8mb4`, `utf8mb4_unicode_ci`, `strict => true`, `engine => null`.
- Laravel 12.77.0 menyediakan `MariaDbConnection`, `MariaDbConnector`, `Schema\Grammars\MariaDbGrammar`, `Schema\MariaDbBuilder`, `Schema\MariaDbSchemaState`, dan `Query\Grammars\MariaDbGrammar` secara native.
- `MariaDbConnector::getSqlMode()` dengan `strict => true` mengembalikan `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION` — seluruh mode tersebut dikenali MariaDB 10.4.
- `phpunit.xml:26–27` memaksa SQLite in-memory; tidak ada suite MariaDB/MySQL yang berjalan otomatis.
- `tests/Feature/MySqlSmokeTest.php` opt-in melalui `ORBIT_MYSQL_SMOKE=1`, tetapi mengasumsikan koneksi `mysql` dan schema bernama persis `orbit` (`baris 38–43`), serta memeriksa seluruh tabel `InnoDB` (`baris 44–49`).

### Temuan

| ID | File dan lokasi | Kondisi aktual | Dampak | Prioritas | Rekomendasi | Status verifikasi |
|---|---|---|---|---|---|---|
| CFG-01 | `D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqld.exe`; konteks environment pengguna | Biner Laragon yang ditemukan adalah MySQL 8.0.30; tidak ada biner MariaDB di `D:\laragon`; konteks pengguna menyatakan MariaDB 10.4.32 | Tidak ada bukti runtime MariaDB; versi server yang benar-benar diuji tidak jelas; risiko salah target pengujian | Tinggi | Pastikan dan catat `SELECT VERSION()` dari server MariaDB 10.4.32 yang benar; jika Laragon masih memakai MySQL 8.0.30, pasang/aktifkan MariaDB 10.4.32 di lingkungan terisolasi sebelum pengujian | VERIFIED |
| CFG-02 | `config/database.php:19,45–83` | Tersedia dua koneksi (`mysql` dan `mariadb`) dengan konfigurasi setara; default fallback SQLite; koneksi aktif ditentukan `.env` yang tidak dibaca | Tanpa `DB_CONNECTION=mariadb`, Laravel memakai driver `mysql`; perilaku keduanya mirip tetapi grammar MariaDB memiliki penanganan versi khusus | Sedang | Setelah pengujian lulus, tetapkan `mariadb` sebagai driver target untuk MariaDB; jangan mengubah `.env` pengguna sebelum persetujuan; dokumentasikan nilai yang disarankan tanpa membocorkan kredensial | PARTIALLY VERIFIED |
| CFG-03 | `config/database.php:58,78`; `MariaDbConnector::getSqlMode()` | `strict => true` mengaktifkan `ONLY_FULL_GROUP_BY`, `STRICT_TRANS_TABLES`, `NO_ZERO_IN_DATE`, `NO_ZERO_DATE`, `ERROR_FOR_DIVISION_BY_ZERO`, `NO_ENGINE_SUBSTITUTION`; query agregat di `FinanceService`, `DashboardService`, `PublicWebsiteService` hanya memilih kolom terkelompok/agregat | Query dengan `GROUP BY` berpotensi gagal jika ada kolom non-agregat; secara statis tidak ditemukan pelanggaran | Sedang | Verifikasi runtime pada MariaDB dengan `sql_mode` yang sama; pertahankan strict mode (jangan dimatikan untuk menghindari error) | PARTIALLY VERIFIED |
| CFG-04 | `config/database.php:59,79` | `engine => null` tidak memaksa InnoDB; bergantung default server | Invariant locking (`SELECT ... FOR UPDATE`), foreign key, unique, dan trigger append-only/imutabilitas mengandalkan InnoDB; jika engine default bukan InnoDB, jaminan transaksi/concurrency melemah | Tinggi | Set `'engine' => 'InnoDB'` pada koneksi target (perubahan config setelah persetujuan) dan verifikasi seluruh tabel `InnoDB` via `information_schema.TABLES`/`MySqlSmokeTest` | VERIFIED |
| CFG-05 | `config/database.php:54–55,74–75` | Charset `utf8mb4`, collation `utf8mb4_unicode_ci`, `prefix_indexes => true` | MariaDB 10.4 mendukung `utf8mb4_unicode_ci`; tidak ditemukan kebutuhan collation MySQL-8-only seperti `utf8mb4_0900_*` | Rendah | Tidak ada perubahan; verifikasi indeks unik/string beraksen dan emoji pada data uji MariaDB | PARTIALLY VERIFIED |
| CFG-06 | `phpunit.xml:26–27`; `tests/Feature/MySqlSmokeTest.php:34–55` | Seluruh test otomatis default berjalan di SQLite in-memory; smoke test database opt-in, hardcoded koneksi `mysql` dan schema `orbit` | Hasil test SQLite tidak membuktikan DDL/trigger/locking MariaDB; test suite tidak akan menangkap regresi khusus MariaDB | Tinggi | Tambahkan jalur pengujian integrasi MariaDB terisolasi (schema sementara, koneksi khusus test, tanpa `.env` pengguna); jangan menjalankan smoke test terhadap database development | VERIFIED |

---

## 4. Hasil Audit Migration

**Cakupan:** seluruh 17 file migration di `database/migrations/`:

- 3 migration fondasi Laravel: `0001_01_01_000000_create_users_table.php`, `0001_01_01_000001_create_cache_table.php`, `0001_01_01_000002_create_jobs_table.php`.
- 7 migration domain awal: `2026_01_01_000001` s.d. `2026_01_01_000007`.
- 7 migration remediasi: `2026_12_19_000001` s.d. `2026_12_19_000007`.

**Inventaris dan klasifikasi statis:**

| Migration | Isi utama | Klasifikasi statis |
|---|---|---|
| `0001_01_01_000000` | `users`, `password_reset_tokens`, `sessions`; tipe standar Laravel | Kompatibel tanpa perubahan (statis) |
| `0001_01_01_000001` | `cache`, `cache_locks` | Kompatibel tanpa perubahan (statis) |
| `0001_01_01_000002` | `jobs`, `job_batches`, `failed_jobs` | Kompatibel tanpa perubahan (statis) |
| `2026_01_01_000001` | `roles`, `admins`; unique, FK restrict | Kompatibel tanpa perubahan (statis) |
| `2026_01_01_000002` | `organization_profiles`, `divisions`, `positions`, `members`, `member_publications`; `year`, FK, unique, cascade/nullOnDelete | Kompatibel tanpa perubahan (statis) |
| `2026_01_01_000003` | `work_programs`, `tasks`, `task_members`, `progress_adjustments`; enum 4 status tugas, decimal, unique pivot | Kompatibel tanpa perubahan (statis) |
| `2026_01_01_000004` | `activities`, `activity_schedules`, `activity_responsibles`; enum status via string, unique pivot | Kompatibel tanpa perubahan (statis) |
| `2026_01_01_000005` | `lpj_documents` (enum), `lpj_extractions` (JSON `raw_payload`), `lpj_committee_members`, `lpj_financial_items` | Kompatibel tanpa perubahan (statis); JSON perlu verifikasi runtime |
| `2026_01_01_000006` | `financial_categories`, `financial_transactions`, `financial_attachments`; enum income/expense, unique (name,type), cascade | Kompatibel tanpa perubahan (statis) |
| `2026_01_01_000007` | `evaluations`, `reports` (JSON `parameters`), `public_contents`, `audit_logs` (JSON `old_values`/`new_values`) | Kompatibel tanpa perubahan (statis); JSON perlu verifikasi runtime |
| `2026_12_19_000001` | `work_programs`: tambah `objective`, `target`, `division_id` nullable FK restrict | Kompatibel secara sintaks; `down()` menghapus kolom tanpa guard |
| `2026_12_19_000002` | `lpj_documents`: `parent_document_id`, `revision_number`, unique `(parent_document_id, revision_number)`, `enum(...)->change()` 5 nilai, kolom review/reject | Kompatibel statis; `->change()` enum dan partial DDL perlu verifikasi runtime |
| `2026_12_19_000003` | buat `lpj_document_versions`, unique, FK restrict, backfill dari `lpj_documents`, validasi jumlah | Kompatibel statis; backfill perlu uji data legacy |
| `2026_12_19_000004` | `organization_profiles`: JSON `draft_payload`, draft/publish columns, FK `published_by`, backfill publish legacy, rollback guard draft | Kompatibel statis; `Schema::getForeignKeys` dan backfill perlu uji runtime |
| `2026_12_19_000005` | `reports`: tambah `format` string(10) default `json` | Kompatibel statis; `down()` menghapus kolom tanpa guard |
| `2026_12_19_000006` | 2 trigger append-only `audit_logs` (`SIGNAL SQLSTATE '45000'`) | Kompatibel statis; pembuatan trigger perlu uji runtime |
| `2026_12_19_000007` | 4 trigger imutabilitas LPJ (`SIGNAL SQLSTATE '45000'`, `IF ... THEN SIGNAL ... END IF`) | Kompatibel statis; pembuatan trigger perlu uji runtime |

**Catatan dependency/urutan:** urutan migration benar secara dependensi: `roles/admins` → `organization/members` → `work_programs/tasks` → `activities` → `lpj_documents` → `financial` → `governance/audit_logs` → remediasi `000001–000007`. `000002` menambah kolom dan FK ke `lpj_documents` (self-reference) dan `admins`; `000003` mereferensikan `lpj_documents` dan `admins`; `000004` mereferensikan `admins`; `000006`/`000007` membutuhkan tabel `audit_logs`, `lpj_documents`, `lpj_document_versions` yang sudah ada. Tidak ada foreign key lintas database.

**Catatan khusus:**

- `$table->json(...)` pada Laravel/MariaDB dikompilasi menjadi tipe `json`. Di MariaDB 10.4.3+, `JSON` adalah alias `LONGTEXT` dengan constraint `json_valid`; aplikasi hanya memakai cast `array` Eloquent (`json_encode`/`json_decode`), tidak ada query `JSON_EXTRACT`, `whereJson*`, atau operator JSON MySQL-8-only. Ini kompatibel secara statis.
- `$table->enum(...)->change()` di `000002` (baris 20–22) dikompilasi menjadi `ALTER TABLE ... MODIFY ... ENUM(...)`. Nilai lama (`uploaded`, `extracted`, `verified`, `rejected`) semuanya termasuk dalam daftar baru, sehingga nilai lama tetap valid. Bagian `down()` (baris 77–94) mengembalikan enum ke 4 nilai setelah guard memastikan tidak ada status/metadata `reviewed` atau relasi revisi.
- `$table->year()` dan `enum` dengan string berspasi (status tugas berbahasa Indonesia) didukung MariaDB 10.4; perlu uji runtime dengan strict mode.
- `000004` memakai `Schema::getForeignKeys('organization_profiles')`. Laravel 12 (`MySqlGrammar::compileForeignKeys`, yang diwarisi `MariaDbGrammar` skema) menjalankan query ke `information_schema.key_column_usage` dan `information_schema.referential_constraints`. Kolom yang dipakai tersedia di MariaDB 10.4; tetap perlu uji runtime karena tidak dieksekusi di audit ini.
- `000003` memakai `DB::raw('COALESCE(d.revision_number, 1)')` pada kondisi join backfill; sintaks `LEFT JOIN ... ON ... AND ... = COALESCE(...)` didukung MariaDB.
- Keunikan `(parent_document_id, revision_number)` dengan `parent_document_id` nullable: InnoDB/MariaDB mengizinkan banyak `NULL` pada unique index, sehingga banyak dokumen root dengan `parent_document_id = NULL` dan `revision_number = 1` tetap valid — sesuai desain versioning.

### Temuan

| ID | File dan lokasi | Kondisi aktual | Dampak | Prioritas | Rekomendasi | Status verifikasi |
|---|---|---|---|---|---|---|
| MIG-01 | `database/migrations/0001_01_01_000000` s.d. `2026_01_01_000007` | 10 migration awal hanya memakai schema builder Laravel; tipe string/text/timestamp/date/dateTime/decimal/year/enum/json dan FK/index/unique standar | Belum ada eksekusi langsung pada MariaDB; tidak ada sintaks MySQL-8-only yang terlihat | Sedang | Jalankan fresh migrate pada MariaDB 10.4.32 terisolasi; bandingkan `SHOW CREATE TABLE` dan `information_schema` dengan ekspektasi | PARTIALLY VERIFIED |
| MIG-02 | `database/migrations/2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php:12–28,77–94` | `enum('verification_status', [...])->change()` dari 4 menjadi 5 nilai; Laravel mengompilasi `MODIFY`/`CHANGE`; MariaDB mendukung perubahan ENUM | Jika `ALTER` gagal/parsial, enum bisa berada di keadaan antara; rollback mengandalkan guard baris reviewed/rejected/revisi | Tinggi | Uji `000002` pada MariaDB (fresh + upgrade dari 4 nilai) dan uji rollback saat guard terpenuhi/tidak terpenuhi | PARTIALLY VERIFIED |
| MIG-03 | `database/migrations/2026_12_19_000001`, `000002`, `000005` | Tidak ada pengecekan `hasColumn`/idempotensi; MariaDB/MySQL melakukan implicit commit per DDL, sehingga kegagalan di tengah `Schema::table` dapat meninggalkan kolom/FK/index parsial; menjalankan ulang dapat gagal `Duplicate column` | Pemulihan kegagalan parsial sulit; memerlukan restore backup atau koreksi manual | Sedang | Pertahankan backup wajib; tambahkan guard idempotensi hanya jika disetujui; dokumentasikan prosedur pemulihan DDL parsial khusus MariaDB | VERIFIED |
| MIG-04 | `database/migrations/2026_01_01_000005:36`, `2026_01_01_000007:28,54–55`, `2026_12_19_000004:22` | Kolom JSON: `lpj_extractions.raw_payload`, `reports.parameters`, `audit_logs.old_values/new_values`, `organization_profiles.draft_payload`; model memakai cast `array`; tidak ada query JSON khusus MySQL | Di MariaDB 10.4 JSON adalah alias LONGTEXT + validasi `json_valid`; perbedaan penyimpanan tidak memengaruhi kontrak API jika tidak ada query JSON native | Sedang | Uji insert/update/select nilai JSON (termasuk unicode dan array kosong) pada MariaDB 10.4.32 | PARTIALLY VERIFIED |
| MIG-05 | `database/migrations/2026_12_19_000003_create_lpj_document_versions_table.php:12–83` | Membuat tabel versi dengan FK restrict + unique `(lpj_document_id, revision_number)`; backfill `chunkById` idempoten per baris; validasi `expectedCount` vs `actualCount` dan `missingCount` via `COALESCE` join | Backfill gagal jika data `lpj_documents` tidak konsisten (mis. `uploaded_by` tidak valid, `original_filename`/`file_type` null); migrasi sengaja tidak drop tabel | Tinggi | Uji dengan salinan data legacy berisi dokumen uploaded/extracted/verified/rejected dan data tidak lengkap; verifikasi hasil backfill 1:1 | PARTIALLY VERIFIED |
| MIG-06 | `database/migrations/2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table.php:12–131` | Menambah kolom hanya yang belum ada; memeriksa FK via `Schema::getForeignKeys` (query `information_schema`); backfill profil legacy; rollback guard draft | `getForeignKeys` belum diuji pada MariaDB 10.4; backfill mengubah status publikasi data legacy | Tinggi | Uji fresh + upgrade + retry parsial pada MariaDB; verifikasi hasil `getForeignKeys` dan backfill | PARTIALLY VERIFIED |
| MIG-07 | `database/migrations/2026_12_19_000001`, `2026_12_19_000005` | `000001` menambah kolom nullable + FK restrict; `000005` menambah `format` default `json`; keduanya `down()` menghapus kolom tanpa guard | Kehilangan data objective/target/division_id atau format laporan (mis. `pdf`/`docx`) jika rollback dijalankan tanpa backup | Sedang | Tambahkan guard rollback atau dokumentasikan sebagai destruktif dengan backup wajib; uji `down()` pada database sementara | VERIFIED |
| MIG-08 | `database/migrations/2026_01_01_000001`–`000007` | FK/index/unique/cascade/restrict konsisten dengan aturan bisnis; tidak ada FK yang menunjuk schema lain; `restrictOnDelete` pada data master, `cascadeOnDelete` pada anak yang memang milik parent | Perlu verifikasi bahwa MariaDB InnoDB menegakkan seluruh constraint dengan nama dan aksi yang sama | Sedang | Audit `information_schema.REFERENTIAL_CONSTRAINTS` dan `STATISTICS` setelah migrate pada MariaDB | PARTIALLY VERIFIED |

---

## 5. Hasil Audit Trigger dan SQLSTATE

**Enam trigger yang diperiksa (didefinisikan di `2026_12_19_000006` dan `2026_12_19_000007`):**

1. `audit_logs_prevent_update` — `BEFORE UPDATE ON audit_logs` → `SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs are append-only and cannot be updated'`.
2. `audit_logs_prevent_delete` — `BEFORE DELETE ON audit_logs` → `SIGNAL SQLSTATE '45000' ... cannot be deleted`.
3. `lpj_documents_prevent_verified_update` — `BEFORE UPDATE ON lpj_documents` → `BEGIN IF OLD.verification_status = 'verified' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'verified LPJ documents are immutable'; END IF; END`.
4. `lpj_documents_prevent_verified_delete` — `BEFORE DELETE ON lpj_documents` → `BEGIN IF OLD.verification_status = 'verified' THEN SIGNAL SQLSTATE '45000' ... cannot be deleted; END IF; END`.
5. `lpj_document_versions_prevent_update` — `BEFORE UPDATE ON lpj_document_versions` → `SIGNAL SQLSTATE '45000' ...`.
6. `lpj_document_versions_prevent_delete` — `BEFORE DELETE ON lpj_document_versions` → `SIGNAL SQLSTATE '45000' ...`.

**Analisis sintaks dan perilaku statis:**

- `CREATE TRIGGER ... BEFORE UPDATE/DELETE ... FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '...'` adalah sintaks sah MariaDB 10.4 (dan MySQL 5.7+/8.0). `SIGNAL` dengan `SQLSTATE` dan `MESSAGE_TEXT` didukung MariaDB.
- Trigger multi-statement `BEGIN IF ... THEN SIGNAL ...; END IF; END` tanpa `DELIMITER` dapat dikirim melalui `DB::unprepared()` sebagai satu string statement; klien PDO tidak memecah isi `BEGIN ... END` trigger. Perilaku ini perlu diverifikasi pada MariaDB karena bergantung pada koneksi/driver.
- `DROP TRIGGER IF EXISTS` didukung MariaDB.
- Verifikasi keberadaan trigger memakai `information_schema.TRIGGERS` dengan `TRIGGER_SCHEMA = DB::connection()->getDatabaseName()` dan `TRIGGER_NAME`. Kolom tersebut ada di MariaDB 10.4; nama tabel `TRIGGERS` huruf besar perlu diuji pada konfigurasi `lower_case_table_names` Windows.
- Semua migrasi trigger menggulung kembali (best-effort `DROP TRIGGER IF EXISTS`) bila pembuatan gagal sebagian; trigger yang sudah ada didrop lebih dahulu sebelum dibuat ulang. Ini membuat retry relatif aman, tetapi ada jendela waktu di mana proteksi trigger tidak aktif sampai migrasi selesai.
- `SIGNAL SQLSTATE '45000'` akan muncul ke aplikasi sebagai `QueryException` dengan SQLSTATE `45000`, bukan `23000`. `bootstrap/app.php` tidak memiliki pemetaan khusus untuk `45000`; pelanggaran yang lolos dari pengecekan aplikasi akan menjadi respons error 500. Ini bukan masalah kompatibilitas MariaDB, melainkan perilaku error handling yang perlu diputuskan.
- Batasan yang tetap berlaku di MariaDB: trigger `BEFORE DELETE` tidak terpicu oleh `TRUNCATE TABLE`; akun database dengan hak `DROP`/`TRIGGER`/`SUPER` dapat melewati/menghapus proteksi. Ini sudah dicatat di `docs/deployment.md` bagian 9.
- Prinsip bisnis append-only audit log dan imutabilitas LPJ terverifikasi tetap dipertahankan secara statis oleh trigger di kedua driver (MySQL/MariaDB dan SQLite).

### Temuan

| ID | File dan lokasi | Kondisi aktual | Dampak | Prioritas | Rekomendasi | Status verifikasi |
|---|---|---|---|---|---|---|
| TRG-01 | `database/migrations/2026_12_19_000006_add_audit_log_append_only_triggers.php:15–23,58–88` | 2 trigger `BEFORE UPDATE/DELETE` pada `audit_logs` memakai `SIGNAL SQLSTATE '45000'`; `down()` menghapus trigger; verifikasi via `information_schema.TRIGGERS` | Belum diuji pada MariaDB; jika trigger gagal dibuat, append-only hanya bergantung pada lapisan aplikasi | Tinggi | Uji `UPDATE`/`DELETE` langsung sebagai user aplikasi pada MariaDB sementara dan pastikan error `SQLSTATE 45000`; uji juga `INSERT` tetap berhasil | PARTIALLY VERIFIED |
| TRG-02 | `database/migrations/2026_12_19_000007_add_lpj_immutability_triggers.php:17–31,72–116` | 4 trigger LPJ/versi dengan `IF OLD.verification_status = 'verified' THEN SIGNAL ...`; `down()` menghapus semua trigger | Belum diuji pada MariaDB; perubahan/penghapusan LPJ terverifikasi dan versi harus tetap ditolak | Tinggi | Uji semua 6 trigger (`UPDATE`/`DELETE`) pada dokumen verified vs non-verified dan versi, plus `INSERT` revisi baru | PARTIALLY VERIFIED |
| TRG-03 | `database/migrations/2026_12_19_000006:39–55`, `000007:53–69`; konfigurasi server MariaDB | Pembuatan trigger memerlukan hak `TRIGGER`; dengan binary logging aktif, kebijakan `log_bin_trust_function_creators`/hak `SUPER` dapat memengaruhi `CREATE TRIGGER`; perilaku aktual tidak diuji | Migrasi bisa gagal dengan error hak akses; trigger parsial dibersihkan sehingga proteksi tidak aktif sampai diperbaiki | Tinggi | Uji pada MariaDB terisolasi dengan akun aplikasi berhak `TRIGGER` dan tanpa `SUPER`; catat `@@log_bin`, `@@log_bin_trust_function_creators`; tetapkan kebijakan hak akses minimum | BLOCKED |
| TRG-04 | `tests/Feature/MigrationSafetyTest.php:291–460`; seluruh test default SQLite | Test trigger yang berjalan hanya menguji trigger SQLite (`RAISE(ABORT)`/`sqlite_master`); tidak ada test yang mengeksekusi trigger MySQL/MariaDB (`SIGNAL`) | Keberhasilan test SQLite tidak membuktikan trigger MariaDB bekerja | Tinggi | Tambahkan integration test MariaDB yang mengeksekusi trigger nyata dan memeriksa SQLSTATE 45000 serta pesan | VERIFIED |
| TRG-05 | `bootstrap/app.php:8–18`; `app/Services/LpjService.php`, `AuditLogService.php` | Tidak ada pemetaan `QueryException` SQLSTATE `45000` menjadi error terkontrol (403/409/422); pelanggaran trigger yang lolos akan menjadi 500 | Pengalaman error tidak konsisten; namun trigger adalah lapisan pertahanan terakhir, bukan jalur normal | Rendah | Pertimbangkan pemetaan exception trigger di handler setelah audit disetujui; pastikan tidak mengubah kontrak status code yang disepakati | VERIFIED |

---

## 6. Hasil Audit Transaction dan Concurrency

**Inventaris penggunaan:** seluruh `DB::transaction()` berada di service layer (`ActivityService`, `AdminService`, `DivisionService`, `EvaluationService`, `FinanceService`, `LpjService`, `MediaService`, `MemberService`, `OrganizationProfileService`, `PositionService`, `ProgressService`, `PublicContentService`, `ReportService`, `TaskService`, `WorkProgramService`). `lockForUpdate()` digunakan di `AdminService`, `DivisionService`, `FinanceService`, `LpjService`, `TaskService`. Tidak ada penggunaan `sharedLock()`.

**Titik kritis yang diperiksa:**

- **C-01/M-07 Perlindungan Sekretaris aktif terakhir** — `app/Services/AdminService.php:124–197`:
  - `update()` dan `deactivate()` mengunci baris admin target (`lockForUpdate()`).
  - `assertAnotherActiveSecretaryExists()` mengunci baris `Role` target (`Role::query()->whereKey(...)->lockForUpdate()`) lalu mengunci seluruh admin aktif lain dengan role yang sama (`lockForUpdate()->pluck('id')`).
  - Jika tidak ada Sekretaris aktif lain, operasi ditolak dengan `RuntimeException`.
  - Secara statis, penguncian baris role bersama ini menyerialkan perubahan yang dapat mengurangi kapasitas Sekretaris pada InnoDB. Urutan lock (admin target → role → admin lain) konsisten antar operasi. Namun uji balapan nyata belum dijalankan pada MariaDB; test SQLite bersifat sekuensial.
- **M-02 Pembuatan revisi LPJ** — `app/Services/LpjService.php:387–457`:
  - `revise()` mengunci baris parent (`LpjDocument::whereKey(...)->lockForUpdate()`) lalu memeriksa revisi yang sudah ada sebelum membuat dokumen revisi + versi.
  - Ada unique constraint `(parent_document_id, revision_number)` (`000002:19`) sebagai pengaman terakhir; `catch` memetakan `QueryException` duplicate (`errorInfo[1] === 1062` atau pesan `Duplicate entry`/`UNIQUE constraint failed`) menjadi `RuntimeException`.
  - Kode error `1062` dan pesan `Duplicate entry` konsisten dengan MySQL/MariaDB InnoDB. Perlu verifikasi runtime.
- **M-03 Konsistensi kategori keuangan** — `app/Services/FinanceService.php:55–98,147–190,333–345`:
  - `updateCategory()` dan `deleteCategory()` mengunci baris kategori (`lockForUpdate()`) lalu memeriksa transaksi terkait sebelum mengubah tipe/menghapus.
  - Transaksi keuangan mengunci baris transaksi saat update; `assertCategoryMatchesType()` mengunci kategori saat validasi.
  - Kesimpulan statis: alur locking + FK restrict (`financial_transactions.category_id`) menjaga konsistensi; belum diuji balapan pada MariaDB.
- **F-05 Verifikasi/penolakan tugas** — `app/Services/TaskService.php:73–123`:
  - `verify()` dan `reject()` mengunci baris tugas (`lockForUpdate()`), memeriksa status harus `Menunggu Verifikasi`.
  - `verify()` mengubah status ke `Selesai` dan menyimpan `verified_at`/`verified_by`; `reject()` mewajibkan alasan tidak kosong, mengembalikan status ke `Sedang Dikerjakan`, dan mengosongkan `verified_at`/`verified_by`. Audit log mencatat `rejection_reason`.
  - Di dalam transaksi yang sama, `ProgressService::recalculate()` dijalankan.
- **F-06 Transaksi keuangan** — `app/Services/FinanceService.php:124–245`:
  - Create/update/delete transaksi dan attachment dibungkus `DB::transaction()`; file fisik dihapus di luar/di dalam alur dengan kompensasi `PrivateFile::delete` pada kegagalan.
  - Saldo dihitung `totalIncome - totalExpense` pada `summary()` (`baris 269–320`), bukan disimpan sebagai kolom saldo. Rumus `COALESCE(SUM(CASE ...))` kompatibel MariaDB.
- **Progress sticky override** — `app/Services/ProgressService.php:16–65`:
  - `recalculate()` menghitung `auto_progress = completed/total * 100`, mempertahankan `final_progress` jika sudah ada `ProgressAdjustment` (sticky), dan menulis keduanya.
  - `adjustManually()` membuat baris `ProgressAdjustment` (menyimpan `auto_progress_value`, `adjusted_progress_value`, `reason`, `adjusted_by`) lalu mengubah `final_progress`.
- **Penanganan deadlock/lock timeout:** tidak ada retry `DB::transaction($callback, $attempts)` maupun pemetaan `1213`/`1205` di service atau `bootstrap/app.php`. Semua transaksi memakai default satu percobaan.
- **LPJ mutation tanpa row lock:** `extract()` (`LpjService.php:96–137`), `updateExtraction()` (`182–241`), `verify()` (`246–278`), dan `reject()` (`283–304`) memeriksa status dari model `$document` yang diberikan controller tanpa memuat ulang/mengunci baris `lpj_documents` di dalam transaksi. `reupload()` dan `revise()` sudah mengunci, tetapi empat operasi ini belum. Ini adalah celah concurrency yang sudah ada (bukan perbedaan MySQL/MariaDB), tetapi relevan pada InnoDB saat dua admin memproses dokumen yang sama.

### Temuan

| ID | File dan lokasi | Kondisi aktual | Dampak | Prioritas | Rekomendasi | Status verifikasi |
|---|---|---|---|---|---|---|
| TX-01 | `app/Services/AdminService.php:69–197` | Guard Sekretaris aktif terakhir mengunci baris `roles` lalu baris admin aktif lain dengan `lockForUpdate()` di dalam `DB::transaction()` | Secara statis menjaga invariant pada InnoDB; belum diuji dua transaksi bersamaan pada MariaDB; SQLite tidak membuktikan race | Tinggi | Uji konkurensi dua deactivation/perubahan role bersamaan pada MariaDB terisolasi; pastikan tepat satu gagal dan minimal satu Sekretaris aktif tersisa | PARTIALLY VERIFIED |
| TX-02 | `app/Services/LpjService.php:387–457,689–696`; `database/migrations/2026_12_19_000002:19` | `revise()` mengunci parent, memeriksa revisi, mengandalkan unique index dan memetakan error duplikat `1062`/`Duplicate entry` | Secara statis aman pada InnoDB; pengujian race nyata belum dilakukan | Tinggi | Uji dua request revisi paralel pada MariaDB; verifikasi hanya satu revisi tercipta, request lain mendapat error terkontrol, file yatim dibersihkan | PARTIALLY VERIFIED |
| TX-03 | `app/Services/LpjService.php:96–137,182–304` | `extract`, `updateExtraction`, `verify`, `reject` tidak memuat ulang/mengunci baris `lpj_documents` di dalam transaksi; status diperiksa dari model yang diberikan | Dua admin dapat memproses transisi status yang sama bersamaan; dapat terjadi konflik/error 45000 dari trigger atau status akhir tidak konsisten | Tinggi | Tambahkan `lockForUpdate()` dan pemeriksaan status pada baris terbaru untuk transisi LPJ; lakukan setelah persetujuan dengan tetap menjaga state machine/aturan bisnis | VERIFIED |
| TX-04 | `app/Services/TaskService.php:73–123`; `app/Services/ProgressService.php:16–32` | `verify`/`reject` mengunci task; `recalculate()` dipanggil di dalam transaksi tetapi tidak mengunci baris `work_programs`; `ProgressService::recalculate` membaca task dan menyimpan progress | Dua verifikasi task pada program yang sama dapat saling menimpa `auto_progress`/`final_progress` (lost update) | Tinggi | Kunci baris `work_programs` saat recalculation atau gunakan atomic aggregation; uji verifikasi paralel pada MariaDB | PARTIALLY VERIFIED |
| TX-05 | `app/Services/DivisionService.php:44–81` | `delete()` mengunci baris divisi, memeriksa relasi anggota/program, lalu memetakan FK error (`SQLSTATE 23000`, kode `1451`, pesan foreign key) ke `RuntimeException` | Secara statis sesuai InnoDB/MariaDB; belum diuji runtime | Sedang | Uji hapus divisi yang masih direferensikan bersamaan dengan insert anggota/program pada MariaDB | PARTIALLY VERIFIED |
| TX-06 | `app/Services/FinanceService.php:55–98,147–190,259–345` | Kategori dan transaksi dikunci dengan `lockForUpdate()`; FK restrict/cascade; agregasi saldo memakai `COALESCE`/`CASE`, `DATE_FORMAT` untuk non-SQLite | Statis kompatibel MariaDB; query `DATE_FORMAT` + `GROUP BY period` dan locking belum diuji pada MariaDB | Sedang | Uji CRUD kategori/transaksi, constraint FK, dan summary pada MariaDB dengan strict mode | PARTIALLY VERIFIED |
| TX-07 | `bootstrap/app.php:8–18`; seluruh `DB::transaction()` | Tidak ada retry `DB::transaction($callback, $attempts)` untuk deadlock (MariaDB 1213/SQLSTATE 40001) atau lock wait timeout (1205), dan tidak ada pemetaan exception tersebut | Di bawah concurrency nyata, deadlock dapat menghasilkan HTTP 500 dan pengalaman pengguna buruk | Sedang | Evaluasi retry terbatas untuk deadlock pada operasi yang idempoten dan pemetaan error terstruktur; jangan menelan error secara membabi buta | VERIFIED |
| TX-08 | `tests/Feature/MySqlSmokeTest.php:63–77`; test suite SQLite | Smoke test membungkus alur dalam satu transaksi dan rollback data; SQLite default tidak menguji `lockForUpdate`/race | Tidak ada bukti concurrency MariaDB; smoke test tidak boleh dijalankan pada database pengguna | Tinggi | Buat test konkurensi MariaDB terpisah dengan koneksi/transaksi terpisah dan schema sementara | VERIFIED |
| TX-09 | `app/Services/ProgressService.php:34–65` | `adjustManually()` tidak mengunci baris `work_programs`; `recalculate()` juga tidak mengunci; pengecekan `progressAdjustments()->exists()` dan penulisan `final_progress` dapat berbalapan | Sticky override dapat tertimpa oleh recalculate yang membaca kondisi sebelum adjustment commit; nilai `auto_progress_value` pada riwayat adjustment bisa basi | Tinggi | Kunci baris program kerja pada `recalculate`/`adjustManually` dalam satu urutan lock yang konsisten; pertahankan riwayat adjustment append-only | VERIFIED |

---

## 7. Hasil Audit Backfill dan Rollback

### 7.1 Backfill

1. **`lpj_document_versions` (`2026_12_19_000003:29–83`)**
   - Sumber: seluruh baris `lpj_documents` dengan `file_path IS NOT NULL`.
   - Nilai: `revision_number = (int) ($doc->revision_number ?? 1)`, metadata file dari dokumen, `revision_reason = null`, `created_at` dari dokumen atau `now()`.
   - Idempotensi: sebelum insert dicek `(lpj_document_id, revision_number)` sudah ada; `chunkById(100)` aman untuk data besar.
   - Validasi: `expectedCount` (dokumen dengan `file_path` non-null) harus sama dengan `actualCount` (jumlah baris tabel versi) dan `missingCount = 0` via left join `COALESCE(d.revision_number, 1)`.
   - Risiko: `actualCount` menghitung **semua** baris versi. Jika tabel pernah berisi baris tambahan (mis. percobaan sebelumnya atau data revisi yang tidak sinkron), validasi gagal dan migrasi berhenti tanpa drop tabel (disengaja). Jika `uploaded_by` menunjuk admin yang sudah tidak ada (seharusnya dicegah FK lama) atau `original_filename`/`file_type` null pada data legacy yang tidak valid, insert gagal. `created_at` dari dokumen dapat null; fallback `now()`.
   - Strategi aman: backup penuh + uji pada snapshot legacy; jalankan, periksa jumlah `lpj_documents(file_path not null)` vs `lpj_document_versions`; bila validasi gagal, perbaiki data dan ulangi (tidak perlu drop tabel).
2. **`organization_profiles` (`2026_12_19_000004:45–89`)**
   - Kolom baru ditambah hanya yang belum ada; FK `published_by` dibuat jika belum ada (memakai `Schema::getForeignKeys`).
   - Backfill memilih baris legacy `draft_payload IS NULL AND draft_logo_path IS NULL` dan menetapkan `is_published = true`, `published_at` dari `updated_at`/`created_at`/`now()`, `published_by` dari `updated_by` bila ada.
   - Validasi memastikan total baris tidak berubah dan semua profil legacy terbit.
   - Risiko: seluruh profil legacy dianggap terbit; tidak ada konsep draft pada skema lama, sehingga ini konsisten dengan transisi, tetapi harus diuji bahwa draft baru (dengan `draft_payload` non-null) tetap tidak tampil di publik. `published_by` dapat tetap NULL jika `updated_by` NULL; FK nullable mengizinkan.
3. **`work_programs.division_id` (`2026_12_19_000001`)**
   - Kolom ditambah nullable dengan FK `restrictOnDelete`; tidak ada backfill otomatis. Program kerja lama tetap `NULL`.
   - Strategi backfill manual ada di `docs/deployment.md` bagian 7 (update dalam transaksi setelah backup, verifikasi `COUNT(*) ... WHERE division_id IS NULL = 0`, perubahan ke `NOT NULL` memerlukan migration terpisah yang disetujui).
   - Risiko: laporan/filter yang mengasumsikan `division_id` selalu terisi harus menangani `NULL` sampai backfill selesai. Aturan bisnis tidak berubah.

### 7.2 Rollback dan Recovery

- `000002` `down()` (`baris 31–95`) menolak rollback bila ada LPJ berstatus/metadata `reviewed`, metadata penolakan (`rejection_reason`/`rejected_at`/`rejected_by`), atau dokumen revisi (`parent_document_id` non-null). Jika lolos, kolom dihapus dan enum dikembalikan ke 4 nilai.
- `000003` `down()` (`baris 86–102`) menolak drop tabel bila ada baris riwayat versi.
- `000004` `down()` (`baris 92–115`) menolak rollback bila masih ada draft (`draft_payload`/`draft_logo_path` non-null); jika lolos, menghapus kolom publish/draft.
- `000001` `down()` menghapus `objective`, `target`, `division_id` tanpa guard; `000005` `down()` menghapus `format` tanpa guard; `000006`/`000007` `down()` menghapus trigger proteksi (sesuai desain rollback).
- `docs/deployment.md` sudah memuat runbook backup/restore, urutan rollback, dan daftar risiko; namun seluruhnya masih berorientasi staging MySQL 8.0+ dan belum diuji pada MariaDB.
- DDL MariaDB/MySQL melakukan implicit commit; Laravel tidak membungkus migrasi DDL dalam satu transaksi rollback. Kegagalan parsial pada `000001`/`000002`/`000005` harus dipulihkan dari backup atau koreksi manual; `000003`/`000004`/`000006`/`000007` relatif idempoten.

### Temuan

| ID | File dan lokasi | Kondisi aktual | Dampak | Prioritas | Rekomendasi | Status verifikasi |
|---|---|---|---|---|---|---|
| BF-01 | `database/migrations/2026_12_19_000003_create_lpj_document_versions_table.php:29–83` | Backfill 1 baris versi per dokumen ber-`file_path`; idempoten per `(lpj_document_id, revision_number)`; validasi ketat `actualCount`/`missingCount`; gagal tanpa drop tabel | Data legacy tidak konsisten dapat menggagalkan migrasi; data besar diuji per chunk | Tinggi | Uji dengan snapshot legacy pada MariaDB terisolasi; verifikasi hasil 1:1 dan jalankan ulang setelah kegagalan buatan | PARTIALLY VERIFIED |
| BF-02 | `database/migrations/2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table.php:45–89` | Backfill menandai semua profil legacy tanpa draft sebagai `is_published = true` dan mengisi `published_at`/`published_by` | Profil legacy otomatis tampil publik; draft baru tetap terlindungi; perlu verifikasi aturan "draft tidak tampil publik" | Tinggi | Uji upgrade dari skema legacy: pastikan profil legacy terbit, draft baru tidak tampil, dan rollback menolak jika draft ada | PARTIALLY VERIFIED |
| BF-03 | `database/migrations/2026_12_19_000001:12–15`; `docs/deployment.md` bagian 7 | `work_programs.division_id` nullable tanpa backfill otomatis; prosedur backfill manual terdokumentasi | Program kerja lama tetap tanpa divisi sampai backfill manual; laporan/filter harus toleran NULL | Sedang | Jalankan backfill manual terverifikasi dalam transaksi setelah backup; verifikasi count NULL = 0 sebelum mempertimbangkan `NOT NULL` | VERIFIED |
| BF-04 | `database/migrations/2026_12_19_000002:31–95`, `000003:86–102`, `000004:92–115` | Guard rollback melindungi metadata reviewed/rejected/revisi LPJ, riwayat versi, dan draft profil | Mencegah kehilangan data tidak disengaja saat rollback | Tinggi | Uji `down()` pada database sementara: kondisi berisi data ditolak, kondisi kosong berhasil, enum kembali 4 nilai | VERIFIED |
| BF-05 | `database/migrations/2026_12_19_000001:18–24`, `000005:18–23`, `000006:58–62`, `000007:72–77` | `down()` `000001`/`000005` menghapus kolom tanpa guard; `000006`/`000007` menghapus trigger proteksi | Rollback dapat menghapus objective/target/divisi atau format laporan secara permanen; proteksi DB nonaktif setelah rollback trigger | Sedang | Wajibkan backup/ekspor sebelum rollback; pertimbangkan guard tambahan untuk `000001`/`000005`; dokumentasikan bahwa rollback trigger hanya untuk versi aplikasi lama yang disetujui | VERIFIED |
| BF-06 | `docs/deployment.md` bagian 3, 6, 8, 9, 10 | Prosedur backup (`mysqldump`), restore, partial-DDL recovery, dan checklist staging tersedia, tetapi belum diuji pada MariaDB; tool dump MariaDB (`mariadb-dump`/`mysqldump`) dan perilaku trigger/restore belum terbukti | Recovery belum terverifikasi; risiko kehilangan data jika rollback/restore salah prosedur | Tinggi | Jalankan backup/restore rehearsal dan skenario kegagalan parsial pada MariaDB terisolasi; perbarui runbook setelah hasil aktual | BLOCKED |

---

## 8. Hasil Audit Laravel Backend

**Cakupan yang diperiksa:** controller (`app/Http/Controllers`), service (`app/Services`), model (`app/Models`), policy (`app/Policies`), middleware (`app/Http/Middleware/RoleMiddleware.php`), form request (`app/Http/Requests`), route (`routes/web.php`), bootstrap (`bootstrap/app.php`), serta test (`tests/`).

**Hasil pencarian query/SQL spesifik:**

- Tidak ditemukan `whereJson*`, `JSON_EXTRACT`, `json_extract`, `FIELD()`, `FIND_IN_SET`, `REGEXP`/`RLIKE`, `STRAIGHT_JOIN`, `LOCK IN SHARE MODE`, `ON DUPLICATE KEY`, atau fungsi khusus MySQL 8 seperti `JSON_TABLE`/`REGEXP_LIKE`/CTE/window function.
- `selectRaw`/`DB::raw` yang ada:
  - `DashboardService.php:25` — `select('status', DB::raw('COUNT(*) as total'))`.
  - `PublicWebsiteService.php:86` — `select('generation', DB::raw('COUNT(*) as total'))`.
  - `FinanceService.php:269–302` — `COALESCE(SUM(CASE WHEN type = ... THEN ... ELSE 0 END), 0)`, `COUNT(*)`, dan `DATE_FORMAT(transaction_date, '%Y-%m') as period` untuk driver non-SQLite; `groupBy('period')`.
  - `migrations/000003:67` — `DB::raw('COALESCE(d.revision_number, 1)')`.
  - `migrations/000006:75`, `000007:103` — query `information_schema.TRIGGERS`.
- Semua ekspresi di atas didukung MariaDB 10.4. `DATE_FORMAT` dan alias `period` pada `GROUP BY`/`ORDER BY` adalah perilaku umum MySQL/MariaDB; perlu uji runtime dengan `ONLY_FULL_GROUP_BY` aktif.
- `whereDate()` dipakai di beberapa service (`FinanceService`, `AuditLogQueryService`, `EvaluationService`, `ReportService`); grammar Laravel mengompilasi ini ke ekspresi `date(kolom)` yang didukung MariaDB.
- Cast JSON Eloquent (`array`) ada di `AuditLog`, `LpjExtraction`, `OrganizationProfile`, `Report`; tidak ada penggunaan operator JSON native.
- Otorisasi tetap Policy + Service Layer: `policies` (`AdminPolicy`, `AuditLogPolicy`, `OperationalPolicy`), middleware `role`, dan route group `auth` + `role:ketua,sekretaris`/`role:sekretaris` (`routes/web.php:44–87`). Tidak ada perubahan aturan bisnis yang diusulkan. Tidak ditemukan ketergantungan database-specific pada controller/policy/middleware/form request.
- Pemeriksaan grammar Laravel 12: `Schema\Grammars\MariaDbGrammar` memiliki penanganan `compileRenameColumn` untuk MariaDB `< 10.5.2` dan `typeUuid` untuk `< 10.7.0`; migration ORBIT tidak memakai rename column atau UUID, sehingga jalur tersebut tidak terpicu. `MariaDbGrammar::wrapJsonSelector` memakai `json_value` (didukung MariaDB 10.2.3+) tetapi tidak dipanggil oleh kode aplikasi karena tidak ada query JSON selector.
- `MySqlSmokeTest` hanya satu test (`test_mysql_smoke_covers_core_flows_and_rolls_back_test_data`) dan hardcoded ke koneksi `mysql` + database `orbit`; tidak mencakup trigger yang dibuat migration? (test memverifikasi alur inti dan rollback data; pengujian trigger ada di test lain berbasis SQLite). Perlu diperluas/dipisahkan untuk MariaDB terisolasi.
- `docs/deployment.md`, `docs/architecture.md`, `docs/database.md`, dan dokumen lain masih menyebut target MySQL 8.0+; belum ada dokumentasi resmi Laragon + MariaDB.

### Temuan

| ID | File dan lokasi | Kondisi aktual | Dampak | Prioritas | Rekomendasi | Status verifikasi |
|---|---|---|---|---|---|---|
| BE-01 | `app/Services/DashboardService.php:25`, `PublicWebsiteService.php:86`, `FinanceService.php:259–320`, `AuditLogQueryService.php:19–20`, `EvaluationService.php:28–29`, `ReportService.php:36–37,251–282`, `migrations/000003:67` | Tidak ditemukan sintaks SQL khusus MySQL 8; semua `DB::raw`/`selectRaw` memakai fungsi standar (`COUNT`, `COALESCE`, `SUM`, `CASE`, `DATE_FORMAT`, `whereDate`) | Belum dieksekusi pada MariaDB; risiko rendah secara sintaks | Tinggi | Jalankan seluruh endpoint/path query pada MariaDB terisolasi dan bandingkan hasil dengan baseline SQLite | PARTIALLY VERIFIED |
| BE-02 | `app/Services/FinanceService.php:294–297`; `MySqlGrammar::compileForeignKeys`; `migrations/000006:75`, `000007:103` | `DATE_FORMAT`/alias `period` dipakai pada driver non-SQLite; query `information_schema` untuk trigger dan foreign key (via `Schema::getForeignKeys` pada `000004`) | Perbedaan kecil `information_schema`/`lower_case_table_names` Windows atau `ONLY_FULL_GROUP_BY` dapat muncul saat runtime | Sedang | Uji khusus `finance/summary`, migrasi `000004`, dan verifikasi trigger pada MariaDB 10.4.32 Windows | PARTIALLY VERIFIED |
| BE-03 | `routes/web.php:44–87`; `app/Policies/*`, `app/Http/Middleware/RoleMiddleware.php`, `app/Http/Requests/*` | Otorisasi Policy + middleware role; kontrak API, status code, validasi, dan aturan bisnis tidak bergantung pada fitur database tertentu | Tidak ada dampak langsung; tetap harus diregresi penuh | Rendah | Pertahankan; jalankan test suite penuh dan integration test otorisasi pada MariaDB | VERIFIED |
| BE-04 | `tests/Feature/MySqlSmokeTest.php:34–55,63–77` | Smoke test opt-in memeriksa koneksi `mysql`, database `orbit`, seluruh tabel InnoDB, semua migration `Ran`, lalu menjalankan alur inti dalam transaksi dan rollback | Tidak dapat langsung dipakai untuk `mariadb` tanpa penyesuaian asersi; berisiko jika diarahkan ke database development | Sedang | Tambahkan dukungan driver `mariadb`/schema uji terisolasi dan asersi `VERSION()` sesuai target; jangan arahkan ke DB pengguna | VERIFIED |
| BE-05 | `vendor/laravel/framework/src/Illuminate/Database/Schema/Grammars/MariaDbGrammar.php`; `config/database.php`; migration ORBIT | Laravel 12.77.0 punya jalur native MariaDB; fitur version-gated (`renameColumn` <10.5.2, `uuid` <10.7.0) tidak dipakai migration; `json` alias dan `enum` didukung MariaDB 10.4 | Secara statis kompatibel; perilaku aktual tetap harus dibuktikan | Sedang | Catat versi Laravel/PHP/MariaDB pada laporan pengujian; jangan mengandalkan asumsi dukungan framework | PARTIALLY VERIFIED |
| BE-06 | `docs/deployment.md:4–9,35,100–101,276–304`; dokumentasi terkait | Dokumentasi masih menetapkan target MySQL 8.0+ dan menyatakan MariaDB 10.4.32 belum terverifikasi | Panduan instalasi/rollout tidak sesuai arah distribusi Laragon + MariaDB | Rendah | Setelah pengujian lulus, perbarui dokumen sesuai bagian 7 prompt (tanpa mengubah requirement/design now) | VERIFIED |

---

## 9. Daftar Ketidakcocokan

**Tidak ada ketidakcocokan sintaks/SQL MariaDB yang terkonfirmasi pada audit statis ini.** Daftar berikut memisahkan hal yang berpotensi memerlukan perubahan atau perhatian dari yang sudah jelas kompatibel secara statis:

### 9.1 Tidak ada ketidakcocokan terkonfirmasi (kompatibel statis)
- Seluruh 17 migration memakai tipe dan API schema builder portabel Laravel; `enum`/`json`/`year`/`decimal`/FK/index/unique didukung MariaDB 10.4.
- Seluruh 6 trigger memakai `SIGNAL SQLSTATE '45000'` dan `IF ... THEN ... END IF` yang sah di MariaDB 10.4.
- Query mentah `COALESCE`, `CASE`, `SUM`, `COUNT`, `DATE_FORMAT`, `whereDate`, join subquery, dan `information_schema` kompatibel secara statis.
- `utf8mb4`/`utf8mb4_unicode_ci`, strict mode, `lockForUpdate()`, unique constraint, FK restrict/cascade, dan `DB::transaction()` didukung MariaDB InnoDB.

### 9.2 Memerlukan perubahan kecil / keputusan (bukan karena sintaks tidak kompatibel)
1. **Engine belum dipaksa InnoDB** (`config/database.php:59,79`) — set `engine => 'InnoDB'` untuk menjamin invariant locking/FK/trigger.
2. **Driver target** — putuskan penggunaan koneksi `mariadb` (disarankan setelah lulus uji) atau `mysql`; dokumentasikan tanpa mengubah `.env` sebelum persetujuan.
3. **Test harness** — `MySqlSmokeTest` hardcoded `mysql`/`orbit`; tambahkan jalur test MariaDB terisolasi.
4. **Deadlock handling** — pertimbangkan retry terbatas/pemetaan error 1213/1205 dan trigger `45000`.
5. **Locking celah concurrency** — `LpjService` (`extract`/`updateExtraction`/`verify`/`reject`) dan `ProgressService` (`recalculate`/`adjustManually`) belum mengunci baris relevan; ini bukan masalah kompatibilitas MariaDB, tetapi invariant bisnis lebih terjamin di InnoDB jika diperkuat.
6. **Rollback guard** — `000001`/`000005` belum memiliki guard data-loss; pertimbangkan guard atau prosedur backup wajib.
7. **Dokumentasi** — perbarui target MySQL 8.0+ menjadi Laragon + MariaDB setelah hasil uji aktual tersedia.

### 9.3 Belum terverifikasi / `BLOCKED`
- Eksekusi nyata seluruh migration, rollback, trigger/SIGNAL, hak akses `TRIGGER`/binary log, `information_schema` query, `enum->change()`, JSON di MariaDB 10.4.32.
- Uji konkurensi `lockForUpdate()`/unique constraint/FK/deadlock pada MariaDB InnoDB.
- Backup/restore rehearsal dan pemulihan kegagalan DDL parsial pada MariaDB.
- `MySqlSmokeTest` dan regression suite pada MariaDB (baseline SQLite: 211 passed, 1 skipped, 2076 assertions, 0 failed — bukan bukti MariaDB).

---

## 10. Daftar Perubahan yang Dibutuhkan

Semua perubahan di bawah ini **belum diimplementasikan** dan menunggu persetujuan setelah laporan audit.

| Prioritas | File / area | Perubahan yang diusulkan | Alasan | Dampak aturan bisnis |
|---|---|---|---|---|
| Wajib sebelum klaim kompatibel | `config/database.php` (`mysql` dan/atau `mariadb`) | Set `'engine' => 'InnoDB'` (dan pertimbangkan `'modes'` eksplisit atau pertahankan `strict => true`) | Menjamin seluruh tabel InnoDB untuk FK, locking, dan trigger | Tidak mengubah aturan bisnis; memperkuat integritas |
| Wajib sebelum klaim kompatibel | `tests/Feature/MySqlSmokeTest.php` atau test integration baru | Dukung koneksi `mariadb`/schema sementara terisolasi; verifikasi `VERSION()`, engine InnoDB, trigger nyata, `SQLSTATE 45000`; jangan hardcode `orbit` untuk test MariaDB | Bukti runtime MariaDB; mencegah salah target database pengguna | Tidak ada |
| Wajib sebelum klaim kompatibel | Infrastruktur pengujian (di luar repo) | Sediakan MariaDB 10.4.32 terisolasi dengan schema uji dan akun uji berhak `TRIGGER`; catat konfigurasi `log_bin`, `sql_mode`, `lower_case_table_names` | Semua pengujian runtime saat ini `BLOCKED` | Tidak ada |
| Tinggi | `app/Services/LpjService.php` | Tambahkan `lockForUpdate()` + reload status pada `extract`, `updateExtraction`, `verify`, `reject` | Menutup race condition transisi LPJ; menjaga state machine dan imutabilitas | Mempertahankan aturan LPJ; tidak ada perubahan kontrak API |
| Tinggi | `app/Services/ProgressService.php` | Kunci baris `work_programs` pada `recalculate`/`adjustManually` dengan urutan lock konsisten | Menjaga sticky override dan riwayat adjustment | Mempertahankan aturan progress otomatis + penyesuaian manual |
| Sedang | `bootstrap/app.php` / service layer | Pemetaan exception `QueryException` untuk SQLSTATE `45000`, deadlock `1213`, lock timeout `1205`; retry terbatas untuk deadlock | Error handling konsisten di MariaDB | Tidak mengubah kontrak status code yang disepakati; perlu review API |
| Sedang | `database/migrations/2026_12_19_000001`, `000005` (opsional) | Pertimbangkan guard rollback data-loss atau dokumentasi tegas; jangan ubah migration yang sudah `Ran` tanpa rencana migration baru | Mencegah kehilangan data saat rollback | Tidak mengubah aturan bisnis |
| Sedang | `docs/deployment.md`, `README.md`, `docs/architecture.md`, `docs/database.md`, `docs/api.md`, `docs/rules.md`, `docs/tasks.md`, `docs/final-audit-report.md`, `docs/final-consolidation-report.md` | Perbarui setelah bukti uji: Laragon + MariaDB, versi minimum terbukti, InnoDB, PHP/ekstensi, instalasi DB kosong, migrate, backup/restore (`mariadb-dump`/`mysqldump`), smoke test | Menyelaraskan dokumentasi dengan target distribusi | Tidak mengubah requirement/design; `docs/requirement.md` tetap Draft dan tidak diubah tanpa otorisasi |

**Tidak diperlukan perubahan pada:** aturan bisnis, kontrak API, Policy/authorization, validasi form request (PDF/DOCX max 10 MB tetap di `LpjFileFormat`/request), frontend, dependency composer, `phpunit.xml` default SQLite (kecuali menambah konfigurasi test opsional yang disepakati).

---

## 11. Rencana Pengujian

Prinsip: **jangan jalankan pengujian berisiko pada database pengguna/development**. Gunakan schema sementara terpisah (mis. `orbit_mariadb_audit`) pada instance MariaDB 10.4.32 terisolasi, akun uji khusus, dan **jangan mengubah `.env` pengguna**. Untuk menjalankan test, gunakan environment variable proses/CLI khusus test ( atau konfigurasi test terpisah yang disetujui), bukan menimpa `.env`.

| Tahap | Aktivitas | Kriteria lulus | Status saat ini |
|---|---|---|---|
| 1. Static Audit | Audit 17 migration, 6 trigger, query, transaksi, backfill/rollback, dokumentasi | Laporan ini selesai; tidak ada perubahan kode | **SELESAI (laporan ini)** |
| 2. Isolated MariaDB Test (prasyarat) | Sediakan MariaDB 10.4.32 di Laragon/instance terisolasi; buat schema `orbit_mariadb_audit` + user uji; catat `SELECT VERSION()`, `@@default_storage_engine`, `@@sql_mode`, `@@log_bin`, `@@log_bin_trust_function_creators`, `@@lower_case_table_names`; pastikan database pengguna tidak tersentuh | Server melaporkan versi MariaDB target; koneksi uji terpisah; tidak ada `.env` pengguna berubah | **BLOCKED** (biner MariaDB tidak ditemukan di Laragon; belum ada instance terisolasi) |
| 3. Migration Test | Jalankan seluruh 17 migration dari nol pada schema kosong; cek `migrate:status`, `SHOW CREATE TABLE`, `information_schema.TABLES/STATISTICS/REFERENTIAL_CONSTRAINTS/TRIGGERS`; uji upgrade dari snapshot legacy 10 migration; uji rollback hanya pada schema sementara; uji retry setelah kegagalan parsial `000003`/`000004`/trigger | Semua migration `Ran`; semua tabel InnoDB; 6 trigger ada; `enum`/JSON/`information_schema` sukses; rollback guard berfungsi; retry aman | **BELUM DIJALANKAN** |
| 4. Regression Test | Jalankan seluruh test suite SQLite; bandingkan dengan baseline `211 passed, 1 skipped, 2076 assertions, 0 failed`; jika jumlah test berubah, jelaskan alasannya dan pastikan tidak ada regresi | Tidak ada test gagal baru; selisih jumlah test terjelaskan | **BELUM DIJALANKAN ULANG** (baseline dari riwayat; tidak diklaim sebagai hasil audit ini) |
| 5. MariaDB Integration Test | Uji end-to-end pada schema sementara: authentication/authorization (Ketua read-only, Sekretaris operasional), CRUD seluruh modul, LPJ upload/ekstraksi/review/verify/reject/revise/versioning, verifikasi/penolakan tugas, transaksi & saldo keuangan, audit log append-only, 6 trigger (`SQLSTATE 45000`), concurrency (last-Secretary guard C-01/M-07, revisi LPJ M-02, kategori M-03, verifikasi tugas F-05, transaksi F-06, progress sticky), error handling DB, backup/restore | Semua skenario lulus dengan hasil aktual dicatat; concurrency membuktikan invariant; backup/restore berhasil; tidak ada data pengguna terpengaruh | **BELUM DIJALANKAN** |

**Skenario khusus yang wajib ada di Tahap 3/5:**
- Fresh install 17 migration; verifikasi urutan FK/unique/index dan tipe kolom hasil `SHOW CREATE TABLE` (bandingkan `enum`, `json`, `year`, `decimal`).
- Upgrade path: restore snapshot data legacy (10 migration) → jalankan `000001`–`000007` → verifikasi backfill `lpj_document_versions` 1:1, `organization_profiles` legacy published/draft baru unpublished, `work_programs.division_id` NULL sesuai prosedur.
- Rollback: `000002` ditolak saat ada reviewed/rejected/revisi; `000003` ditolak saat ada versi; `000004` ditolak saat ada draft; `down()` `000001`/`000005`/`000006`/`000007` hanya pada schema sementara setelah backup; migrate ulang setelah rollback yang aman.
- Trigger: `UPDATE`/`DELETE` `audit_logs` → `SQLSTATE 45000`; `INSERT` audit log sukses; `UPDATE`/`DELETE` `lpj_documents` berstatus `verified` ditolak; `UPDATE`/`DELETE` non-verified dan `INSERT` revisi baru diizinkan; `UPDATE`/`DELETE` `lpj_document_versions` ditolak; `TRUNCATE` tidak diuji sebagai jalur aplikasi (dan dibatasi hak akses).
- Concurrency: gunakan dua koneksi/klien terpisah pada MariaDB (bukan SQLite), skenario: dua deactivation Sekretaris aktif terakhir; dua revisi LPJ paralel; verifikasi vs reject dokumen yang sama; dua verifikasi tugas pada program yang sama; update kategori bersamaan dengan transaksi keuangan.
- Backup/restore: `mariadb-dump --single-transaction --routines --triggers --events` (atau `mysqldump` yang kompatibel) → restore ke schema sementara → bandingkan jumlah baris/trigger/checksum; backup direktori file privat (`storage/app/private`) terpisah.
- Smoke test: setelah lulus, jalankan `MySqlSmokeTest` yang telah disesuaikan pada schema sementara (bukan `orbit` development).

---

## 12. Risiko dan Batasan

### Batasan audit ini
- **Read-only:** tidak ada migration, rollback, DDL/DML, atau koneksi database yang dijalankan; tidak ada perubahan kode/konfigurasi.
- **Tidak ada MariaDB runtime:** biner Laragon yang ditemukan adalah MySQL 8.0.30; tidak ada MariaDB di `D:\laragon`. Semua klaim kompatibilitas MariaDB bersifat statis (`PARTIALLY VERIFIED`) atau `BLOCKED`.
- **SQLite bukan bukti:** test suite SQLite in-memory (termasuk test trigger dan rollback) tidak membuktikan perilaku DDL, `SIGNAL`, locking, FK, atau deadlock MariaDB.
- **Tidak ada pengujian concurrency nyata:** penilaian lock/race hanya berdasarkan inspeksi kode.
- **Dokumentasi requirement:** `docs/requirement.md` berstatus Draft dan tidak diubah; `docs/design.md` tidak diubah.

### Risiko data dan aturan bisnis
1. **Kehilangan data saat rollback:** `000001` dan `000005` menghapus kolom tanpa guard; rollback `000002`–`000007` mengandalkan backup; trigger dihapus saat rollback `000006`/`000007`.
2. **Backfill profil legacy:** `000004` menerbitkan semua profil lama; pastikan tidak ada profil yang seharusnya tetap draft (skema lama tidak punya konsep draft) dan draft baru tetap tersembunyi.
3. **Backfill versi LPJ:** data legacy tidak lengkap dapat menggagalkan migrasi; tabel tidak di-drop otomatis, tetapi dibutuhkan koreksi data.
4. **Concurrency LPJ/progress:** transisi status LPJ tanpa `lockForUpdate()` dan progress override tanpa lock dapat menghasilkan status/progress tidak konsisten pada beban bersamaan; ini risiko yang sudah ada dan perlu diperkuat, bukan akibat MariaDB.
5. **Deadlock/error DB:** tanpa retry/mapping, deadlock atau trigger `45000` dapat menghasilkan 500.
6. **Hak akses trigger/binary log:** `CREATE TRIGGER` dapat gagal jika akun tidak memiliki `TRIGGER` atau kebijakan binary log membatasi; migration membersihkan trigger parsial dan gagal, sehingga proteksi tidak aktif sampai diperbaiki.
7. **Integritas bergantung InnoDB:** jika server tidak memakai InnoDB default dan `engine => null`, jaminan di atas melemah.
8. **`TRUNCATE`/DBA:** trigger tidak melindungi dari `TRUNCATE` atau akun dengan hak istimewa; batasi hak akun aplikasi.

---

## 13. Rekomendasi Versi Minimum MariaDB

**Rekomendasi berdasarkan bukti saat ini:**

1. **Kandidat minimum resmi: MariaDB 10.4.32** — versi lokal yang dinyatakan pengguna dan target distribusi Laragon. Secara statis tidak ditemukan fitur yang membutuhkan MariaDB >10.4:
   - `JSON` alias + `json_valid` tersedia sejak 10.4.3 (10.4.32 memenuhi).
   - `ENUM` `MODIFY`/`CHANGE`, `SIGNAL SQLSTATE '45000'`, `IF ... THEN ... END IF`, `DROP TRIGGER IF EXISTS`, `COALESCE`, `CASE`, `DATE_FORMAT`, `whereDate`, `FOR UPDATE`, unique/FK InnoDB, `utf8mb4_unicode_ci` didukung.
   - Laravel 12.77.0 memiliki `MariaDbConnector`/`MariaDbGrammar` dengan penanganan versi `< 10.5.2` dan `< 10.7.0`; migration ORBIT tidak memakai fitur yang memicu jalur di atas 10.4.
2. **Syarat:** 10.4.32 baru boleh ditetapkan sebagai minimum **setelah** Rencana Pengujian Tahap 2–5 lulus pada MariaDB 10.4.32 terisolasi. Tanpa eksekusi tersebut, statusnya adalah **kandidat minimum yang belum terbukti**.
3. **Pertimbangan distribusi:** MariaDB 10.4 sudah EOL (akhir dukungan komunitas Juni 2024). Untuk instalasi baru pada laptop pengguna, pertimbangkan **MariaDB 10.6 LTS** atau **10.11 LTS** sebagai baseline yang lebih aman jangka panjang; jika hasil uji 10.4.32 lulus tanpa perubahan, ORBIT dapat mendukung minimum 10.4.32 sambil merekomendasikan LTS yang lebih baru.
4. **Jangan menetapkan minimum berdasarkan SQLite atau inspeksi statis saja** — sesuai ketentuan prompt, keputusan final menunggu hasil pengujian aktual.

---

## 14. Keputusan Kesiapan ORBIT

**Status kesiapan saat ini: BELUM SIAP untuk klaim resmi kompatibilitas/dukungan MariaDB 10.4.32; SIAP melanjutkan ke Tahap 2 (Isolated MariaDB Test) setelah persetujuan.**

Alasan:
- Tidak ada ketidakcocokan sintaks MariaDB yang terkonfirmasi dari audit statis; seluruh migration, trigger, dan query tampak kompatibel dengan MariaDB 10.4.
- Namun, seluruh bukti runtime masih **BLOCKED** karena lingkungan yang tersedia hanya MySQL 8.0.30 dan tidak ada MariaDB terisolasi yang diuji. Keberhasilan test SQLite tidak dapat dijadikan dasar klaim kompatibilitas.
- Beberapa perbaikan non-sintaks (InnoDB eksplisit, test harness MariaDB, locking LPJ/progress, deadlock handling, rollback guard, dokumentasi) perlu diputuskan dan diimplementasikan setelah hasil pengujian tersedia.

**Keputusan yang diusulkan:** Setujui laporan ini sebagai baseline audit, sediakan MariaDB 10.4.32 terisolasi, lalu jalankan Tahap 2–5. Setelah hasil aktual dicatat dan perbaikan yang disetujui diterapkan, status dapat dinaikkan menjadi siap untuk Laragon + MariaDB.

---

**Ringkasan akhir file:** laporan ini dibuat tanpa mengubah kode, migration, `.env`, konfigurasi database, frontend, dependency, dokumentasi lain, atau database pengguna. Tidak ada commit/push yang dilakukan.
