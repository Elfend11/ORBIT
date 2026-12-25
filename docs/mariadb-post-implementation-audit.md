# ORBIT - MariaDB Post-Implementation Audit

## 1. Ringkasan Eksekutif

Audit pasca-implementasi Tahap 1 dilakukan secara read-only terhadap repository, working tree, vendor autoload, manifest Composer, dan baseline regresi SQLite. Tahap 2 kemudian menyelesaikan blocker autoload/reproducibility yang ditemukan.

**Keputusan akhir (setelah Tahap 2):** **READY FOR COMMIT**

Status Tahap 1 (awal): **NOT READY FOR COMMIT** karena patch manual pada generated vendor autoload dan reproducibility Composer belum terbukti.

Hasil Tahap 2:
- Patch manual Smalot pada generated autoload dihapus dengan regenerasi autoload melalui Composer (tanpa edit manual file generated).
- `Smalot\PdfParser\Parser` ter-load dari autoload Composer yang bersih (PSR-0 mapping dari package).
- `composer.json` / `composer.lock` tetap konsisten dan tidak diubah.
- Validasi Composer, verifikasi autoload PDF/DOCX/XLSX, test LPJ format/report export, dan full SQLite regression lulus.

Sisa risiko (bukan blocker commit source):
- `composer dump-autoload --optimize` (dipicu oleh config `optimize-autoloader: true`) hang pada environment ini (PHP 8.5.5 / Composer 2.9.7 / Windows); dump non-optimized selesai normal. Perlu diperhatikan pada Tahap 6 (fresh install simulation).

## 2. Identitas Repository dan Branch

| Item | Bukti |
|---|---|
| Repository path | `C:\xampp\htdocs\orbit` |
| Remote | `origin https://github.com/Rivgoo/orbit` |
| Branch aktif | `main` |
| Tracking | `main...origin/main` |
| HEAD commit | `3ef3dda docs: add MariaDB validation and backend audit reports` |
| Working tree (saat audit) | Dirty (6 file modified tracked, 1 untracked docs existing + laporan audit ini) |

Bukti perintah:
- `git status --short --branch` => `## main...origin/main`, 6 modified, 1 untracked.
- `git log --oneline -10` => HEAD `3ef3dda`.
- `git branch --show-current` => `main`.

## 3. Inventaris Perubahan

### 3.1 Tracked Modified Files (source/config/test)

| File | Status | Ringkasan |
|---|---|---:|
| `app/Services/LpjService.php` | M | Lock row `LpjDocument` (`lockForUpdate`) pada review/verify/reject; transaction retry `, 3`; snapshot/audit memakai row terkunci. |
| `app/Services/ProgressService.php` | M | `recalculate()` dibungkus transaction + lock `WorkProgram`; `adjustManually()` lock `WorkProgram`; retry `, 3`. |
| `app/Services/TaskService.php` | M | Menambah retry `, 3` pada transaction verify/reject. |
| `bootstrap/app.php` | M | Menambah JSON exception mapper untuk `QueryException`: SQLSTATE `45000` => 422, `40001/1213` => 409, `HY000/1205` => 409. |
| `config/database.php` | M | `engine` diubah dari `null` menjadi `'InnoDB'` pada koneksi `mysql` dan `mariadb`. |
| `tests/Feature/MySqlSmokeTest.php` | M | Smoke test tidak lagi hardcode DB `orbit`; membutuhkan env opt-in eksplisit (`ORBIT_MYSQL_SMOKE_DATABASE/PORT/HOST`) dan menolak target MariaDB test (`orbit_mariadb_test`, port 3307). |

`git diff --stat`:
- 6 files changed, 103 insertions(+), 58 deletions(-)

### 3.2 Untracked Docs

| File | Status | Catatan |
|---|---|---|
| `docs/mariadb-application-integration-report.md` | ?? (existing) | Laporan integrasi/hardening MariaDB. Berisi bukti penting (blocked MariaDB runtime, baseline regression, perubahan). Dipertahankan. |
| `docs/mariadb-post-implementation-audit.md` | ?? (laporan ini) | Laporan audit Tahap 1 + hasil cleanup Tahap 2. |

### 3.3 Manifest/Lock Composer

- `git status` tidak menampilkan `composer.json` atau `composer.lock`.
- `composer validate --no-check-all --strict` => `./composer.json is valid`.
- `composer.lock` mengunci `smalot/pdfparser` v2.15.0.
- Tidak ada perubahan versi dependency.

## 4. Audit Perubahan Source Code (Tahap 1)

