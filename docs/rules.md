# DEVELOPMENT RULES & STANDARDS

**ORBIT — Organization Management & Monitoring System**  
**Versi:** 1.0 (Final)  
**Status:** Finalized  
**Acuan:** `AGENTS.md`, `docs/requirement.md`, `docs/architecture.md`, `docs/database.md`

---

## 1. Technology Rules

- **Backend:** Laravel 12 (PHP 8.2+), Eloquent ORM, Form Requests, Service Layer, Policies, Middleware.
- **Frontend:** Vue.js 3 (Composition API `<script setup>`), Vite, Tailwind CSS, Axios.
- **Database:** MySQL 8.0+ (InnoDB).

---

## 2. Coding Standards

- **PHP:** Wajib mengikuti standar **PSR-12**.
- **Database:** Nama tabel, kolom, dan foreign key menggunakan **`snake_case`**.
- **Vue.js:** Nama file komponen menggunakan **`PascalCase`** (contoh: `TaskStatusBadge.vue`); gunakan reusable components dan hindari duplikasi logika.
- **JavaScript:** Gunakan penamaan `camelCase` untuk variabel/fungsi dan `const` secara default.
- **Separation of Concerns:** Controller tidak boleh berisi logika bisnis kompleks; pindahkan ke `app/Services/`.

---

## 3. Backend Rules

1. **Validasi Server-Side:** Semua input wajib divalidasi melalui Laravel `FormRequest` (jangan pernah mengandalkan validasi frontend saja). Form Request menangani aturan validasi; `authorize()` Form Request mengembalikan `true` karena otorisasi resource tetap ditegakkan Policy melalui `$this->authorize()` di controller dan middleware peran. Jangan menduplikasi aturan validasi/service antar controller; gunakan Form Request, Service, dan helper bersama (mis. `App\Support\LpjFileFormat`).
2. **Otorisasi Ketat:** Setiap route/endpoint internal wajib dilindungi middleware `auth` dan `role` / Laravel `Policy`. Peran `Ketua` dilarang keras melakukan `POST`, `PUT`, `PATCH`, atau `DELETE` pada data operasional. Keputusan izin harus ditegakkan di backend/Policy, bukan hanya dengan menyembunyikan UI. Verifikasi dan penolakan tugas hanya untuk aktor yang diizinkan Policy (Sekretaris aktif).
3. **Database Transactions:** Operasi yang mengubah lebih dari satu tabel (mis. update status tugas + hitung ulang progres, penolakan tugas + reset metadata + progres + audit, atau verifikasi LPJ) wajib dibungkus `DB::transaction()`, dengan `lockForUpdate()` pada baris kritis dan pemetaan error domain ke `422`.

---

## 4. Security Rules

1. **Password Hashing:** Gunakan `Hash::make()` (bcrypt/argon2id).
2. **Perlindungan Data Pribadi:** Endpoint publik dilarang mengembalikan `nim`, `phone`, `email`, atau `full_bio` anggota. Hanya anggota dengan `is_published = true` yang boleh tampil di publik.
3. **Keamanan Upload File:** Validasi allowlist ekstensi dan tipe MIME secara konsisten serta batas ukuran. Dokumen LPJ hanya menerima PDF (`pdf` + `application/pdf`) dan DOCX (`docx` + `application/vnd.openxmlformats-officedocument.wordprocessingml.document`) maksimal 10 MB; `.doc`, format lain, ketidaksesuaian ekstensi-MIME, file rusak/palsu, atau ukuran berlebih ditolak `422` sebelum file disimpan. Jangan mengklaim format didukung hanya karena lolos upload; hanya format yang dapat divalidasi, dibaca, dan diekstraksi yang boleh diterima. Simpan dokumen LPJ dan lampiran keuangan di disk `private` (bukan `public`).
4. **CSRF & Session:** Gunakan session cookie `HttpOnly` + CSRF token Laravel. Jangan menyimpan kredensial atau token sensitif di `localStorage`.
5. **Audit Log Append-Only:** Catat setiap aksi penting (CRUD anggota, proker, tugas, penyesuaian progres, verifikasi/penolakan tugas beserta alasan wajib, upload/verifikasi LPJ, transaksi keuangan, evaluasi, laporan, konten publik) ke `audit_logs`. Dilarang menyediakan endpoint atau UI untuk mengubah/menghapus `audit_logs`.

---

## 5. Git Rules

- **Branching:** Gunakan branch terstruktur (`main` untuk stabil, `feature/<nama-fitur>`, `fix/<nama-perbaikan>`).
- **Commit Message:** Deskriptif dan konsisten (mis. `feat: add lpj upload and extraction service`).
- **Larangan:** Jangan pernah commit `.env`, kredensial, API key, atau file `vendor/` & `node_modules/`. Jangan melakukan `push` atau `merge` ke `main` tanpa persetujuan.

---

## 6. Mandatory Business Rules (Ringkasan)

1. Satu organisasi per instalasi; hanya ada aktor `Pengunjung` dan `Admin` (`Ketua` & `Sekretaris`).
2. Anggota biasa tidak memiliki akun dan tidak login.
3. Status tugas hanya 4: `Belum Dikerjakan`, `Sedang Dikerjakan`, `Menunggu Verifikasi`, `Selesai`. Tugas tidak pernah menjadi `Selesai` tanpa verifikasi Sekretaris; penolakan wajib beralasan (maks 1000 karakter), mengembalikan status ke `Sedang Dikerjakan`, memungkinkan perbaikan/pengajuan ulang, dan tercatat append-only pada `audit_logs` (action `reject`, modul `tasks`, `rejection_reason`).
4. Progres otomatis `(Selesai / Total) × 100%`; penyesuaian manual wajib menyertakan alasan dan tercatat riwayatnya.
5. Ekstraksi LPJ wajib diverifikasi Sekretaris dan tidak otomatis membuat transaksi keuangan. Format LPJ yang didukung hanya PDF dan DOCX yang dapat diekstraksi; tidak ada format khusus penyimpanan tanpa ekstraksi; status LPJ `uploaded`, `extracted`, `reviewed`, `verified`, `rejected` dengan riwayat versi append-only.
6. Saldo keuangan = `Total Pemasukan - Total Pengeluaran`.
