# ORBIT Final Remediation Follow-Up Report

**Project:** ORBIT — Organization Management & Monitoring System  
**Report date:** 22 December 2026  
**Repository baseline:** commit `73cf765` (`Complete ORBIT backend remediation phases 1-3`)  
**Scope:** Tindak lanjut final consolidation audit untuk C-01/M-07, pengujian regresi, sinkronisasi dokumentasi, dan persiapan validasi MySQL 8.0+  
**Overall status:** **NOT PRODUCTION-READY** — MySQL 8.0+ validation remains **BLOCKED**, `M12-03` remains **In Progress**, and `docs/requirement.md` remains **Draft**

> Pekerjaan ini tidak mengubah `.env`, frontend, dependency, migration, `docs/requirement.md`, atau arsitektur yang disetujui. Tidak ada operasi database destruktif, rollback database, commit, atau push yang dilakukan. Semua perubahan source dan dokumentasi masih berupa perubahan working tree di atas `73cf765`.

---

## A. Executive Summary

- Baseline Git diverifikasi pada `73cf765`; sebelum tindak lanjut hanya terdapat `docs/final-consolidation-report.md` sebagai file untracked.
- C-01/M-07 diverifikasi dari kode aktual: `AdminService::deactivate()` tidak memiliki perlindungan terhadap Sekretaris aktif terakhir, sementara `AdminPolicy::deactivate()` mengizinkan Ketua menonaktifkan Sekretaris. Test lama bahkan menonaktifkan satu-satunya Sekretaris aktif.
- Perbaikan service-layer diterapkan di `app/Services/AdminService.php`: guard `assertAnotherActiveSecretaryExists()` dipanggil di dalam `DB::transaction()` pada `deactivate()` dan juga digunakan pada perubahan peran di `update()`. Guard mengunci baris role Sekretaris bersama (`Role::...->lockForUpdate()`) dan memeriksa Sekretaris aktif lain dengan `lockForUpdate()`. Bila tidak ada Sekretaris aktif lain, deaktivasi ditolak dengan pesan yang jelas.
- Otorisasi tidak diubah: Ketua tetap dapat menonaktifkan Sekretaris bila masih ada Sekretaris aktif lain; Sekretaris tetap dapat menonaktifkan admin lain selain dirinya; aktivasi dan pembuatan akun tetap khusus Sekretaris aktif. Penolakan memakai pesan: `Sekretaris aktif terakhir tidak dapat dinonaktifkan. Tambahkan atau aktifkan Sekretaris lain terlebih dahulu.`
- `tests/Feature/AdminAccountManagementTest.php` diperluas dari 11 menjadi **17 test / 151 assertions**, mencakup seluruh skenario wajib termasuk invariant deaktivasi berurutan.
- Regression suite penuh `php artisan test --compact` lulus: **211 passed, 1 skipped, 2076 assertions, 0 failed**, exit code `0`, durasi `47.33s` pada SQLite in-memory. Satu test yang di-skip adalah `MySqlSmokeTest` opt-in.
- Dokumentasi disinkronkan: `docs/tasks.md`, `docs/final-audit-report.md`, `docs/final-consolidation-report.md`, dan `README.md`. Riwayat temuan audit sebelumnya dipertahankan. `docs/requirement.md` tetap Draft dan tidak diubah.
- Validasi MySQL 8.0+ tetap **BLOCKED** karena tidak tersedia environment MySQL 8.0+ terisolasi yang sah; tidak ada migration yang dijalankan terhadap database development/pengguna. Checklist persiapan lengkap ada di Bagian F.
- Keterbatasan penting: SQLite tidak mengeksekusi locking InnoDB secara nyata. Mekanisme role-row lock untuk dua permintaan deaktivasi benar-benar bersamaan tetap harus dibuktikan di MySQL 8.0+ staging. Keberhasilan test SQLite bukan bukti kesiapan production.

---

## B. Temuan dan Tindakan

