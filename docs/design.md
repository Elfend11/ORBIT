# DESIGN SYSTEM DOCUMENT

**ORBIT — Organization Management & Monitoring System**  
*Tagline: Organize. Collaborate. Monitor.*  
**Versi:** 1.0 (Final — Tailwind CSS + Vue 3)  
**Status:** Finalized  
**Acuan:** `AGENTS.md`, `docs/requirement.md`, `docs/architecture.md`

---

## 1. Design Philosophy & Brand Identity

- **Filosofi:** Bersih, terstruktur, informatif, dan profesional (*academic/organizational clarity*).
- **Identitas Visual:** Menggabungkan tampilan **Public Website** yang terbuka dan ramah pengunjung dengan **Internal Management Dashboard** yang padat informasi, efisien, dan tegas dalam pembedaan peran (`Ketua` read-only vs `Sekretaris` operasional).

---

## 2. Design Tokens (Tailwind CSS)

### 2.1 Color Palette
- **Primary (Brand Indigo/Navy):** `indigo-600` (`#4F46E5`) untuk aksi utama, `indigo-900` (`#312E81`) untuk header/sidebar aksen.
- **Secondary (Slate Neutral):** `slate-50` (`#F8FAFC`) background dashboard, `slate-800` (`#1E293B`) teks utama, `slate-500` (`#64748B`) teks sekunder.
- **Semantic Status:**
  - Success / `Selesai` / `published`: `emerald-600` / `emerald-50`
  - Warning / `Menunggu Verifikasi`: `amber-600` / `amber-50`
  - Info / `Sedang Dikerjakan`: `sky-600` / `sky-50`
  - Neutral / `Belum Dikerjakan` / `draft`: `slate-600` / `slate-100`
  - Danger / Error / `expense`: `rose-600` / `rose-50`

### 2.2 Typography
- **Font Family:** `Inter` (UI & Body) dan `JetBrains Mono` (angka keuangan, NIM, kode).
- **Scale:** Heading `text-2xl font-bold`, Section `text-lg font-semibold`, Body `text-sm leading-relaxed`, Caption `text-xs text-slate-500`.

### 2.3 Spacing, Border Radius, Shadows & Iconography
- **Spacing:** Skala kelipatan `4px` (`p-4`, `p-6`, `gap-4`, `gap-6`).
- **Border Radius:** `rounded-lg` (`8px`) untuk card/modal, `rounded-md` (`6px`) untuk button/input, `rounded-full` untuk status badge.
- **Shadows:** `shadow-sm` untuk card, `shadow-lg` untuk modal/dropdown.
- **Iconography:** Lucide Icons / Heroicons (`w-5 h-5` untuk navigasi, `w-4 h-4` untuk tombol).

---

## 3. UI Components

- **Button System:** `Primary` (`bg-indigo-600 text-white`), `Secondary` (`bg-white border border-slate-300`), `Danger` (`bg-rose-600 text-white`), `Ghost`. Tombol aksi tulis tidak dirender untuk peran `Ketua`.
- **Form Components:** Input, Select, Textarea, File Dropzone (khusus PDF/DOCX pada modul LPJ) dengan label jelas, helper text, dan pesan error validasi di bawah field.
- **Table Components:** Header `bg-slate-50`, row hover `hover:bg-slate-50/80`, mendukung pagination, pencarian, dan filter.
- **Cards:** `bg-white rounded-lg border border-slate-200 p-6 shadow-sm` untuk ringkasan statistik dashboard dan kartu anggota publik.
- **Status Indicators (Badges):** Pill badge untuk 4 status tugas (`Belum Dikerjakan`, `Sedang Dikerjakan`, `Menunggu Verifikasi`, `Selesai`) dan status LPJ/publikasi.
- **Modal & Dialog:** Digunakan untuk konfirmasi hapus, penyesuaian progres manual (dengan field alasan wajib), dan pratinjau verifikasi LPJ.

---

## 4. Layout Architecture

### 4.1 Public Website Layout
- **Top Navbar:** Logo ORBIT, menu (Beranda, Profil, Visi & Misi, Struktur, Anggota, Kegiatan), dan tombol `Login Admin`.
- **Content Area:** Container `max-w-7xl mx-auto px-4 sm:px-6 lg:px-8`.
- **Footer:** Informasi singkat organisasi.

### 4.2 Internal Dashboard Layout
- **Sidebar (Kiri, collapsible di mobile):** Navigasi modul sesuai hak akses (Dashboard, Anggota, Program Kerja, Tugas, Jadwal, Progres, LPJ, Keuangan, Evaluasi, Laporan, Konten Publik, Audit Log).
- **Topbar:** Nama admin, badge peran (`Ketua` / `Sekretaris`), dan tombol Logout.
- **Main Content:** Area kerja utama dengan breadcrumb dan header halaman.

---

## 5. States, Responsiveness & Accessibility

- **Empty State:** Ilustrasi/ikon sederhana + pesan informatif + tombol aksi (khusus Sekretaris).
- **Loading State:** Skeleton loader untuk tabel/card dan spinner pada tombol submit.
- **Error State:** Alert banner yang jelas untuk error jaringan/validasi/otorisasi (`403 Forbidden`).
- **Responsive:** Mobile-first menggunakan breakpoint Tailwind (`sm`, `md`, `lg`, `xl`).
- **Accessibility:** Kontras warna memenuhi WCAG AA, atribut `aria-label` pada tombol ikon, dan navigasi keyboard yang baik.