### 4.1 LPJService
- `store()` / `extract()` memakai `DB::transaction(..., 3)`.
- `updateExtraction()`, `verify()`, `reject()` lock row `LpjDocument` (`lockForUpdate`) dan memakai row terkunci untuk guard status, update, audit snapshot, dan return.
- Status guard existing tetap dipertahankan.

### 4.2 ProgressService
- `recalculate()` transaction + lock `WorkProgram`; auto progress dihitung ulang; `final_progress` hanya di-set otomatis bila belum ada manual adjustment.
- `adjustManually()` lock `WorkProgram`, simpan adjustment, update `final_progress`.
- Keduanya retry `, 3`.

### 4.3 TaskService
- Retry `, 3` pada transaction `verify()` dan `reject()`.

### 4.4 bootstrap/app.php
- JSON `QueryException` mapper: `45000` => 422; `40001/1213` => 409; `HY000/1205` => 409.
- Non-JSON request tetap ke default handling.
- Tidak mengekspos detail SQL.

### 4.5 config/database.php
- `mysql.engine` => `InnoDB`
- `mariadb.engine` => `InnoDB`

### 4.6 tests/Feature/MySqlSmokeTest.php
- Butuh env opt-in eksplisit (`ORBIT_MYSQL_SMOKE`, `ORBIT_MYSQL_SMOKE_DATABASE`, `ORBIT_MYSQL_SMOKE_PORT`, optional host).
- Menolak target `orbit_mariadb_test` dan port `3307`.
- Mencegah smoke test menyentuh DB user secara tidak sengaja.

## 5. Temuan Autoload (Tahap 1) dan Cleanup (Tahap 2)

### 5.1 Temuan Awal (Tahap 1)

File vendor lokal yang diperiksa (tidak tracked git):
- `vendor/composer/autoload_psr4.php`
- `vendor/composer/autoload_static.php`
- `vendor/composer/autoload_real.php`
- `vendor/composer/autoload_namespaces.php`

