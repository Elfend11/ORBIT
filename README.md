# ORBIT

**Organization Management & Monitoring System**  
**Organize. Collaborate. Monitor.**

ORBIT adalah backend Laravel untuk pengelolaan administrasi dan monitoring satu organisasi. Sistem menyediakan API publik untuk informasi yang telah disetujui serta endpoint internal untuk admin dengan dua peran: **Ketua** (read-only) dan **Sekretaris** (pengelola operasional). Anggota tidak memiliki akun dan registrasi publik tidak tersedia.

## Status

Repositori ini berisi backend Laravel 12. Implementasi backend dan remediasi (termasuk Phase 3: penolakan tugas beralasan, dukungan format LPJ PDF/DOCX, dan refaktor controller ke Form Request/Service/Policy) telah lulus test suite pada SQLite in-memory, tetapi **belum tervalidasi pada MySQL 8.0+ maupun production**. Tujuh migration remediasi (`2026_12_19_000001`–`000007`) belum dijalankan pada database development/pengguna. Pengembangan UI Vue dan deployment belum menjadi bagian dari cakupan backend M12. Jangan menganggap environment produksi atau koneksi MySQL target telah diverifikasi hanya berdasarkan test SQLite.

## Teknologi dan prasyarat

- PHP 8.2+
- Composer
- MySQL 8.0+ untuk instalasi sistem
- Ekstensi PHP `pdo_mysql`, `fileinfo`, dan `zip` untuk koneksi database dan pemrosesan dokumen

## Menyiapkan environment lokal

1. Pasang dependency PHP:

   ```powershell
   composer install
   ```

2. Salin template environment dan buat application key:

   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

3. Buat database MySQL kosong, lalu atur `.env` lokal dengan koneksi database tersebut:

   ```dotenv
   APP_NAME=ORBIT
   APP_ENV=local
   APP_DEBUG=true
   APP_URL=http://127.0.0.1:8000

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=orbit
   DB_USERNAME=orbit
   DB_PASSWORD=<password-lokal>

   FILESYSTEM_DISK=local
   ```

   Jangan menyalin kredensial ke Git. Gunakan secret manager atau environment variables aman pada server.

4. Jalankan migration dan siapkan akun awal. `AdminSeeder` hanya membuat akun jika password untuk kedua peran diberikan melalui environment; tidak ada password default:

   ```powershell
   $env:ORBIT_KETUA_EMAIL = 'ketua@example.org'
   $env:ORBIT_KETUA_NAME = 'Ketua Organisasi'
   $env:ORBIT_KETUA_PASSWORD = '<password-kuat-ketua>'
   $env:ORBIT_SEKRETARIS_EMAIL = 'sekretaris@example.org'
   $env:ORBIT_SEKRETARIS_NAME = 'Sekretaris Organisasi'
   $env:ORBIT_SEKRETARIS_PASSWORD = '<password-kuat-sekretaris>'

   php artisan migrate
   php artisan db:seed
   ```

   Atur password kuat secara lokal sebelum menjalankan seeder. Perintah `db:seed` menjalankan `RoleSeeder` dan `AdminSeeder`; jika password tidak disediakan, role tetap dibuat tetapi akun admin tidak dibuat.

5. Jalankan server development:

   ```powershell
   php artisan serve
   ```

## Menjalankan test

Test suite default memakai SQLite in-memory (diatur di `phpunit.xml`), sehingga aman dijalankan tanpa menyentuh database development dan tanpa mengubah `.env`:

```powershell
php artisan test
```

Override environment shell tetap dimungkinkan untuk kebutuhan khusus, tetapi jangan mengarahkan test ke database pengguna:

```powershell
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
php artisan test
```

Test SQLite tidak menggantikan validasi integrasi terhadap MySQL target. Smoke test MySQL bersifat opt-in (`ORBIT_MYSQL_SMOKE=1`) dan hanya boleh dijalankan pada environment staging MySQL 8.0+ terisolasi yang berwenang; prosedurnya ada di `docs/deployment.md`. Jangan menjalankan test konkuren paralel yang berbagi direktori storage testing karena `Storage::fake('local')` dapat saling memengaruhi antarproses.

## Data dan file privat

LPJ, versi revisi LPJ, lampiran keuangan, arsip laporan, foto anggota, dan logo organisasi disimpan pada disk privat `local`. File tersebut tidak dimaksudkan untuk dipublikasikan melalui symbolic link `public/storage`; akses unduh harus melalui endpoint internal terautentikasi. Foto anggota dan logo organisasi hanya dapat diakses publik melalui endpoint khusus (`/public/members/{member}/photo`, `/public/organization/logo`) yang memeriksa aturan publikasi, status anggota, dan keberadaan file. Jangan memindahkan file privat ke direktori publik.

Laporan dapat dibuat dalam format `json` (default), `pdf`, `xlsx`, atau `docx`; seluruh arsip disimpan di disk privat. Nama file unduhan disanitasi dan path traversal ditolak. Nilai teks pengguna pada ekspor XLSX ditulis sebagai sel string eksplisit agar tidak dievaluasi sebagai formula. Statistik anggota publik hanya menghitung anggota `active` dengan `member_publications.is_published = true`.

Dokumen LPJ hanya menerima format yang dapat diproses ekstraksinya, yaitu **PDF** dan **DOCX**, dengan validasi ekstensi dan tipe MIME yang konsisten serta ukuran maksimal 10 MB. Format `.doc`/Word 97-2003, format lain, ketidaksesuaian ekstensi-MIME, file rusak/palsu, dan ukuran berlebih ditolak `422` tanpa menyimpan file. Tidak ada format yang hanya didukung untuk penyimpanan tanpa ekstraksi. Tugas hanya menjadi `Selesai` melalui verifikasi Sekretaris; penolakan verifikasi wajib beralasan, mengembalikan status ke `Sedang Dikerjakan`, dan riwayatnya tersimpan append-only pada `audit_logs`. Validasi input memakai Form Requests, logika bisnis/transaksi di Service Layer, dan otorisasi resource di Policies; controller internal bersifat tipis.

