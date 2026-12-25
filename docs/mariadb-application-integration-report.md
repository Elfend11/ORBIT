# ORBIT - MariaDB Application Integration Test & Backend Hardening

## 1. Ringkasan Eksekutif

Pengujian aplikasi penuh terhadap MariaDB 11.4.14 **BLOCKED**. Pada saat eksekusi, hanya MySQL 8.0.30 listener port 3306 yang aktif; tidak ada listener pada port 3307 dan environment data-directory D:\laragon tidak tersedia pada proses workspace saat ini.

Pengerasan backend kecil yang dapat dibuktikan dari struktur kode sudah diterapkan, termasuk:

- Lock baris LPJ untuk review, verification, dan rejection.
- Lock program kerja pada recalculation progress dan manual adjustment.
- Retry transaction kritis sebanyak tiga percobaan.
- Mapping respons aman untuk SQLSTATE 45000, 1213, dan 1205.
- Konfigurasi InnoDB untuk koneksi MariaDB dan MySQL.
- Guard MySQL smoke-test yang tidak lagi hardcode database orbit.

Regression SQLite penuh setelah perubahan menghasilkan baseline yang sama:

- 211 passed
- 1 skipped
- 2076 assertions
- 0 failed
- Exit code 0

## 2. Identitas Environment Pengujian

| Item | Hasil |
| :--- | :--- |
| PHP | 8.5.5 |
| Target database | orbit_mariadb_test |
| Host/port target | 127.0.0.1:3307 |
| Driver Laravel | mariadb |
| MariaDB saat eksekusi | NOT AVAILABLE / port 3307 tidak listening |
| MySQL saat eksekusi | 8.0.30 listener port 3306 aktif |
| .env | Tidak diubah |
| Database 3306 | Tidak diakses untuk operasi tulis |
| Test harness | Target guard aktif pada suite MariaDB |

Credential tidak ditampilkan atau disimpan dalam laporan ini.

## 3. Hasil Test Harness dan Persiapan

| Pemeriksaan | Status | Bukti |
| :--- | :--- | :--- |
| Konfigurasi phpunit.mariadb.xml | PASS | Target mariadb, 127.0.0.1, 3307, orbit_mariadb_test |
| MariaDbTestGuard | PASS | Guard fail-closed tersedia |
| Reset data terisolasi | NOT TESTED | Tidak dijalankan karena koneksi 3307 ditolak |
| Synthetic cleanup | NOT TESTED | Tidak ada perubahan/destructive operation terhadap target |
| Credential secrecy | PASS | Tidak ada credential dilaporkan |
| Port 3307 readiness | BLOCKED | Tidak ada listener |
| Port 3306 isolation | PASS | Hanya MySQL port 3306 terlihat; tidak ada operasi ORBIT pada port tersebut |

## 4. Hasil Application Integration per Modul

| Modul | Status | Catatan |
| :--- | :--- | :--- |
| Authentication | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Role-Based Access Control | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Admin management | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Organization profile draft/publish | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Member management | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Division dan position | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Work program | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Task management | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Task verification/rejection | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Agenda | BLOCKED | Tidak dapat setup koneksi MariaDB |
| LPJ lifecycle/document versioning | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Finance | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Report PDF/XLSX/DOCX | BLOCKED | MariaDB runtime tidak tersedia; export sudah lulus pada SQLite |
| Evaluation | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Public content | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Consent/public statistics | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Private file storage | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Audit log | BLOCKED | Tidak dapat setup koneksi MariaDB |
| Dashboard | BLOCKED | Tidak dapat setup koneksi MariaDB |

## 5. Hasil Transaction dan Concurrency

| Uji | Status | Catatan |
| :--- | :--- | :--- |
| LPJ concurrent update | NOT TESTED | Koneksi terpisah tidak tersedia |
| LPJ verify/reject bersamaan | NOT TESTED | Koneksi terpisah tidak tersedia |
| Revision/document versioning concurrency | NOT TESTED | Koneksi terpisah tidak tersedia |
| Verified LPJ direct modification | NOT TESTED pada MariaDB; SQLite PASS pada suite state machine | Trigger integritas sebelumnya sudah diverifikasi pada laporan migration |
| Progress manual override sticky | NOT TESTED pada MariaDB; SQLite PASS | Lock program kerja ditambahkan |
| Concurrent task update/progress | NOT TESTED | Koneksi terpisah tidak tersedia |
| Concurrent verification/rejection | NOT TESTED | Koneksi terpisah tidak tersedia |
| Rejection reason mandatory | NOT TESTED pada MariaDB; SQLite PASS | Guard status tetap ada |
| Finance concurrent income/expense | NOT TESTED | Koneksi terpisah tidak tersedia |
| Balance consistency | NOT TESTED pada MariaDB; SQLite PASS | |
| Partial transaction failure | NOT TESTED pada MariaDB; SQLite PASS | |
| Last active Secretary guard | NOT TESTED pada MariaDB; SQLite PASS | Lock role dan admin sudah ada |
| Real separate database connections | NOT TESTED | Worker harness ada, tetapi server 3307 tidak tersedia |

## 6. Hasil Pengujian LPJ dan Progress

Pengerasan diterapkan pada LPJ review, verification, rejection, dan progress recalculation:

- LPJ document row lock sebelum perubahan state.
- Verified LPJ tetap dilindungi trigger dan guard aplikasi.
- Progress recalculation mengunci WorkProgram sehingga task update yang concurrent dihitung dalam transaksi teratur.
- Manual override tetap sticky karena recalculation hanya mengubah final progress jika belum ada ProgressAdjustment.
- Critical transaction menggunakan retry sebanyak tiga percobaan.

Status runtime MariaDB: BLOCKED karena instance tidak aktif.

## 7. Hasil Deadlock dan Lock Timeout

| Uji | Status |
| :--- | :--- |
| MariaDB real deadlock dengan worker terpisah | NOT TESTED |
| Real lock wait timeout 1205 | NOT TESTED |
| Synthetic 1213 mapping 409 | NOT TESTED pada runtime MariaDB; mapper aplikasi ditambahkan |
| Synthetic 1205 mapping 409 | NOT TESTED pada runtime MariaDB; mapper aplikasi ditambahkan |
| Retry 1213/1205 pada transaction kritis | NOT TESTED pada MariaDB; configured attempts=3 |

## 8. Hasil Mapping SQLSTATE 45000

Pemetaan aman ditambahkan pada handler exception Laravel:

- SQLSTATE 45000 -> HTTP 422, pesan integritas tanpa detail SQL.
- SQLSTATE 40001/1213 -> HTTP 409, pesan conflict/retry.
- SQLSTATE HY000/1205 -> HTTP 409, pesan conflict/retry.

Status runtime: NOT TESTED pada MariaDB karena 3307 tidak aktif. Validasi trigger 45000 sebelumnya tercatat pada laporan migration dari environment MariaDB yang saat itu aktif.

## 9. Temuan dan Risiko

### Temuan dengan Perubahan

| Temuan | Risiko | Perubahan |
| :--- | :--- | :--- |
| LPJ review/verify/reject tidak mengunci row secara eksplisit | High | Row lock ditambahkan |
| Progress recalculation tidak mengunci WorkProgram | High | Row lock dan transaction ditambahkan |
| Transaction kritis tidak memiliki retry eksplisit | Medium | Retry 3 percobaan ditambahkan |
| Exception SQLSTATE belum dipetakan pada bootstrap aplikasi | Medium | Mapper 45000/1213/1205 ditambahkan |
| Database connection engine tidak eksplisit | Low | engine InnoDB ditetapkan |
| MySQL smoke-test hardcode database orbit | High | Wajib opt-in melalui environment eksplisit, memblokir MariaDB test database dan port 3307 |

### Risiko Sisa

- Integrasi, concurrency, dan real lock/deadlock pada MariaDB belum terbukti pada eksekusi terbaru.
- Instance terisolasi 3307 harus dijalankan kembali sebelum suite dapat dijalankan.
- Hardening retry menggunakan retry transaction Laravel 3 percobaan; dampaknya terhadap lock timeout 1205 masih memerlukan verifikasi real MariaDB.
- Tidak ada bukti synthetic data tersisa pada target karena reset/concurrency tidak dijalankan.

## 10. Regression SQLite

Hasil penuh:

- 211 passed
- 1 skipped
- 2076 assertions
- 0 failed
- Exit code 0

Perbandingan baseline: sama persis dengan baseline 211 passed, 1 skipped, 2076 assertions.

Dependency export yang hilang dipulihkan dari lockfile dan GD diaktifkan pada konfigurasi PHP runtime. Dependency restore tidak mengubah composer.json atau composer.lock.

## 11. Pemeriksaan Integritas Database

Pemeriksaan akhir listener:

- Port 3306: aktif dengan MySQL.
- Port 3307: tidak aktif.
- Tidak ada migration, rollback, truncate, cleanup, atau data synthetic dijalankan terhadap port 3307.
- Tidak ada operasi tulis dijalankan pada MySQL port 3306.
- Tidak ada bukti cleanup yang dapat dijalankan karena koneksi target blokir sebelum setup test.

## 12. Perubahan Kode

File yang berubah:

- app/Services/LpjService.php
- app/Services/ProgressService.php
- app/Services/TaskService.php
- bootstrap/app.php
- config/database.php
- tests/Feature/MySqlSmokeTest.php

Perubahan runtime environment:

- PHP GD diaktifkan pada konfigurasi PHP workspace.
- Vendor dependencies di-restore dari composer.lock.

Tidak ada perubahan pada .env atau migration.

## 13. Pengujian Belum Dilakukan atau Terblokir

- Seluruh MariaDB module integration test: BLOCKED.
- Semua concurrency test: BLOCKED.
- Real MariaDB deadlock: BLOCKED.
- Real 1205 lock timeout: BLOCKED.
- Real SQLSTATE 45000 mapping pada MariaDB: BLOCKED.
- Final mariadb-check target: BLOCKED.
- Synthetic cleanup pada target: BLOCKED.

## 14. Rekomendasi Tahap Berikutnya

1. Nyalakan kembali instance MariaDB terisolasi pada 127.0.0.1:3307.
2. Pastikan data-directory dan database orbit_mariadb_test tersedia.
3. Jalankan phpunit.mariadb.xml sekali lagi setelah guard target PASS.
4. Jalankan concurrency worker untuk LPJ, progress, task, finance, dan admin.
5. Jalankan real 1213/1205 dan SQLSTATE 45000 verification.
6. Jalankan mariadb-check dan verifikasi 0 synthetic data tersisa.
7. Jangan menyentuh MySQL 3306 atau database orbit.