| Finding | Status Sebelumnya | Tindakan | Status Terbaru |
| :--- | :--- | :--- | :--- |
| **C-01** — Dokumentasi audit sebelumnya mengklaim perlindungan Sekretaris terakhir, padahal deaktivasi tidak dilindungi. | **NOT FIXED** | Menambahkan guard service-layer di `AdminService::deactivate()`; menggunakan guard yang sama pada `AdminService::update()`; memperluas test; menyinkronkan `docs/final-audit-report.md`, `docs/tasks.md`, dan `docs/final-consolidation-report.md`. | **VERIFIED (follow-up; SQLite)** — riwayat temuan asli dipertahankan; validasi concurrency InnoDB tetap di bawah `M12-03`. |
| **M-07** — Aturan akun admin (peran, self, Sekretaris terakhir, audit) belum lengkap untuk deaktivasi. | **PARTIALLY VERIFIED** | Menambahkan `assertAnotherActiveSecretaryExists()` dengan transaksi + row lock role Sekretaris; memanggilnya dari `deactivate()` dan `update()`; menambah 6 test baru di `AdminAccountManagementTest`. | **VERIFIED (SQLite; MySQL concurrency pending)** — 17 test / 151 assertions lulus. |
| **F-10** — Inkonsistensi dokumentasi. | **PARTIALLY VERIFIED** | Memperbaiki header `docs/tasks.md`, status/bukti `M-07`, klaim `M-07` di `docs/final-audit-report.md` dan `docs/final-consolidation-report.md`, serta total test di `README.md`. | **PARTIALLY VERIFIED** — sisa lingkup: status Draft `docs/requirement.md` (butuh otorisasi eksplisit) dan redaksi jumlah migration historis di `docs/tasks.md:23`. |
| **Validasi MySQL 8.0+** — migration, enum, trigger `SIGNAL`, lock/unique/FK InnoDB, backfill, rollback, smoke test. | **BLOCKED** | Memeriksa kebutuhan dan menyusun checklist persiapan pada Bagian F; tidak menjalankan migration atau operasi database. | **BLOCKED** — hanya MariaDB 10.4.32 yang tercatat tersedia; tidak ada target MySQL 8.0+ terisolasi yang diotorisasi. |
| **`M12-03`** — Validasi target dan kesiapan deployment. | **In Progress** | Tidak menaikkan status; mencatat prasyarat dan langkah lanjutan. | **In Progress** — bergantung pada validasi MySQL 8.0+ staging dan smoke test opt-in. |
| **`docs/requirement.md`** — Status dokumen. | **Draft** | Tidak diubah sesuai batasan mutlak. | **Draft** — finalisasi membutuhkan otorisasi eksplisit. |

---

## C. Implementasi Perbaikan

### C.1 File yang Diubah

| File | Alasan dan Penjelasan Teknis |
| :--- | :--- |
| `app/Services/AdminService.php` | Menambahkan helper privat `assertAnotherActiveSecretaryExists(Admin $target, string $message)`. Helper hanya aktif bila target aktif dan ber-role Sekretaris; mengunci baris role Sekretaris bersama dengan `lockForUpdate()->firstOrFail()`, lalu mengambil ID Sekretaris aktif lain (selain target) dengan `lockForUpdate()`. Bila kosong, melempar `RuntimeException` dengan pesan yang diberikan. `deactivate()` memanggil helper setelah memastikan target aktif dan sebelum update/audit, sehingga deaktivasi Sekretaris terakhir ditolak dan tidak menghasilkan audit `deactivate`. `update()` memakai helper yang sama saat perubahan peran, mempertahankan pesan lama. |
| `tests/Feature/AdminAccountManagementTest.php` | Menyesuaikan test Ketua deaktivasi Sekretaris agar tersedia Sekretaris aktif lain; menambahkan 6 test baru dan helper `createAdmin()`. Total 17 test / 151 assertions. |
| `docs/tasks.md` | Mengubah header status menjadi `In Progress (backend implemented; MySQL 8.0+ validation pending)`; memperbarui status/bukti `M-07`; menambahkan bagian `Tindak Lanjut C-01 / M-07 (22 Desember 2026)`. |
| `docs/final-audit-report.md` | Memperbarui matrix/detail `M-07` menjadi VERIFIED dengan guard deaktivasi dan 17 test, mempertahankan caveat MySQL; menambahkan addendum follow-up. |
| `docs/final-consolidation-report.md` | Memperbarui status `M-07`/`C-01`, total test, readiness, blocked activities, dan langkah berikutnya; mempertahankan riwayat audit asli dan menambahkan Section 20 addendum. |
| `README.md` | Memperbarui total test menjadi 211 passed / 1 skipped / 2076 assertions / durasi 47.33s dan menambahkan catatan tindak lanjut C-01/M-07. |
| `docs/orbit-remediation-followup-report.md` | Laporan tindak lanjut ini (file baru). |

### C.2 Perilaku yang Dijaga

