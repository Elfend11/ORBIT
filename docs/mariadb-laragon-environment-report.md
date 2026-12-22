# ORBIT — LAPORAN ENVIRONMENT MARIADB TERISOLASI DI LARAGON

**Tanggal:** 22 Desember 2026  
**Repository:** `D:\laragon\www\orbit`  
**Tahap yang dijalankan:** Tahap 1 (preflight), Tahap 3 (instalasi terisolasi), Tahap 4 (inisialisasi instance & database uji), Tahap 5 (verifikasi), Tahap 6 (persiapan integrasi)  
**Status keseluruhan:** **ENVIRONMENT MARIADB TERISOLASI SIAP — VERIFIED**  
**Migration / rollback / import / automated test database:** **NOT EXECUTED** (menunggu persetujuan terpisah)  
**Baseline Git:** `ec25c19`  
**Perubahan repository:** hanya dokumen laporan ini; tidak ada perubahan tracked file, `.env`, `config/database.php`, kode, migration, frontend, konfigurasi MySQL, atau konfigurasi Laragon. Tidak ada commit/push.

---

## 1. Executive Summary

Instalasi MariaDB terisolasi **berhasil dilakukan dan terverifikasi**. MariaDB **11.4.14 LTS** berjalan berdampingan dengan MySQL **8.0.30** Laragon tanpa menghentikan atau mengubah MySQL, tanpa menyentuh database `orbit`, dan tanpa mengubah konfigurasi proyek ORBIT.

Ringkasan hasil aktual:

| Komponen | Hasil | Status |
| :--- | :--- | :--- |
| MariaDB terinstal | **11.4.14-MariaDB** di `D:\laragon\mariadb-orbit-test\mariadb-11.4.14-winx64` | **VERIFIED** |
| Sumber & integritas | ZIP resmi `archive.mariadb.org`; ukuran 97.165.882 byte; SHA-256 cocok dengan checksum resmi | **VERIFIED** |
| Instance berjalan | `mariadbd.exe` PID **5672**, proses standalone (bukan Windows service) | **VERIFIED** |
| Port & bind | **127.0.0.1:3307** (tidak terekspos ke LAN) | **VERIFIED** |
| Data directory | `D:\laragon\mariadb-orbit-test\data\` (terpisah dari MySQL) | **VERIFIED** |
| Storage engine | **InnoDB** (`default_storage_engine=InnoDB`, `innodb_file_per_table=1`, `innodb_strict_mode=1`) | **VERIFIED** |
| Database pengujian | **`orbit_mariadb_test`** — kosong, 0 tabel, 0 trigger, utf8mb4/utf8mb4_unicode_ci | **VERIFIED** |
| Akun pengujian | `orbit_test`@`127.0.0.1` & `orbit_test`@`localhost`, hak minimum hanya pada `orbit_mariadb_test.*` | **VERIFIED** |
| Verifikasi koneksi | SQL MariaDB dan koneksi Laravel (`driver=mariadb`) ke port 3307 berhasil | **VERIFIED** |
| MySQL 8.0.30 | Tetap berjalan di port **3306** (PID 2108 & 18620), tidak berubah | **VERIFIED** |
| Database `orbit` | Utuh: 35 tabel, 0 trigger, 14 migration; `orbit_mariadb_test` tidak ada di MySQL 3306 | **VERIFIED** |
| Credential | Disimpan lokal di luar repo, ACL hanya user saat ini, tidak ditampilkan di laporan | **VERIFIED** |
| Migration / rollback / import / automated test database | Tidak dijalankan pada tahap ini | **NOT EXECUTED** |
| Kompatibilitas runtime ORBIT | Belum diuji (environment siap; migration test menunggu persetujuan) | **BLOCKED / NOT EXECUTED** (sesuai batas tahap) |

MySQL 8.0.30 dan MariaDB 11.4.14 berjalan bersamaan: MySQL pada `0.0.0.0:3306` / `[::]:3306` (PID 18620), MariaDB hanya pada `127.0.0.1:3307` (PID 5672).

---

## 2. Kondisi Environment Sebelum Instalasi

Preflight read-only dilakukan sebelum perubahan apa pun (22 Desember 2026):

| Item | Hasil Preflight | Status |
| :--- | :--- | :--- |
| OS | Microsoft Windows 11 Home Single Language (10.0.26100), x64 | **VERIFIED** |
| RAM saat preflight | 11,8 GB total; ~3,92 GB tersedia | **VERIFIED** |
| Laragon | `D:\laragon`, versi `6.0.0.2` | **VERIFIED** |
| Konfigurasi Laragon | `usr\laragon.ini`: `[mysql] Version=mysql-8.0.30-winx64`, `DocumentRoot=D:\laragon\www` | **VERIFIED** |
| MySQL terinstal | Hanya `D:\laragon\bin\mysql\mysql-8.0.30-winx64` | **VERIFIED** |
| MariaDB sebelum instalasi | Tidak ada binary/proses/service/direktori | **VERIFIED** |
| Ruang disk sebelum instalasi | C: 0,93 GB bebas; D: 295,51 GB bebas | **VERIFIED** |
| Port 3306 | Digunakan MySQL 8.0.30 | **VERIFIED** |
| Port 3307 | Tersedia (tidak ada listener) | **VERIFIED** |
| MySQL berjalan | 2 × `mysqld.exe` (PID 2108 & 18620); listener 3306 oleh PID 18620; tidak ada Windows service | **VERIFIED** |
| MySQL metadata | `VERSION()=8.0.30`, `@@version_comment=MySQL Community Server - GPL`, `@@port=3306`, `@@datadir=D:\laragon\data\mysql-8\`, `@@default_storage_engine=InnoDB` | **VERIFIED** |
| Database `orbit` | 35 tabel, 0 trigger, 14 migration | **VERIFIED** |
| PHP | `8.5.5` x64; `pdo_mysql`, `mysqli`, `mysqlnd`, `pdo_sqlite`, `sqlite3` tersedia | **VERIFIED** |
| Laravel | `12.77.0`; koneksi `mysql`/`mariadb` memakai variabel `DB_*` yang sama; `strict=true`; `engine=null` | **VERIFIED** |
| Config cache | Tidak ada `bootstrap/cache/config.php` | **VERIFIED** |
| PowerShell | Non-admin | **VERIFIED** |

Catatan preflight: Laragon 6 mendukung penambahan versi database manual melalui `D:\laragon\bin\mysql\<versi>` atau Quick Add, tetapi mekanisme switching Laragon memakai port 3306 dan menuntut MySQL dihentikan. Karena itu MariaDB **tidak** ditempatkan di `bin\mysql` dan **tidak** didaftarkan ke Laragon; instance dijalankan standalone di direktori terpisah.

---

## 3. Versi MariaDB yang Dipilih dan Alasannya

**Dipilih dan terpasang: MariaDB Community Server 11.4.14 LTS (Windows x64, ZIP).**

| Kriteria | Keterangan |
| :--- | :--- |
| Versi terpasang | `11.4.14-MariaDB` |
| Jenis rilis | LTS, GA 29 Mei 2024; rilis maintenance 11.4.14 pada 16 November 2026 |
| Dukungan komunitas | Hingga **29 Mei 2029** (lebih panjang dari 10.11 LTS yang berakhir 16 Februari 2028) |
| Dukungan Laravel 12 | Laravel 12 mendukung MariaDB 10.3+ dan memiliki driver `mariadb` bawaan; Laravel 12 mendukung PHP 8.2–8.5 |
| Kebutuhan ORBIT | Audit sebelumnya menetapkan kandidat minimum 10.4.32 dan tidak menemukan inkonsistensi sintaks pada 17 migration; 11.4.14 memenuhi |
| Alasan tidak memilih 10.11 | Memenuhi syarat teknis, tetapi masa dukungan komunitas lebih pendek (~15 bulan lebih awal) |
| Alasan tidak memilih 10.4/10.6 | Keduanya sudah EOL; 10.6 berakhir 6 Juli 2026 |
| Alasan tidak memilih 11.8/12.3 | Di luar dua kandidat yang diminta; 11.8 berakhir lebih awal dari 11.4; 12.3 lebih baru dan belum diuji dengan ORBIT |

**Sumber distribusi resmi dan integritas:**

- URL: `https://archive.mariadb.org/mariadb-11.4.14/winx64-packages/mariadb-11.4.14-winx64.zip` (MariaDB Foundation official archive; terhubung dari `downloads.mariadb.org`).
- Ukuran terunduh: **97.165.882 byte** (`download\mariadb-11.4.14-winx64.zip`).
- SHA-256 terunduh: `9d9b410eb7b65f6616f29d933d76ee90cf7af4ba179a2d437e0f09f5bf6650df`.
- SHA-256 resmi dari `sha256sums.txt`: `9d9b410eb7b65f6616f29d933d76ee90cf7af4ba179a2d437e0f09f5bf6650df` — **COCOK**; verifikasi dilakukan sebelum ekstraksi.
- Status checksum & ukuran: **VERIFIED**.

