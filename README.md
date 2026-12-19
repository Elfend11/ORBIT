# ORBIT

**Organization Management & Monitoring System**  
**Organize. Collaborate. Monitor.**

ORBIT adalah backend Laravel untuk pengelolaan administrasi dan monitoring satu organisasi. Sistem menyediakan API publik untuk informasi yang telah disetujui serta endpoint internal untuk admin dengan dua peran: **Ketua** (read-only) dan **Sekretaris** (pengelola operasional). Anggota tidak memiliki akun dan registrasi publik tidak tersedia.

## Status

Repositori ini berisi backend Laravel 12. Pengembangan UI Vue dan deployment belum menjadi bagian dari cakupan backend M12. Jangan menganggap environment produksi atau koneksi MySQL target telah diverifikasi hanya berdasarkan test SQLite.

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

Test menggunakan SQLite in-memory agar tidak menyentuh database development. Jalankan di PowerShell:

```powershell
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
php artisan test
```

Variabel tersebut hanya berlaku pada proses/session PowerShell dan tidak mengubah `.env`. Test SQLite tidak menggantikan validasi integrasi terhadap MySQL target.

## Data dan file privat

LPJ, versi revisi LPJ, lampiran keuangan, arsip laporan, foto anggota, dan logo organisasi disimpan pada disk privat `local`. File tersebut tidak dimaksudkan untuk dipublikasikan melalui symbolic link `public/storage`; akses unduh harus melalui endpoint internal terautentikasi. Foto anggota dan logo organisasi hanya dapat diakses publik melalui endpoint khusus (`/public/members/{member}/photo`, `/public/organization/logo`) yang memeriksa aturan publikasi, status anggota, dan keberadaan file. Jangan memindahkan file privat ke direktori publik.

Laporan dapat dibuat dalam format `json` (default), `pdf`, `xlsx`, atau `docx`; seluruh arsip disimpan di disk privat. Nama file unduhan disanitasi dan path traversal ditolak.

Endpoint informasi publik menggunakan prefix `/public`. Endpoint pengelolaan dan monitoring internal menggunakan prefix `/internal` serta memerlukan sesi admin; akses tulis dibatasi kepada Sekretaris. Kontrak lengkap endpoint terdokumentasi di `docs/api.md`.

## Validasi dan checklist sebelum deployment

### Sudah diverifikasi (environment development XAMPP)

- [x] Koneksi mengarah ke schema `orbit`; server yang aktif adalah **MariaDB 10.4.32**, bukan MySQL 8.0+.
- [x] Sebelum penambahan remediasi backend, seluruh 10 migration lama tercatat `Ran`; pemeriksaan metadata saat itu menemukan 34 tabel InnoDB, 32 foreign key, 13 unique constraint, nominal `DECIMAL(15,2)`, progres `DECIMAL(5,2)`, dan kolom JSON MariaDB berupa `LONGTEXT` dengan `JSON_VALID`.
- [x] Smoke test opt-in pada schema development (sebelum remediasi) lulus untuk alur inti; data uji di-rollback.
- [x] File LPJ dan laporan diuji melalui disk privat; disk `local` tidak mengaktifkan serving melalui URL publik.
- [x] Test suite remediasi backend lulus pada SQLite in-memory: **147 passed, 1 skipped, 1500 assertions, 0 failed** (exit code 0). Test `MySqlSmokeTest` di-skip secara default (opt-in).

Validasi di atas hanya membuktikan perilaku pada environment development MariaDB/SQLite tersebut; tidak membuktikan kompatibilitas atau kesiapan production.

### Belum diverifikasi

- [ ] Enam migration remediasi (`2026_12_19_000001`–`2026_12_19_000006`) berstatus **pending/unrun** pada database development/pengguna dan belum dijalankan sesuai instruksi (`.env` dan data pengguna tidak diubah).
- [ ] Koneksi, seluruh 16 migration, dan smoke test pada **MySQL 8.0+** yang menjadi target instalasi (termasuk trigger `SIGNAL` audit log dan perubahan enum LPJ).
- [ ] Perilaku pada environment production, konfigurasi web server, HTTPS, deployment, backup/restore, dan monitoring.
- [ ] UI/frontend; pengujian M12 hanya mencakup backend.

### Membutuhkan konfigurasi environment target

- [ ] Siapkan MySQL 8.0+ dan akun database dengan hak minimum yang diperlukan, lalu verifikasi nama schema dan kredensial tanpa mengekspos secret.
- [ ] Atur `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` HTTPS, `APP_KEY`, dan secret database melalui secret store.
- [ ] Provision password unik untuk akun Ketua dan Sekretaris; jangan gunakan kredensial uji.
- [ ] Tinjau backup, retensi, dan prosedur pemulihan. Jalankan `php artisan migrate --force` hanya setelah backup, persetujuan perubahan, dan verifikasi dampak migration pada target.
- [ ] Pastikan user aplikasi dapat mengakses `storage` dan `bootstrap/cache`, serta file privat tidak tersaji dari web root.
- [ ] Jalankan ulang smoke test pada target, termasuk login, otorisasi peran, privasi informasi publik, file privat, dan audit log.
- [ ] Aktifkan logging, pemantauan, HTTPS, serta prosedur rotasi secret.

Deployment tidak dilakukan sebagai bagian dari M12. M12-03 tetap In Progress sampai MySQL 8.0+ target dan smoke test pada environment tersebut berhasil diverifikasi; aplikasi belum dinyatakan siap production.