- Deaktivasi diri tetap ditolak: `Anda tidak dapat menonaktifkan akun sendiri.`
- Deaktivasi target yang sudah nonaktif tetap ditolak: `Akun admin sudah nonaktif.`
- Perubahan peran diri sendiri tetap ditolak: `Anda tidak dapat mengubah peran akun sendiri.`
- Perubahan peran Sekretaris aktif terakhir tetap ditolak: `Perubahan peran ditolak karena sistem harus memiliki minimal satu Sekretaris aktif.`
- Audit `deactivate` hanya tercatat saat deaktivasi benar-benar berhasil; penolakan guard tidak meninggalkan audit deaktivasi.
- `AdminPolicy` dan route tidak diubah; tidak ada perubahan hak akses role lain.
- Invarian yang dilindungi: setiap transisi melalui service tidak boleh mengurangi jumlah Sekretaris aktif menjadi nol. Guard menggunakan baris role Sekretaris sebagai serialization point untuk perubahan yang dapat mengurangi kapasitas Sekretaris pada InnoDB.

### C.3 Repository State

- Baseline: `73cf765`.
- Perubahan follow-up belum di-commit/di-push (sesuai batasan).
- Tidak ada perubahan `.env`, frontend, `composer.json`/dependency, migration, `docs/requirement.md`, atau file sensitif lain.

---

## D. Automated Testing

### D.1 Targeted Test

Command:

```text
php artisan test tests/Feature/AdminAccountManagementTest.php --compact
```

Hasil aktual:

```text
PASS  Tests\Feature\AdminAccountManagementTest
17 passed, 151 assertions
Exit code: 0
Duration: 3.42s
```

Cakupan test baru/terkait:

1. Ketua mencoba menonaktifkan satu-satunya Sekretaris aktif → `422` dengan pesan guard, Sekretaris tetap aktif, tidak ada audit deactivate.
2. Ketua menonaktifkan Sekretaris saat masih ada Sekretaris aktif lain → berhasil, Sekretaris lain tetap aktif.
3. Deaktivasi akun non-Sekretaris (contoh: Ketua lain) oleh Sekretaris → tetap berjalan normal.
4. Sekretaris nonaktif tidak dihitung sebagai Sekretaris aktif → deaktivasi Sekretaris aktif terakhir tetap ditolak.
5. Dua permintaan deaktivasi berurutan tidak dapat menghabiskan seluruh Sekretaris aktif → permintaan pertama berhasil, permintaan kedua ditolak, tersisa satu Sekretaris aktif. (Catatan: ini invariant test berurutan, bukan simulasi race InnoDB nyata.)
6. Otorisasi aktivasi kembali Sekretaris: Ketua mendapat `403`, Sekretaris berhasil mengaktifkan kembali.

Test lama yang disesuaikan: `test_ketua_can_only_read_and_deactivate_sekretaris` kini membuat Sekretaris aktif tambahan sebelum Ketua menonaktifkan target, sehingga tetap menguji jalur sukses yang sah.

### D.2 Regression Suite

Command:

```text
php artisan test --compact
```

Hasil aktual:

```text
Tests:    1 skipped, 211 passed (2076 assertions)
Duration: 47.33s
Exit code: 0
```

- **Passed:** 211
- **Failed:** 0
- **Skipped:** 1 (`MySqlSmokeTest`, opt-in melalui `ORBIT_MYSQL_SMOKE=1`)
- **Assertions:** 2076
- **Duration:** 47.33s
- **Exit code:** 0
- **Database test:** SQLite in-memory (`phpunit.xml`)

Perbandingan baseline konsolidasi: 205 passed, 1 skipped, 2052 assertions. Follow-up menambah 6 test dan 24 assertions, tanpa regresi pada test lain.

### D.3 Batasan Pengujian

- Test berjalan pada SQLite in-memory dan tidak memvalidasi perilaku MySQL 8.0+ maupun InnoDB locking nyata.
- SQLite mengabaikan semantik `lockForUpdate()` InnoDB, sehingga test deaktivasi berurutan tidak membuktikan bahwa dua transaksi bersamaan tidak dapat melewati guard. Pembuktian race concurrency harus dilakukan pada MySQL 8.0+ staging.
- `MySqlSmokeTest` tidak dijalankan dan tetap di-skip.

---

## E. Dokumentasi

