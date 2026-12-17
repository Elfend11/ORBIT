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

1. **Validasi Server-Side:** Semua input wajib divalidasi melalui Laravel `FormRequest` (jangan pernah mengandalkan validasi frontend saja).
2. **Otorisasi Ketat:** Setiap route/endpoint internal wajib dilindungi middleware `auth` dan `role` / Laravel `Policy`. Peran `Ketua` dilarang keras melakukan `POST`, `PUT`, `PATCH`, atau `DELETE` pada data operasional.
3. **Database Transactions:** Operasi yang mengubah lebih dari satu tabel (mis. update status tugas + hitung ulang progres, atau verifikasi LPJ) wajib dibungkus `DB::transaction()`.

---

## 4. Security Rules

1. **Password Hashing:** Gunakan `Hash::make()` (bcrypt/argon2id).
2. **Perlindungan Data Pribadi:** Endpoint publik dilarang mengembalikan `nim`, `phone`, `email`, atau `full_bio` anggota. Hanya anggota dengan `is_published = true` yang boleh tampil di publik.
3. **Keamanan Upload File:** Validasi MIME type (`application/pdf`, `application/vnd.openxmlformats-officedocument.wordprocessingml.document`) dan batas ukuran file. Simpan dokumen LPJ dan lampiran keuangan di disk `private` (bukan `public`).
4. **CSRF & Session:** Gunakan session cookie `HttpOnly` + CSRF token Laravel. Jangan menyimpan kredensial atau token sensitif di `localStorage`.
5. **Audit Log Append-Only:** Catat setiap aksi penting (CRUD anggota, proker, tugas, penyesuaian progres, upload/verifikasi LPJ, transaksi keuangan, evaluasi, laporan, konten publik) ke `audit_logs`. Dilarang menyediakan endpoint atau UI untuk mengubah/menghapus `audit_logs`.

---

## 5. Git Rules

- **Branching:** Gunakan branch terstruktur (`main` untuk stabil, `feature/<nama-fitur>`, `fix/<nama-perbaikan>`).
- **Commit Message:** Deskriptif dan konsisten (mis. `feat: add lpj upload and extraction service`).
- **Larangan:** Jangan pernah commit `.env`, kredensial, API key, atau file `vendor/` & `node_modules/`. Jangan melakukan `push` atau `merge` ke `main` tanpa persetujuan.

---

## 6. Mandatory Business Rules (Ringkasan)

1. Satu organisasi per instalasi; hanya ada aktor `Pengunjung` dan `Admin` (`Ketua` & `Sekretaris`).
2. Anggota biasa tidak memiliki akun dan tidak login.
3. Status tugas hanya 4: `Belum Dikerjakan`, `Sedang Dikerjakan`, `Menunggu Verifikasi`, `Selesai`.
4. Progres otomatis `(Selesai / Total) × 100%`; penyesuaian manual wajib menyertakan alasan dan tercatat riwayatnya.
5. Ekstraksi LPJ wajib diverifikasi Sekretaris dan tidak otomatis membuat transaksi keuangan.
6. Saldo keuangan = `Total Pemasukan - Total Pengeluaran`.