Patch manual terdeteksi:
- `autoload_real.php` berisi injeksi manual: `$loader->addPsr4('Smalot\\PdfParser\\', __DIR__ . '/../smalot/pdfparser/src/Smalot/PdfParser');`
- `autoload_static.php` berisi entri PSR-4 manual untuk `Smalot\PdfParser\`.
- `autoload_psr4.php` dan `autoload_namespaces.php` tidak memiliki entri Smalot.

Package `smalot/pdfparser` (v2.15.0, lockfile) mendeklarasikan autoload PSR-0:
```json
"autoload": {
  "psr-0": {
    "Smalot\\PdfParser\\": "src/"
  }
}
```

Kesimpulan Tahap 1: patch manual generated file, tidak reproducible.

### 5.2 Penyebab Timeout Composer Dump-Autoload

Percobaan awal `composer dump-autoload` (dengan config project `optimize-autoloader: true`) hang pada tahap "Generating optimized autoload files" tanpa output lanjutan (CPU aktif, tidak selesai). Dibuktikan dengan dua percobaan background; proses dihentikan dan autoload dipulihkan dari backup saat percobaan pertama.

Diagnosis:
- Composer: 2.9.7 (PHP 8.5.5, Windows).
- `composer dump-autoload --no-scripts --no-plugins` selesai normal ketika optimization dinonaktifkan sementara (config lokal sementara diubah lalu dikembalikan; `composer.json` akhir dipastikan kembali sama).
- Hang terkait jalur optimize/classmap scan di environment ini.

### 5.3 Tindakan Cleanup (Tanpa Patch Manual)

Tindakan yang dilakukan:
1. Backup sementara file autoload vendor (temp opencode) sebelum percobaan.
2. Menjalankan regenerasi autoload melalui Composer: `php "C:\ProgramData\ComposerSetup\bin\composer.phar" dump-autoload --no-scripts --no-plugins --no-interaction` (berhasil, exit normal).
3. Memastikan `composer.json` tetap tidak berubah setelah percobaan config sementara (dikembalikan).
4. Tidak mengedit file generated autoload secara manual.

Hasil autoload setelah regenerasi Composer (bersih):
- `vendor/composer/autoload_namespaces.php` berisi mapping PSR-0 Smalot: `'Smalot\\PdfParser\\' => array($vendorDir . '/smalot/pdfparser/src')` (benar).
- `vendor/composer/autoload_real.php` **tidak** berisi injeksi manual Smalot.
- `vendor/composer/autoload_static.php` berisi entri Smalot pada bagian PSR-0 (hasil generate Composer), bukan injeksi PSR-4 manual.
- `vendor/composer/autoload_psr4.php` tidak berisi Smalot (benar untuk package PSR-0).

## 6. Verifikasi Tahap 2

| Pemeriksaan | Hasil | Bukti |
|---|---|---|
| Composer validation | PASS | `composer validate --no-check-all --strict` => `./composer.json is valid` |
| Autoload verification (Smalot) | PASS | `class_exists('Smalot\\PdfParser\\Parser')` => `true`; file: `vendor/smalot/pdfparser/src/Smalot/PdfParser/Parser.php` |
| Autoload verification (DOCX/XLSX) | PASS | `class_exists('PhpOffice\\PhpWord\\IOFactory')` => `true`; `class_exists('PhpOffice\\PhpSpreadsheet\\IOFactory')` => `true` |
| LPJ PDF/DOCX format support test | PASS | `php artisan test --compact --filter=LpjFormatSupportTest` => 7 passed (49 assertions) |
| Report/evaluation export test | PASS | `php artisan test --compact --filter=EvaluationReportingTest` => 12 passed (182 assertions) |
| Full SQLite regression | PASS | `php artisan test --compact` => 1 skipped, 211 passed (2076 assertions), 0 failed |
| Baseline comparison | PASS | Sama dengan baseline: 211 passed, 1 skipped, 2076 assertions |

## 7. Risiko / Temuan Sisa

| ID | Severity | Temuan | Dampak | Status |
|---|---|---|---|---|
| A1 | High | Patch manual generated vendor autoload Smalot. | Reproducibility rusak. | **Resolved** (regenerasi Composer bersih, verifikasi class_exists PASS). |
| A2 | Medium | `composer dump-autoload` optimize hang pada environment ini. | `composer install`/dump dengan optimize bisa hang di mesin ini; perlu workaround/diagnosis saat fresh install. | **Mitigated/Documented** (dump non-optimized sukses; config tidak diubah; risiko dicatat untuk Tahap 6). |
| A3 | Low | `docs/mariadb-application-integration-report.md` untracked. | Perlu keputusan commit. | **Retained** (bukti penting, tidak dihapus). |
| A4 | Low | Mapper QueryException hanya aktif untuk `expectsJson()`. | Request web non-JSON tetap default handling. | Open (by design/scope). |
| A5 | Low | Smoke test menolak target MariaDB test (`orbit_mariadb_test`, port 3307). | Butuh harness MariaDB terpisah. | Open (by design). |

## 8. File yang Diinspeksi / Bukti

- `git status --short --branch`, `git log --oneline -10`, `git diff --stat`, `git diff --name-only`
- Diff source: `app/Services/LpjService.php`, `app/Services/ProgressService.php`, `app/Services/TaskService.php`, `bootstrap/app.php`, `config/database.php`, `tests/Feature/MySqlSmokeTest.php`
- `docs/mariadb-application-integration-report.md`
- `composer.json`, `composer.lock`
- `vendor/composer/autoload_psr4.php`, `vendor/composer/autoload_static.php`, `vendor/composer/autoload_real.php`, `vendor/composer/autoload_namespaces.php`
- `vendor/smalot/pdfparser/composer.json`
- `phpunit.xml`

## 9. Keputusan Akhir Tahap 2

**READY FOR COMMIT**

Alasan:
- Blocker A1 (manual patch generated autoload) terselesaikan dengan regenerasi Composer bersih; tidak ada patch manual.
- Verifikasi autoload PDF/DOCX/XLSX dan full SQLite regression PASS pada baseline yang sama (211 passed, 1 skipped, 2076 assertions).
- Tidak ada perubahan dependency/manifest lockfile, tidak ada perubahan business rule, tidak ada perubahan `.env`/DB/migration/frontend.

Catatan untuk tahap berikutnya:
- Saat Tahap 6 (Local Installation Test), perhatikan risiko optimize-autoloader hang pada environment ini. Jika `composer install` hang pada langkah autoload optimize, gunakan diagnosis terkontrol (mis. jalankan dengan output verbose ke file, atau workaround environment) tanpa mengubah dependency/business rule.

## 10. Batasan Audit

- Tidak mengubah source code aplikasi.
- Tidak mengubah `.env`, tidak menyentuh MySQL 3306/database `orbit`, tidak menjalankan migration.
- Tidak mengubah frontend, dependency version, atau business rules.
- Tidak commit/push.
- File autoload vendor diregenerasi oleh Composer (bukan edit manual). `composer.json` sempat diubah sementara untuk diagnosis optimize-hang lalu dikembalikan ke isi semula.