| Dokumen | Perubahan | Konsistensi Status |
| :--- | :--- | :--- |
| `docs/tasks.md` | Header status diperbarui; `M-07` menjadi Done/terverifikasi dengan caveat SQLite/MySQL pending; bagian tindak lanjut C-01/M-07 ditambahkan. | Konsisten dengan implementasi dan hasil test; `M12-03` tetap In Progress. |
| `docs/final-audit-report.md` | Matrix/detail `M-07` diperbarui ke VERIFIED (SQLite) dengan 17 test dan bukti guard deaktivasi; addendum follow-up ditambahkan; riwayat audit dipertahankan. | Konsisten; klaim lama yang tidak akurat telah dikoreksi secara transparan. |
| `docs/final-consolidation-report.md` | Status `M-07`/`C-01`, total test, temuan, readiness, blocked activities, dan next steps diperbarui; Section 20 addendum mempertahankan riwayat asli. | Konsisten; status keseluruhan tetap NOT PRODUCTION-READY. |
| `README.md` | Total test terbaru dan catatan tindak lanjut C-01/M-07 diperbarui; peringatan bahwa SQLite bukan bukti production tetap ada. | Konsisten. |
| `docs/orbit-remediation-followup-report.md` | File laporan baru dengan struktur A–I. | Baru dan lengkap. |
| `docs/requirement.md` | Tidak diubah. | Tetap **Draft**; tidak diklaim Final/Approved. |
| `docs/deployment.md` | Tidak diubah; tetap menjadi runbook rujukan checklist MySQL 8.0+. | Status belum dijalankan pada MySQL 8.0+ tetap berlaku. |

---

## F. MySQL 8.0+ Validation

**Status: BLOCKED**

### F.1 Alasan BLOCKED

- Tidak tersedia environment MySQL 8.0+ terisolasi yang sah/terotorisasi; hanya MariaDB 10.4.32 yang terdokumentasi tersedia di environment development.
- Tujuh migration remediasi (`2026_12_19_000001`–`2026_12_19_000007`) belum dijalankan pada database development/pengguna dan tidak boleh dijalankan tanpa persetujuan eksplisit.
- Tidak ada backup terverifikasi dan change window yang disetujui untuk rehearsal target.
- SQLite test suite tidak dapat membuktikan perilaku MySQL-specific (ENUM DDL, trigger `SIGNAL`, hak akses `TRIGGER`/binary log, row lock InnoDB, unique/FK, backfill/rollback).

### F.2 Checklist Persiapan Validasi (Belum Dieksekusi)

**1. Ketersediaan staging MySQL 8.0+ terisolasi**
- [ ] Sediakan instance MySQL 8.0+ terisolasi dengan schema khusus staging; jangan gunakan schema development/pengguna.
- [ ] Gunakan kredensial least-privilege terpisah untuk runtime dan migrasi; jangan menyalin `.env` development.
- [ ] Catat versi, `sql_mode`, `log_bin`, `log_bin_trust_function_creators`, dan pastikan seluruh tabel domain InnoDB.
- [ ] Verifikasi koneksi dan schema tanpa mengekspos secret.

**2. Strategi backup dan pemulihan**
- [ ] Hentikan penulisan/maintenance mode sebelum perubahan; catat persetujuan.
- [ ] Backup logis konsisten (`mysqldump --single-transaction --routines --triggers --events`) dan backup terpisah direktori private files (`storage/app/private`).
- [ ] Simpan checksum dan waktu backup; uji restore ke instance staging terisolasi sebelum menyentuh target.
- [ ] Jangan lanjut jika backup gagal atau ukuran tidak wajar.

**3. Pemeriksaan seluruh migration (17 file, termasuk 7 remediasi)**
- [ ] Review ulang `docs/database.md` dan seluruh `database/migrations/2026_12_19_000001`–`000007`.
- [ ] Pastikan tidak ada migration remediasi tercatat `Ran` tanpa benar-benar dieksekusi.
- [ ] Jalankan `php artisan migrate --force` hanya pada target staging terisolasi yang disetujui.
- [ ] Verifikasi `php artisan migrate:status` menunjukkan seluruh 17 migration `Ran` dan jumlah baris tabel lama tidak berkurang tanpa alasan.

**4. Validasi ENUM dan constraint**
- [ ] Validasi perubahan ENUM status LPJ (5 nilai) pada migration `000002` di MySQL 8.0+.
- [ ] Validasi kolom tambahan, default, nullable, dan constraint terkait (`000001`, `000004`, `000005`).
- [ ] Validasi unique `(parent_document_id, revision_number)`, FK restrict/cascade, dan penanganan pelanggaran constraint.