**Batas klaim:** kompatibilitas runtime ORBIT terhadap MariaDB 11.4.14 **belum terbukti** sampai migration/trigger/locking test dijalankan pada database uji. Instalasi dan koneksi saja tidak membuktikan kompatibilitas aplikasi.

---

## 4. Lokasi Instalasi

| Komponen | Lokasi Aktual | Status |
| :--- | :--- | :--- |
| Base directory pengujian | `D:\laragon\mariadb-orbit-test\` | **VERIFIED** (dibuat) |
| Binary MariaDB | `D:\laragon\mariadb-orbit-test\mariadb-11.4.14-winx64\` | **VERIFIED** (ekstraksi ZIP, 301,29 MB) |
| Executable server | `D:\laragon\mariadb-orbit-test\mariadb-11.4.14-winx64\bin\mariadbd.exe` | **VERIFIED** |
| Executable klien/utilitas | `mariadb.exe`, `mariadb-admin.exe`, `mariadb-dump.exe`, `mariadb-install-db.exe` tersedia di `bin\` | **VERIFIED** |
| Config utama (digunakan server) | `D:\laragon\mariadb-orbit-test\etc\my.ini` | **VERIFIED** |
| Config hasil generator Windows | `D:\laragon\mariadb-orbit-test\data\my.ini` (dibuat otomatis oleh `mariadb-install-db.exe`; server dijalankan dengan `--defaults-file=...\etc\my.ini`) | **VERIFIED** (keberadaan) |
| ZIP unduhan | `D:\laragon\mariadb-orbit-test\download\mariadb-11.4.14-winx64.zip` | **VERIFIED** |
| Lokasi MySQL 8.0.30 | `D:\laragon\bin\mysql\mysql-8.0.30-winx64` — tidak disentuh | **VERIFIED** |
| Penempatan di `D:\laragon\bin\mysql` | **Tidak dilakukan** (menghindari auto-deteksi/default switch Laragon) | **VERIFIED** |
| Ruang disk setelah instalasi | C: 0,93 GB bebas (tidak berubah); D: 294,98 GB bebas | **VERIFIED** |

Penggunaan disk aktual: unduhan 92,66 MB; binary terekstrak 301,29 MB; data directory awal 155,42 MB; total ~549 MB (di luar pertumbuhan data pengujian berikutnya). Seluruhnya di drive D.

---

## 5. Data Directory

| Item | Hasil | Status |
| :--- | :--- | :--- |
| Lokasi | `D:\laragon\mariadb-orbit-test\data\` | **VERIFIED** |
| Isi awal | `mysql`, `performance_schema`, `sys`, `test`, `ibdata1`, `ib_logfile0`, `undo001-003`, file `.pem`, `aria_log*`, `ib_buffer_pool`, `my.ini` | **VERIFIED** |
| Metode inisialisasi | `mariadb-install-db.exe --datadir=... --port=3307 --verbose-bootstrap` (tool Windows; tanpa service) | **VERIFIED** (exit sukses, "Creation of the database was successful") |
| Berasal dari salinan MySQL? | **Tidak** — data directory baru, tidak ada file dari `D:\laragon\data\mysql-8\` yang disalin | **VERIFIED** |
| Terpisah dari MySQL | `@@datadir` MySQL `D:\laragon\data\mysql-8\` vs MariaDB `D:\laragon\mariadb-orbit-test\data\` | **VERIFIED** |
| Data dari database `orbit` | Tidak ada import/salinan | **VERIFIED** |
| Temp dir | `D:\laragon\mariadb-orbit-test\tmp` (`@@tmpdir` efektif `D:/laragon/mariadb-orbit-test/tmp`) | **VERIFIED** |
| Log/PID | `D:\laragon\mariadb-orbit-test\logs\error.log`, `...\logs\mariadbd.pid` | **VERIFIED** |

Catatan: `mariadb-install-db.exe` Windows membuat database sistem bawaan `test` dan `data\my.ini`. Database `test` tidak dihapus (menghindari operasi DROP yang tidak diotorisasi) dan tidak digunakan untuk pengujian; database uji ORBIT adalah `orbit_mariadb_test`.

---

## 6. Port dan Service

| Item | Hasil Aktual | Status |
| :--- | :--- | :--- |
| Port MariaDB | **3307** | **VERIFIED** |
| Bind address | `127.0.0.1` (`@@bind_address=127.0.0.1`; listener `127.0.0.1:3307`) | **VERIFIED** |
| Named pipe / socket | Kosong (koneksi via TCP loopback) | **VERIFIED** |
| Proses | `mariadbd.exe` PID **5672**, start 22/12/2026 22:26:57 | **VERIFIED** |
| Windows service | **Tidak ada** service MariaDB/MySQL terdaftar; dijalankan sebagai proses standalone | **VERIFIED** |
| Cara start | `Start-Process` menjalankan `mariadbd.exe --defaults-file=D:\laragon\mariadb-orbit-test\etc\my.ini` (tanpa admin, tanpa mengubah Laragon) | **VERIFIED** |
| Autostart | Tidak ada; instance tidak otomatis berjalan setelah reboot dan tidak memengaruhi MySQL Laragon | **VERIFIED** |
| MySQL 3306 | Tetap berjalan; listener `0.0.0.0:3306` dan `[::]:3306` oleh PID 18620 | **VERIFIED** |
| Bentrok port | Tidak ada; 3306 milik MySQL, 3307 milik MariaDB | **VERIFIED** |

Perintah operasional (untuk referensi; jangan dijalankan saat tidak diperlukan):

```powershell
# Start instance terisolasi
Start-Process -FilePath 'D:\laragon\mariadb-orbit-test\mariadb-11.4.14-winx64\bin\mariadbd.exe' `
  -ArgumentList '--defaults-file=D:\laragon\mariadb-orbit-test\etc\my.ini' -WindowStyle Hidden

# Stop instance MariaDB uji saja (password root diambil dari file secrets lokal, jangan ditulis di sini)
& 'D:\laragon\mariadb-orbit-test\mariadb-11.4.14-winx64\bin\mariadb-admin.exe' `
  --no-defaults --protocol=TCP -h 127.0.0.1 -P 3307 -u root -p shutdown