Endpoint informasi publik menggunakan prefix `/public`. Endpoint pengelolaan dan monitoring internal menggunakan prefix `/internal` serta memerlukan sesi admin; akses tulis dibatasi kepada Sekretaris. Kontrak lengkap endpoint terdokumentasi di `docs/api.md`.

## Validasi dan checklist sebelum deployment

### Sudah diverifikasi (environment development XAMPP)

- [x] Koneksi mengarah ke schema `orbit`; server yang aktif adalah **MariaDB 10.4.32**, bukan MySQL 8.0+.
- [x] Sebelum penambahan remediasi backend, seluruh 10 migration lama tercatat `Ran`; pemeriksaan metadata saat itu menemukan 34 tabel InnoDB, 32 foreign key, 13 unique constraint, nominal `DECIMAL(15,2)`, progres `DECIMAL(5,2)`, dan kolom JSON MariaDB berupa `LONGTEXT` dengan `JSON_VALID`.
- [x] Smoke test opt-in pada schema development (sebelum remediasi) lulus untuk alur inti; data uji di-rollback.
- [x] File LPJ dan laporan diuji melalui disk privat; disk `local` tidak mengaktifkan serving melalui URL publik.
- [x] Test suite backend lulus pada SQLite in-memory setelah tindak lanjut C-01/M-07: **211 passed, 1 skipped, 2076 assertions, 0 failed** (exit code 0, `php artisan test --compact`, durasi `47.33s`). `AdminAccountManagementTest` mencakup 17 test / 151 assertions termasuk penolakan deaktivasi Sekretaris aktif terakhir. Hasil sebelumnya pada baseline `73cf765`: 205 passed, 1 skipped, 2052 assertions (durasi `15.08s` pada catatan Phase 3). Test `MySqlSmokeTest` di-skip secara default (opt-in).
- [x] Tindak lanjut C-01/M-07 (22 Desember 2026): guard service-layer di `AdminService::deactivate()` dan `AdminService::update()` mencegah Sekretaris aktif terakhir dinonaktifkan atau diubah perannya, dengan transaksi dan row lock role Sekretaris; laporan lengkap ada di `docs/orbit-remediation-followup-report.md`. Validasi concurrency InnoDB nyata dan MySQL 8.0+ tetap belum dilakukan.
- [x] Kegagalan penyimpanan file upload dan kegagalan generate laporan diuji pada SQLite in-memory (`StorageFailureHandlingTest.php`), termasuk cleanup file baru, preservasi media lama, dan penolakan penghapusan file lama di luar containment kanonik.
- [x] Phase 3 diuji pada SQLite in-memory: penolakan tugas beralasan + audit (`TaskVerificationTest.php`, 14 passed), dukungan format LPJ PDF/DOCX dan penolakan format lain/rusak/oversize (`LpjFormatSupportTest.php`, 7 passed), serta refaktor controller/Form Request/Service dengan kontrak API tetap (`ControllerRefactoringTest.php`, 6 passed).

Validasi di atas hanya membuktikan perilaku pada environment development MariaDB/SQLite tersebut; tidak membuktikan kompatibilitas atau kesiapan production.

### Belum diverifikasi

- [ ] Tujuh migration remediasi (`2026_12_19_000001`–`2026_12_19_000007`) berstatus **pending/unrun** pada database development/pengguna dan belum dijalankan sesuai instruksi (`.env` dan data pengguna tidak diubah).
- [ ] Koneksi, seluruh 17 migration, dan smoke test pada **MySQL 8.0+** yang menjadi target instalasi (termasuk trigger `SIGNAL` audit log/imutabilitas LPJ, perubahan enum LPJ, serta perilaku lock/unique InnoDB).
- [ ] Perilaku pada environment production, konfigurasi web server, HTTPS, deployment, backup/restore, dan monitoring.
- [ ] UI/frontend; pengujian M12 hanya mencakup backend.
- [ ] Backfill manual `work_programs.division_id` untuk data legacy (prosedur di `docs/deployment.md`).

### Membutuhkan konfigurasi environment target

- [ ] Siapkan MySQL 8.0+ dan akun database dengan hak minimum yang diperlukan, lalu verifikasi nama schema dan kredensial tanpa mengekspos secret.
- [ ] Atur `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` HTTPS, `APP_KEY`, dan secret database melalui secret store.
- [ ] Provision password unik untuk akun Ketua dan Sekretaris; jangan gunakan kredensial uji.
- [ ] Tinjau backup, retensi, dan prosedur pemulihan; ikuti runbook `docs/deployment.md` (hak akses database, backup, rollout, rollback, backfill legacy, pemulihan kegagalan, dan checklist staging MySQL 8.0+). Jalankan `php artisan migrate --force` hanya setelah backup, persetujuan perubahan, dan verifikasi dampak migration pada target.
- [ ] Pastikan user aplikasi dapat mengakses `storage` dan `bootstrap/cache`, serta file privat tidak tersaji dari web root.
- [ ] Jalankan ulang smoke test pada target, termasuk login, otorisasi peran, privasi informasi publik, file privat, dan audit log.
- [ ] Aktifkan logging, pemantauan, HTTPS, serta prosedur rotasi secret.

Deployment tidak dilakukan sebagai bagian dari M12. M12-03 tetap In Progress sampai MySQL 8.0+ target dan smoke test pada environment tersebut berhasil diverifikasi; aplikasi belum dinyatakan siap production.