**5. Validasi trigger dan `SIGNAL`**
- [ ] Validasi pembuatan 6 trigger: `audit_logs_prevent_update`, `audit_logs_prevent_delete`, `lpj_documents_prevent_verified_update`, `lpj_documents_prevent_verified_delete`, `lpj_document_versions_prevent_update`, `lpj_document_versions_prevent_delete`.
- [ ] Validasi error `SQLSTATE 45000` pada `UPDATE`/`DELETE` audit log dan data LPJ/versi terverifikasi.
- [ ] Validasi hak `TRIGGER` dan kebijakan binary log; pastikan migration `000006`/`000007` membersihkan trigger parsial bila gagal.

**6. Validasi InnoDB transaction, locking, unique, dan FK**
- [ ] Validasi `lockForUpdate()` dan seluruh transaksi service pada MySQL 8.0+.
- [ ] Uji race deaktivasi/perubahan peran C-01/M-07: dua permintaan bersamaan tidak boleh menghasilkan nol Sekretaris aktif (memastikan role-row lock bekerja).
- [ ] Validasi race LPJ revision, verifikasi tugas, dan finance category/type (M-02, M-03, F-05, F-06) pada InnoDB.
- [ ] Validasi error FK/unique MySQL terpetakan dengan benar (tidak menjadi 500).

**7. Pemeriksaan backfill**
- [ ] Validasi backfill `lpj_document_versions` (`000003`): jumlah versi sesuai dokumen ber-`file_path`, tidak ada missing version.
- [ ] Validasi backfill `organization_profiles` (`000004`): profil legacy terbit, tidak ada legacy unpublished.
- [ ] Lakukan backfill manual `work_programs.division_id` untuk data legacy sesuai prosedur `docs/deployment.md` bagian 7.

**8. Pemeriksaan rollback**
- [ ] Review seluruh guard `down()`: penolakan rollback bila metadata reviewed/rejected/revisi, tabel versi berisi data, atau draft belum terbit.
- [ ] Uji rollback yang diizinkan pada staging dengan backup terverifikasi; jangan rollback database development/pengguna.
- [ ] Ketahui bahwa DDL MySQL melakukan implicit commit; siapkan prosedur pemulihan kegagalan parsial dari backup.

**9. Skenario smoke test**
- [ ] Jalankan `ORBIT_MYSQL_SMOKE=1` hanya pada target staging terisolasi (bukan database development/pengguna).
- [ ] Uji login/autentikasi, otorisasi Ketua/Sekretaris, manajemen akun admin termasuk guard Sekretaris terakhir.
- [ ] Uji CRUD anggota/program/tugas/agenda, state machine LPJ, upload/download file privat, keuangan, laporan, evaluasi, konten publik, dan audit log.
- [ ] Verifikasi trigger audit/LPJ, backfill, private storage, dan error handling pada MySQL 8.0+.
- [ ] Catat hasil aktual; jika ada kegagalan, status tetap BLOCKED dan perbaiki sebelum klaim kesiapan.

---

## G. Residual Risks

1. **Concurrency lock belum tervalidasi di InnoDB:** Guard C-01/M-07 mengandalkan row lock role Sekretaris dan `lockForUpdate()`; perilaku dua permintaan benar-benar bersamaan baru dapat dibuktikan di MySQL 8.0+ staging. SQLite hanya menguji invariant secara berurutan.
2. **Instalasi yang sudah memiliki nol Sekretaris aktif:** Guard mencegah transisi baru ke nol Sekretaris, tetapi bila data lama sudah dalam kondisi tersebut, Ketua tidak dapat memulihkannya melalui aplikasi karena pembuatan/aktivasi akun hanya oleh Sekretaris. Diperlukan jalur pemulihan operasional yang diotorisasi (di luar perubahan ini).
3. **MySQL 8.0+ belum tervalidasi:** Seluruh migration remediasi, ENUM, trigger `SIGNAL`, hak akses, InnoDB locking/unique/FK, backfill, rollback, dan backup/restore belum dieksekusi pada target.
4. **Requirement masih Draft:** `docs/requirement.md` belum Final/Approved; keputusan atau otorisasi finalisasi tetap diperlukan.
5. **Frontend belum diaudit/diintegrasikan:** UI Vue dan integrasi endpoint (termasuk penolakan tugas, format LPJ PDF/DOCX, umpan balik guard akun) berada di luar lingkup.
6. **Keamanan/operasional belum lengkap:** Tidak ada penetration test, pemindaian CVE dependency, atau uji performa/beban; konfigurasi HTTPS, secret store, permission storage, monitoring, dan restore production belum diverifikasi.
7. **Temuan partial lain tetap terbuka:** M-02–M-05 dan F-05/F-06 masih bergantung pada validasi InnoDB/staging; F-10 masih memiliki item Draft requirement dan redaksi jumlah migration historis.
8. **Test duration tidak stabil:** Durasi bervariasi antar run (misalnya 15.08s, 17.93s, 118.58s, 47.33s) dengan jumlah test/assertion konsisten; ini bukan kegagalan fungsional tetapi bukan bukti performa production.