```

Status: instance **sedang berjalan** dan ditinggalkan dalam keadaan aktif untuk tahap pengujian berikutnya (setelah persetujuan).

---

## 7. Konfigurasi InnoDB

File konfigurasi efektif: `D:\laragon\mariadb-orbit-test\etc\my.ini` (dibuat terpisah; tidak mengubah `my.ini` MySQL).

```ini
[client]
port = 3307
host = 127.0.0.1
protocol = TCP

[mysqld]
basedir = D:/laragon/mariadb-orbit-test/mariadb-11.4.14-winx64
datadir = D:/laragon/mariadb-orbit-test/data
tmpdir = D:/laragon/mariadb-orbit-test/tmp
port = 3307
bind-address = 127.0.0.1
default_storage_engine = InnoDB
innodb_file_per_table = 1
innodb_strict_mode = 1
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
innodb_buffer_pool_size = 256M
max_connections = 50
log-error = D:/laragon/mariadb-orbit-test/logs/error.log
pid-file = D:/laragon/mariadb-orbit-test/logs/mariadbd.pid
```

Variabel server efektif (query read-only):

| Variabel | Nilai | Status |
| :--- | :--- | :--- |
| `@@default_storage_engine` | `InnoDB` | **VERIFIED** |
| `information_schema.ENGINES` InnoDB | `DEFAULT` | **VERIFIED** |
| `@@innodb_file_per_table` | `1` | **VERIFIED** |
| `@@innodb_strict_mode` | `1` | **VERIFIED** |
| `@@character_set_server` | `utf8mb4` | **VERIFIED** |
| `@@collation_server` | `utf8mb4_unicode_ci` | **VERIFIED** |
| `innodb_buffer_pool_size` | `256M` (log start: `innodb_buffer_pool_size=256m`) | **VERIFIED** |
| `@@skip_networking` | `0` (TCP aktif hanya di `127.0.0.1`) | **VERIFIED** |

Catatan: `config/database.php` ORBIT memakai `engine => null`; karena server default sudah InnoDB, tabel yang dibuat nanti akan memakai InnoDB. Verifikasi engine tabel aktual baru dapat dilakukan setelah migration (belum dijalankan).

---

## 8. Database Pengujian

| Item | Hasil Aktual | Status |
| :--- | :--- | :--- |
| Nama database | **`orbit_mariadb_test`** | **VERIFIED** |
| Berada di instance | MariaDB port 3307, datadir `D:\laragon\mariadb-orbit-test\data\` | **VERIFIED** |
| Tidak ada di MySQL 3306 | Query `information_schema.SCHEMATA` di MySQL 3306: jumlah schema `orbit_mariadb_test` = **0** | **VERIFIED** |
| Charset / collation | `utf8mb4` / `utf8mb4_unicode_ci` | **VERIFIED** |
| Tabel di dalamnya | **0 tabel** | **VERIFIED** |
| Trigger di dalamnya | **0 trigger** | **VERIFIED** |
| Import data dari `orbit` | Tidak ada | **VERIFIED** |
| Akun uji | `orbit_test`@`127.0.0.1` dan `orbit_test`@`localhost` (`mysql_native_password`, password tersimpan hash) | **VERIFIED** |
| Hak akses akun uji | Hanya pada `orbit_mariadb_test.*`: `SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, REFERENCES, INDEX, ALTER, CREATE TEMPORARY TABLES, LOCK TABLES, TRIGGER`; tidak ada hak global | **VERIFIED** (`SHOW GRANTS`) |
| Akun root | `root@localhost`, `root@127.0.0.1`, `root@::1`, `root@elf` semuanya berpassword; tidak ada akun anonim | **VERIFIED** |
| Credential | Disimpan di `D:\laragon\mariadb-orbit-test\secrets\credentials.txt` — **di luar repository**, ACL hanya `ELF\Lenovo:(F)`, nilai tidak dicantumkan di laporan | **VERIFIED** |
| Verifikasi password | Koneksi tanpa password benar ditolak untuk akun uji; koneksi dengan password dari file secrets berhasil | **VERIFIED** |

Catatan: karena inisialisasi bawaan MariaDB Windows, database sistem `test` tetap ada dengan grant bawaan `PUBLIC` untuk `test`/`test_%`. `orbit_test` tidak memiliki objek/data di database tersebut dan tidak diarahkan ke sana; tidak ada DROP yang dilakukan.

---

## 9. Hasil Verifikasi Koneksi

### 9.1 Query SQL MariaDB (read-only, langsung ke 127.0.0.1:3307)

```sql
SELECT VERSION(), @@version_comment, @@port, @@datadir, @@default_storage_engine;
```

| Kolom | Nilai |
| :--- | :--- |
| `VERSION()` | `11.4.14-MariaDB` |
| `@@version_comment` | `MariaDB Server` |
| `@@port` | `3307` |
| `@@datadir` | `D:\laragon\mariadb-orbit-test\data\` |
| `@@default_storage_engine` | `InnoDB` |
| `@@bind_address` | `127.0.0.1` |
| `@@tmpdir` | `D:/laragon/mariadb-orbit-test/tmp` |
| `@@skip_networking` | `0` |

Status: **VERIFIED**.

### 9.2 Koneksi melalui Laravel ORBIT (read-only, tanpa perubahan `.env`)

Dijalankan dengan override environment proses sementara (`DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=orbit_mariadb_test`, `DB_USERNAME=orbit_test`, password dari file secrets lokal), hanya menjalankan query `SELECT`:

| Pemeriksaan | Hasil |
| :--- | :--- |
| `config('database.default')` | `mariadb` |
| Driver koneksi | `mariadb` |
| `DB::connection()->getDriverName()` | `mariadb` |
| Host / port / database | `127.0.0.1` / `3307` / `orbit_mariadb_test` |
| `server_version` | `11.4.14-MariaDB` |
| `server_port` | `3307` |
| `server_datadir` | `D:\laragon\mariadb-orbit-test\data\` |
| `server_engine` | `InnoDB` |
| `tables_in_test_db` | `0` |
| Exit code | `0` |

Setelah command selesai, env proses dihapus dan konfigurasi normal ORBIT diverifikasi tetap: `default=mysql port=3306 database=orbit`. `.env` tidak diubah. Status: **VERIFIED**.

### 9.3 Yang Tidak Dijalankan

- `php artisan migrate`, rollback, fresh, atau seeder: **NOT EXECUTED**.
- Import/salinan data `orbit`: **NOT EXECUTED**.
- Automated test database (`php artisan test`, `MySqlSmokeTest`, test konkurensi): **NOT EXECUTED**.

---

## 10. Status MySQL 8.0.30

| Aspek | Hasil Aktual | Status |
| :--- | :--- | :--- |
| Proses | PID **2108** dan **18620** (`mysqld.exe`) tetap berjalan dengan start time yang sama | **VERIFIED** |
| Listener | `0.0.0.0:3306` dan `[::]:3306` LISTENING oleh PID **18620** | **VERIFIED** |
| Versi | `8.0.30`, `MySQL Community Server - GPL` | **VERIFIED** |
| Data directory | `D:\laragon\data\mysql-8\` (tidak dipindahkan/diubah) | **VERIFIED** |
| Storage engine | `InnoDB` | **VERIFIED** |
| Database `orbit` | **35 tabel, 0 trigger, 14 migration** — sama seperti sebelum instalasi | **VERIFIED** |
| Database `orbit_mariadb_test` di MySQL | Tidak ada (count 0) | **VERIFIED** |
| Database lain di MySQL | Tidak disentuh | **VERIFIED** |
| Service | Tidak ada service Windows; tidak ada perubahan cara start | **VERIFIED** |
| Konfigurasi | `my.ini` MySQL tidak diubah | **VERIFIED** |

Status keseluruhan MySQL 8.0.30: **VERIFIED — utuh dan berjalan normal**.

---

## 11. Status Keamanan dan Isolasi

| Kriteria Isolasi | Hasil | Status |
| :--- | :--- | :--- |
| Binary MariaDB terpisah | `D:\laragon\mariadb-orbit-test\mariadb-11.4.14-winx64` | **VERIFIED** |
| Tidak dipasang ke `D:\laragon\bin\mysql` | Tidak ada perubahan pada direktori Laragon `bin\mysql` | **VERIFIED** |
| Data directory terpisah | `D:\laragon\mariadb-orbit-test\data\` vs MySQL `D:\laragon\data\mysql-8\` | **VERIFIED** |
| Config terpisah | `D:\laragon\mariadb-orbit-test\etc\my.ini`; MySQL `my.ini` tidak berubah | **VERIFIED** |
| Tidak didaftarkan sebagai default Laragon | `laragon.ini` tidak diubah; MariaDB tidak muncul sebagai default | **VERIFIED** |
| Tidak sebagai Windows service | Tidak ada service terdaftar | **VERIFIED** |
| Port tidak bertabrakan | MySQL 3306; MariaDB 3307 | **VERIFIED** |
| Hanya loopback | MariaDB listen hanya `127.0.0.1:3307`; `@@bind_address=127.0.0.1` | **VERIFIED** |
| Database uji terpisah | `orbit_mariadb_test` hanya di MariaDB 3307; tidak ada di MySQL 3306 | **VERIFIED** |
| Hak minimum akun uji | Hanya `orbit_mariadb_test.*`; tidak ada privilege global | **VERIFIED** |
| Password root terkunci | Semua akun root MariaDB (`localhost`, `127.0.0.1`, `::1`, `elf`) berpassword | **VERIFIED** |
| Tidak ada akun anonim | Query `mysql.user` tidak menemukan user kosong | **VERIFIED** |
| Tidak menyalin data MySQL | Data directory baru; tidak ada import `orbit` | **VERIFIED** |
| MySQL tidak dihentikan | PID dan listener 3306 tetap sama | **VERIFIED** |
| Database `orbit` tidak berubah | 35 tabel, 0 trigger, 14 migration; count `orbit_mariadb_test` = 0 | **VERIFIED** |
| `.env` tidak diubah | Normal config tetap `mysql/3306/orbit`; tidak ada diff tracked | **VERIFIED** |
| `config/database.php` tidak diubah | Tidak ada perubahan file tracked | **VERIFIED** |
| Migration/rollback tidak dijalankan | Database uji kosong 0 tabel | **VERIFIED** |
| Automated test database tidak dijalankan | Tidak ada test dijalankan pada tahap ini | **VERIFIED** |
| Tidak commit/push | Git status hanya dokumen untracked; tidak ada commit | **VERIFIED** |
| Credential lokal | `secrets\credentials.txt`, di luar repo, ACL `ELF\Lenovo:(F)` | **VERIFIED** |
| Tidak menampilkan secret di laporan | Laporan tidak memuat password/hash | **VERIFIED** |
| Tidak menginstal Docker/WSL | Tidak dilakukan | **VERIFIED** |
| Tidak mengubah versi PHP | Tetap PHP 8.5.5 | **VERIFIED** |

Catatan Git: working tree hanya berisi dokumen untracked (`docs/mariadb-compatibility-audit.md`, `docs/orbit-backend-final-status.md`, dan laporan ini); tidak ada file tracked yang berubah.

---

## 12. Risiko dan Keterbatasan

| Risiko / Keterbatasan | Dampak | Mitigasi / Status |
| :--- | :--- | :--- |
| MariaDB berjalan sebagai proses standalone tanpa autostart | Setelah reboot/sesi berakhir instance tidak otomatis aktif | Jalankan ulang perintah start di Bagian 6; tidak mengubah service Laragon/Windows. |
| Binary MariaDB belum diuji dengan migration ORBIT | Ketidakcocokan DDL/trigger/locking belum diketahui | Tahap berikutnya adalah migration test terisolasi dengan persetujuan terpisah. |
| Database `test` bawaan installer ada dengan grant PUBLIC | Akun lokal dapat mengakses database `test` kosong | Tidak digunakan untuk ORBIT; tidak ada DROP tanpa otorisasi; dapat ditinjau kemudian. |
| Dua akun host untuk `orbit_test` (`127.0.0.1` dan `localhost`) | Sedikit duplikasi akun | Diperlukan karena Windows me-resolve `127.0.0.1` menjadi `localhost`; keduanya dibatasi ke database uji yang sama. |
| Password client MariaDB di environment `MYSQL_PWD` | Bisa terlihat oleh proses dengan hak yang sama | Hanya dipakai sementara di proses verifikasi; credential utama hanya di file lokal ber-ACL. |
| `php artisan` memakai variabel `DB_*` yang sama untuk koneksi `mysql`/`mariadb` | Salah env dapat mengarah ke database pengguna port 3306 | Untuk migration test wajib memakai override env proses eksplisit + pre-check `@@port`/`DATABASE()`; `.env` tidak diubah; tidak ada config cache. |
| Test default `phpunit.xml` memakai SQLite in-memory | Regression suite tidak otomatis menguji MariaDB | Test SQLite tetap terpisah; pengujian MariaDB harus memakai environment/process khusus. |
| `MySqlSmokeTest` hardcoded ke `mysql`/`orbit` | Tidak boleh dijalankan terhadap DB pengguna | Belum dijalankan; jangan jalankan sampai harness diarahkan ke instance uji. |
| Drive C hanya 0,93 GB bebas | Instalasi/temp di C berisiko | Seluruh komponen MariaDB berada di D; C tidak berubah. |
| RAM tersedia ~3,92 GB saat preflight; MariaDB buffer pool 256M | Konsumsi memori bertambah dengan instance kedua | Buffer pool dibatasi; proses MySQL tetap normal; pantau jika beban uji berat. |
| Instalasi bergantung pada proses PID 5672 saat ini | Jika proses berhenti, environment tidak siap sampai di-start ulang | Start/stop melalui perintah terdokumentasi; tidak ada perubahan permanen pada Laragon. |
| File `data\my.ini` generatif | Dapat membingungkan karena ada dua `my.ini` | Server efektif selalu dijalankan dengan `--defaults-file=...\etc\my.ini`; `data\my.ini` hanya artefak generator. |
| `mariadb-admin shutdown` membutuhkan password root | Operator perlu membaca file secrets lokal | Credential tersedia di `secrets\credentials.txt` (di luar repo); jangan commit/cetak. |
| Instalasi ini belum membuktikan kompatibilitas resmi penuh | Klaim kompatibilitas prematur dapat menyesatkan | Status kompatibilitas tetap **belum tervalidasi** sampai hasil migration/trigger/locking test ada. |

---

## 13. Langkah Selanjutnya untuk Pengujian ORBIT

Environment saat ini **siap** untuk melanjutkan migration test ORBIT, tetapi **belum ada migration/test yang dijalankan**. Tahap berikutnya memerlukan **persetujuan eksplisit terpisah**.

### 13.1 Rekomendasi Menjalankan Migration pada Database Uji (setelah disetujui)

Jangan mengubah `.env` atau `config/database.php`. Gunakan override environment proses pada satu sesi PowerShell, dengan password dibaca dari `D:\laragon\mariadb-orbit-test\secrets\credentials.txt` (jangan ditulis di command history/laporan):

```powershell
# Contoh kerangka aman (isi $env:DB_PASSWORD dari file secrets lokal)
$env:DB_CONNECTION = 'mariadb'
$env:DB_HOST       = '127.0.0.1'
$env:DB_PORT       = '3307'
$env:DB_DATABASE   = 'orbit_mariadb_test'
$env:DB_USERNAME   = 'orbit_test'
$env:DB_PASSWORD   = '<baca dari secrets lokal>'
```

Pre-check wajib sebelum menjalankan migration (harus menunjukkan driver `mariadb`, port `3307`, datadir MariaDB uji, database `orbit_mariadb_test`; jika tidak, batalkan):

```powershell
php artisan tinker --execute="echo config('database.default') . PHP_EOL . DB::connection()->getDriverName() . PHP_EOL; $r = DB::selectOne('select @@port as port, @@datadir as dir, database() as db'); echo $r->port . PHP_EOL . $r->dir . PHP_EOL . $r->db . PHP_EOL;"
```

Setelah pre-check sesuai dan disetujui:

- Jalankan migration hanya ke `orbit_mariadb_test` di port 3307 (misalnya `php artisan migrate --force`); **jangan pernah** mengarah ke `orbit` atau port 3306.
- Jangan menjalankan rollback/fresh/import data pengguna.
- Jangan menjalankan `MySqlSmokeTest` tanpa penyesuaian harness karena hardcoded ke `mysql`/`orbit`.
- Hentikan sesi PowerShell setelah selesai agar override env tidak terbawa.
- Tutup/hentikan instance MariaDB hanya bila diminta; jika dihentikan, gunakan `mariadb-admin` dengan password root dari file secrets.

### 13.2 Tahapan Pengujian yang Disarankan Setelah Migration Berhasil

1. Verifikasi 17 migration berjalan dan seluruh tabel/trigger terbentuk di `orbit_mariadb_test` dengan engine InnoDB.
2. Verifikasi trigger `000006`/`000007` dan `SIGNAL SQLSTATE '45000'` di MariaDB.
3. Verifikasi locking/konkurensi `F-05`, `F-06`, `M-02`–`M-05`, `C-01`/`M-07`.
4. Uji rollback guard/backfill pada database uji (bukan database pengguna).
5. Perbarui `docs/orbit-backend-final-status.md` dan dokumen terkait berdasarkan bukti aktual.
6. Jika MariaDB dinyatakan kompatibel, baru pertimbangkan pendaftaran MariaDB di Laragon/dokumentasi target resmi.

---

### Ringkasan Status Akhir Tahap 3–6

| Pertanyaan | Jawaban |
| :--- | :--- |
| MariaDB tersedia? | **Ya — terpasang dan berjalan.** |
| Versi terpasang | **MariaDB 11.4.14 LTS (11.4.14-MariaDB)** |
| Port MariaDB | **127.0.0.1:3307** |
| Lokasi data directory | **`D:\laragon\mariadb-orbit-test\data\`** |
| Status koneksi | **VERIFIED** — SQL dan Laravel `driver=mariadb` berhasil; database uji kosong. |
| Status MySQL 8.0.30 | **VERIFIED** — tetap berjalan di port 3306 (PID 2108 & 18620). |
| Status database `orbit` | **VERIFIED** — utuh, 35 tabel, 0 trigger, 14 migration. |
| Environment aman untuk pengujian? | **Ya — terisolasi dan terverifikasi**; credential lokal di luar repo. |
| Siap melanjutkan migration test ORBIT? | **Ya, siap secara environment**, tetapi **belum dieksekusi** dan memerlukan persetujuan terpisah sebelum menjalankan migration. |