---

## H. Final Readiness Assessment

| Dimensi | Status | Dasar Bukti |
| :--- | :--- | :--- |
| **Backend Implementation** | **Substantially complete for documented backend; not target-database validated** | Seluruh modul backend terdokumentasi tersedia; guard C-01/M-07 sudah diimplementasikan pada service layer dengan transaksi dan locking. |
| **Automated Testing** | **Passing on SQLite only** | `php artisan test --compact`: 211 passed, 1 skipped, 2076 assertions, 0 failed, exit code 0, 47.33s. Targeted admin test: 17 passed, 151 assertions. `MySqlSmokeTest` opt-in di-skip. |
| **MySQL Compatibility** | **BLOCKED / Unverified** | Tidak ada eksekusi pada MySQL 8.0+; migration, ENUM, trigger `SIGNAL`, InnoDB locking/unique/FK, backfill, rollback, dan smoke test belum dijalankan. |
| **Security Validation** | **Partially verified** | Otorisasi role/policy dan regression test terkait lulus pada SQLite; tidak ada penetration test, CVE scan, atau uji beban. Guard Sekretaris terakhir memperkuat availability kontrol admin. |
| **Staging Readiness** | **Not Ready** | Belum ada environment staging MySQL 8.0+ terisolasi, backup/restore rehearsal, atau deployment rehearsal yang selesai. |
| **Production Readiness** | **Not Ready** | Validasi target, staging, keamanan/konfigurasi production, backup/restore, monitoring, dan otorisasi requirement belum terpenuhi. |

**Keputusan rilis:** **NOT PRODUCTION-READY**. `M12-03` tetap **In Progress**. Keberhasilan test SQLite tidak boleh dijadikan dasar menaikkan status staging/production atau menandai `M12-03` selesai.

---

## I. Pending Actions

1. **Validasi C-01/M-07 pada MySQL 8.0+ staging:** Jalankan skenario dua permintaan deaktivasi/perubahan peran bersamaan terhadap InnoDB dan buktikan minimal satu Sekretaris aktif selalu tersisa.
2. **Sediakan MySQL 8.0+ staging terisolasi:** Lengkapi preflight, kredensial least-privilege, backup terverifikasi, dan persetujuan change window.
3. **Jalankan dan verifikasi seluruh 17 migration:** Termasuk tujuh migration remediasi, ENUM, constraint, 6 trigger `SIGNAL`, backfill, rollback guard, dan pemulihan kegagalan parsial.
4. **Jalankan `MySqlSmokeTest` opt-in pada staging:** `ORBIT_MYSQL_SMOKE=1` hanya pada target terisolasi; jangan jalankan terhadap database development/pengguna.
5. **Uji race/konkurensi lain dan error mapping MySQL:** M-02, M-03, F-05, F-06, serta unique/FK constraint.
6. **Selesaikan deployment rehearsal:** HTTPS, secret store, permission storage privat, serving file privat, logging, monitoring, dan restore procedure.
7. **Tentukan jalur pemulihan operasional:** Untuk instalasi lama yang sudah memiliki nol Sekretaris aktif, dengan otorisasi pemilik sistem.
8. **Finalisasi requirement:** Dapatkan otorisasi eksplisit sebelum mengubah status `docs/requirement.md` dari Draft; klarifikasi redaksi jumlah migration historis bila diperlukan.
9. **Integrasikan frontend jika disetujui:** Konsumsi endpoint penolakan tugas, pembatasan LPJ PDF/DOCX 10 MB, dan penanganan pesan guard akun.
10. **Lakukan security/performance validation lanjutan:** Penetration test, dependency CVE scan, dan load test sebelum keputusan production.
11. **Re-audit setelah validasi target:** Perbarui status temuan, `M12-03`, dan readiness hanya berdasarkan bukti eksekusi MySQL 8.0+ yang aktual.
