SYSTEM ARCHITECTURE DOCUMENT

ORBIT — Organization Management & Monitoring System

Nama Proyek: ORBIT
Kepanjangan: Organization Management & Monitoring System
Tagline: Organize. Collaborate. Monitor.
Dokumen: System Architecture
Versi: 1.0
Status: Draft — Menunggu Analisis dan Validasi
Acuan: AGENTS.md, docs/requirement.md, docs/database.md

1. Pendahuluan

1.1 Tujuan Dokumen

Dokumen ini menjelaskan rancangan arsitektur teknis ORBIT sebagai sistem informasi berbasis web.

Dokumen arsitektur menjadi acuan dalam menentukan:

Struktur aplikasi.

Teknologi dan framework.

Pembagian komponen sistem.

Arsitektur backend dan frontend.

Komunikasi antarbagian sistem.

Autentikasi dan otorisasi.

Pengelolaan database.

Penyimpanan file.

Integrasi ekstraksi dokumen LPJ.

Keamanan aplikasi.

Deployment dan pemeliharaan.

Dokumen ini harus disusun berdasarkan kebutuhan sistem yang telah didefinisikan dalam requirement.md dan rancangan data dalam database.md.

1.2 Tujuan Arsitektur

Arsitektur ORBIT harus mendukung:

Pemisahan public website dan internal management dashboard.

Pembatasan akses berdasarkan peran Ketua dan Sekretaris.

Pengelolaan data organisasi secara terpusat.

Monitoring program kerja dan kegiatan.

Pengelolaan dokumen LPJ dan ekstraksi informasinya.

Pengelolaan transaksi dan rekapitulasi keuangan.

Pencatatan audit aktivitas admin.

Keamanan informasi dan privasi anggota.

Kemudahan pemeliharaan dan pengembangan sistem.

1.3 Prinsip Arsitektur

Arsitektur harus mengikuti prinsip berikut:

Separation of Concerns

Setiap komponen memiliki tanggung jawab yang jelas. Antarmuka, logika bisnis, akses data, dan integrasi eksternal tidak boleh dicampur tanpa alasan teknis.

Modularity

Sistem dibagi menjadi modul berdasarkan fungsi bisnis agar pengembangan dan pemeliharaan lebih terstruktur.

Security by Design

Keamanan harus dirancang sejak awal, bukan hanya ditambahkan setelah aplikasi selesai.

Least Privilege

Setiap peran hanya memperoleh akses yang benar-benar diperlukan.

Data Integrity

Setiap proses yang memengaruhi data harus menjaga konsistensi dan integritas database.

Maintainability

Struktur aplikasi harus mudah dipahami, diuji, diperbaiki, dan dikembangkan.

Traceability

Aktivitas penting dan perubahan data harus dapat ditelusuri.

2. Gambaran Umum Sistem

2.1 Lingkungan Sistem

ORBIT memiliki dua lingkungan utama.

A. Public Website

Lingkungan publik yang dapat diakses oleh pengunjung tanpa autentikasi.

Komponen:

Beranda.

Profil organisasi.

Visi dan misi.

Struktur organisasi.

Direktori anggota publik.

Informasi jumlah anggota berdasarkan angkatan.

B. Internal Management Dashboard

Lingkungan internal yang hanya dapat diakses oleh admin terautentikasi.

Komponen:

Dashboard.

Manajemen anggota.

Manajemen program kerja.

Manajemen tugas.

Manajemen jadwal.

Monitoring progres.

Pengelolaan LPJ.

Ekstraksi dan verifikasi LPJ.

Rekapitulasi keuangan.

Evaluasi.

Laporan dan arsip.

Audit log.

Pengelolaan informasi publik.

Pengelolaan akun admin.

2.2 Aktor Sistem

Arsitektur harus mendukung dua aktor utama:

Pengunjung: mengakses public website tanpa login.

Admin: mengakses dashboard setelah autentikasi.

Admin memiliki dua peran:

Ketua: akses monitoring dan baca.

Sekretaris: akses pengelolaan operasional.

Anggota organisasi bukan pengguna yang login ke sistem.

2.3 Batas Sistem

ORBIT bertanggung jawab atas pengelolaan data internal, monitoring, pengarsipan, dan penyajian informasi organisasi.

Sistem tidak bertanggung jawab atas:

Pengumpulan LPJ dari anggota secara langsung.

Pembaruan tugas secara mandiri oleh anggota.

Registrasi akun anggota.

Platform komunikasi atau kolaborasi seluruh anggota.

Proses pembayaran online, kecuali jika kelak ditetapkan sebagai kebutuhan tersendiri.

3. Arsitektur Konseptual

Arsitektur konseptual menggambarkan hubungan antara pengguna, aplikasi, logika bisnis, database, dan penyimpanan file.

Komponen utama:

Client / Browser.

Presentation Layer.

Application Layer.

Business Logic Layer.

Data Access Layer.

Database.

File Storage.

Document Extraction Component.

Audit Logging Component.

Alur umum:

Pengguna mengakses ORBIT melalui browser.

Permintaan diterima oleh aplikasi.

Sistem menentukan apakah permintaan berasal dari lingkungan publik atau internal.

Untuk dashboard internal, sistem memeriksa autentikasi dan otorisasi.

Permintaan diteruskan ke logika bisnis yang sesuai.

Logika bisnis mengakses database atau penyimpanan file apabila diperlukan.

Hasil diproses dan dikembalikan ke antarmuka.

Aktivitas penting dicatat dalam audit log.

AI harus membuat diagram arsitektur konseptual dalam bentuk visual yang memperlihatkan seluruh komponen dan aliran interaksi.

4. Arsitektur Aplikasi

4.1 Pemisahan Lapisan

Arsitektur aplikasi harus mempertimbangkan pembagian berikut.

A. Presentation Layer

Bertanggung jawab terhadap:

Tampilan public website.

Tampilan dashboard admin.

Navigasi.

Formulir pengelolaan data.

Visualisasi progres.

Tampilan laporan.

Validasi antarmuka.

Presentation Layer tidak boleh menjadi tempat utama penyimpanan aturan bisnis.

B. Application Layer

Bertanggung jawab terhadap:

Menerima dan mengelola permintaan pengguna.

Mengatur alur proses aplikasi.

Memanggil layanan bisnis.

Mengelola hasil proses.

Menghubungkan antarmuka dengan komponen backend.

C. Business Logic Layer

Bertanggung jawab terhadap aturan bisnis ORBIT, seperti:

Perhitungan progres.

Penyesuaian progres.

Verifikasi tugas.

Pengelolaan program kerja.

Validasi hubungan kegiatan dan program kerja.

Proses ekstraksi dan verifikasi LPJ.

Perhitungan transaksi keuangan.

Pembuatan laporan.

Pengaturan hak akses.

D. Data Access Layer

Bertanggung jawab terhadap:

Pengambilan data.

Penyimpanan data.

Pembaruan data.

Penghapusan atau pengarsipan data.

Pengelolaan relasi database.

Pengendalian transaksi database.

E. Integration Layer

Bertanggung jawab terhadap komunikasi dengan layanan atau komponen eksternal apabila dibutuhkan, misalnya:

Layanan ekstraksi dokumen.

Penyimpanan file eksternal.

Layanan lain yang kelak disetujui.

Penggunaan layanan eksternal harus mempertimbangkan keamanan, biaya, ketersediaan, dan privasi dokumen organisasi.

5. Modul Sistem

Arsitektur ORBIT harus dibagi menjadi modul berdasarkan tanggung jawab bisnis.

5.1 Authentication Module

Fungsi:

Login admin.

Validasi kredensial.

Pengelolaan sesi.

Logout.

Identifikasi peran.

Modul ini hanya melayani akun Ketua dan Sekretaris.

5.2 Authorization Module

Fungsi:

Memeriksa peran admin.

Memeriksa izin akses.

Membatasi tindakan berdasarkan kewenangan.

Mencegah akses langsung terhadap fitur yang tidak diizinkan.

Otorisasi wajib diterapkan pada sisi server, bukan hanya dengan menyembunyikan menu atau tombol.

5.3 Organization Module

Fungsi:

Pengelolaan profil organisasi.

Pengelolaan visi dan misi.

Pengelolaan struktur organisasi.

Pengelolaan informasi organisasi.

5.4 Member Management Module

Fungsi:

Pengelolaan biodata anggota.

Pengelompokan anggota.

Pengelolaan divisi dan jabatan.

Pengaturan informasi publik anggota.

5.5 Work Program Module

Fungsi:

Pengelolaan program kerja.

Pengelolaan tujuan dan target.

Pengaturan periode pelaksanaan.

Pengelolaan status program kerja.

5.6 Task Management Module

Fungsi:

Pembuatan tugas.

Penetapan penanggung jawab.

Pengaturan tenggat.

Pembaruan status.

Verifikasi penyelesaian tugas.

5.7 Schedule Module

Fungsi:

Pengelolaan kegiatan.

Pengelolaan jadwal.

Penetapan penanggung jawab.

Penyajian kalender kegiatan.

5.8 Progress Monitoring Module

Fungsi:

Menghitung progres otomatis.

Menyediakan penyesuaian manual.

Menyimpan alasan penyesuaian.

Menampilkan riwayat progres.

Menyediakan data monitoring untuk Ketua.

5.9 LPJ Management Module

Fungsi:

Upload dokumen.

Pengarsipan file asli.

Pengaitan LPJ dengan program kerja atau kegiatan.

Pengelolaan status dokumen.

5.10 Document Extraction Module

Fungsi:

Membaca dokumen LPJ.

Mengidentifikasi informasi terstruktur.

Menghasilkan data ekstraksi.

Menampilkan hasil untuk peninjauan.

Mendukung koreksi dan konfirmasi Sekretaris.

Modul ini harus dipisahkan secara logis dari proses verifikasi manusia.

5.11 Financial Management Module

Fungsi:

Pencatatan pemasukan.

Pencatatan pengeluaran.

Pengelompokan kategori.

Perhitungan saldo.

Pengelolaan bukti transaksi.

Rekapitulasi keuangan.

5.12 Evaluation Module

Fungsi:

Pencatatan hasil evaluasi.

Pengelolaan kendala dan solusi.

Pencatatan rekomendasi.

Pengaitan evaluasi dengan program kerja atau kegiatan.

5.13 Reporting Module

Fungsi:

Penyusunan laporan.

Pengambilan data dari modul terkait.

Pengelolaan dokumen laporan.

Penyediaan laporan untuk Ketua.

5.14 Audit Logging Module

Fungsi:

Mencatat aktivitas admin.

Mencatat perubahan data.

Menyimpan informasi sebelum dan sesudah perubahan apabila relevan.

Menyediakan riwayat untuk monitoring.

5.15 Public Content Module

Fungsi:

Mengelola konten public website.

Mengatur status publikasi.

Menyediakan informasi organisasi kepada pengunjung.

Memastikan data publik tidak membuka informasi privat.

6. Arsitektur Autentikasi dan Otorisasi

6.1 Autentikasi

Hanya admin yang diwajibkan melakukan login.

Alur autentikasi:

Admin membuka halaman login.

Admin memasukkan kredensial.

Sistem memvalidasi kredensial.

Sistem membuat sesi autentikasi yang aman.

Sistem mengidentifikasi peran admin.

Sistem mengarahkan admin ke dashboard.

Admin dapat melakukan logout.

6.2 Role-Based Access Control

Sistem harus menerapkan Role-Based Access Control (RBAC).

Peran yang didukung:

Ketua.

Sekretaris.

Kebijakan:

Ketua

Dapat melihat informasi dan laporan.

Tidak dapat menjalankan tindakan pengelolaan operasional.

Sekretaris

Dapat mengelola data operasional.

Dapat melakukan pembaruan data sesuai kewenangan.

6.3 Matriks Otorisasi

Modul

Ketua

Sekretaris

Dashboard

Read

Read

Anggota

Read

Create, Read, Update, Delete sesuai aturan

Program Kerja

Read

Create, Read, Update, Delete sesuai aturan

Tugas

Read

Create, Read, Update, Delete sesuai aturan

Jadwal

Read

Create, Read, Update, Delete sesuai aturan

Monitoring

Read

Read, Update

LPJ

Read

Create, Read, Update, Archive

Ekstraksi LPJ

Read

Execute, Review, Confirm

Keuangan

Read

Create, Read, Update, Archive

Evaluasi

Read

Create, Read, Update, Archive

Laporan

Read

Create, Read, Update, Archive

Audit Log

Read

Read

Informasi Publik

Read

Create, Read, Update, Publish

Tindakan penghapusan harus mengikuti aturan integritas dan pengarsipan. Matriks ini merupakan rancangan akses awal dan perlu diselaraskan dengan requirement.md.

6.4 Keamanan Sesi

Arsitektur harus mempertimbangkan:

Masa berlaku sesi.

Pengakhiran sesi saat logout.

Perlindungan cookie.

Perlindungan terhadap session fixation.

Pembatasan percobaan login.

Penanganan sesi tidak aktif.

Validasi otorisasi pada setiap permintaan yang dilindungi.

Metode implementasi ditentukan setelah teknologi dipilih.

7. Alur Data dan Proses Utama

7.1 Alur Public Website

Pengunjung membuka halaman ORBIT.

Permintaan diterima oleh aplikasi.

Sistem mengambil informasi publik.

Sistem memastikan data yang diambil hanya data yang boleh dipublikasikan.

Sistem mengirimkan data ke antarmuka.

Pengunjung melihat informasi.

Data privat anggota tidak boleh ikut dikirimkan hanya karena berada dalam tabel atau relasi yang sama.

7.2 Alur Dashboard Admin

Admin membuka dashboard.

Sistem memeriksa autentikasi.

Sistem mengidentifikasi peran.

Sistem memeriksa izin akses.

Sistem mengambil data sesuai kewenangan.

Sistem menampilkan informasi.

Setiap tindakan perubahan melewati validasi dan otorisasi server.

Aktivitas penting dicatat ke audit log.

7.3 Alur Pengelolaan Program Kerja

Sekretaris membuat program kerja.

Sistem memvalidasi informasi.

Sistem menyimpan data program kerja.

Sekretaris membuat tugas.

Sekretaris menetapkan penanggung jawab.

Sistem menyimpan relasi tugas dan anggota.

Data dapat dilihat Ketua melalui dashboard.

7.4 Alur Monitoring Progres

Sekretaris memperbarui status tugas.

Sistem memvalidasi status.

Sistem menghitung jumlah tugas selesai.

Sistem menghitung progres otomatis.

Sistem menyimpan atau menyajikan hasil perhitungan.

Jika Sekretaris melakukan penyesuaian, sistem mewajibkan alasan.

Sistem menyimpan nilai otomatis, nilai penyesuaian, alasan, admin, dan waktu.

Ketua dapat melihat progres dan riwayatnya.

Perhitungan dasar:

progress = (completed_tasks / total_tasks) * 100

Ketentuan khusus:

Jika belum terdapat tugas, sistem tidak boleh membagi dengan nol.

Nilai progres harus berada pada rentang 0–100.

Sistem harus membedakan nilai otomatis dan nilai penyesuaian.

Aturan pembulatan harus konsisten.

Perubahan status tugas harus memicu pembaruan hasil monitoring.

7.5 Alur Upload dan Ekstraksi LPJ

Sekretaris memilih program kerja atau kegiatan.

Sekretaris mengunggah dokumen LPJ.

Sistem memvalidasi file.

Sistem menyimpan file asli.

Sistem membuat catatan dokumen LPJ.

Sistem menjalankan ekstraksi dokumen.

Hasil ekstraksi disimpan sebagai data sementara atau belum terverifikasi.

Sekretaris membuka hasil ekstraksi.

Sekretaris memeriksa dan memperbaiki informasi.

Sekretaris mengonfirmasi hasil.

Sistem menyimpan status verifikasi.

Dokumen asli tetap dipertahankan.

Apabila ekstraksi gagal:

Dokumen asli tetap tersimpan.

Status kegagalan dicatat.

Sekretaris memperoleh informasi kegagalan.

Sistem menyediakan mekanisme percobaan ulang atau penanganan manual sesuai desain teknis.

7.6 Alur Rekapitulasi Keuangan

Sekretaris mencatat transaksi.

Sistem memvalidasi jenis dan nominal transaksi.

Sistem menyimpan transaksi.

Sistem menghitung total pemasukan.

Sistem menghitung total pengeluaran.

Sistem menghitung saldo.

Ketua dapat melihat rekapitulasi.

Perhitungan dasar:

saldo = total_pemasukan - total_pengeluaran

Perhitungan harus didasarkan pada transaksi yang memenuhi aturan pencatatan, bukan menjumlahkan data hasil ekstraksi LPJ secara otomatis.

7.7 Alur Audit Log

Admin melakukan tindakan penting.

Sistem menjalankan validasi dan proses bisnis.

Jika tindakan berhasil, sistem mencatat aktivitas.

Sistem menyimpan identitas admin, waktu, tindakan, dan data terdampak.

Jika relevan, sistem menyimpan nilai sebelum dan sesudah perubahan.

Ketua dan Sekretaris dapat melihat catatan sesuai hak akses.

Pencatatan audit untuk perubahan penting harus dirancang agar konsisten dengan transaksi database. Sistem harus menghindari kondisi ketika perubahan berhasil tetapi catatan audit yang diwajibkan gagal tersimpan.

8. Arsitektur Database

Database menjadi pusat penyimpanan data terstruktur ORBIT.

Arsitektur database harus mengikuti database.md yang telah divalidasi.

Komponen:

Tabel akun admin dan peran.

Tabel profil organisasi.

Tabel anggota dan struktur organisasi.

Tabel program kerja dan tugas.

Tabel jadwal kegiatan.

Tabel progres dan riwayat penyesuaian.

Tabel dokumen LPJ dan ekstraksi.

Tabel transaksi dan kategori keuangan.

Tabel evaluasi dan laporan.

Tabel konten publik.

Tabel audit log.

Ketentuan:

Akses database dilakukan melalui lapisan akses data aplikasi.

Validasi bisnis tidak boleh hanya mengandalkan antarmuka.

Transaksi database digunakan untuk operasi yang memerlukan konsistensi beberapa perubahan.

Foreign key dan constraint diterapkan sesuai rancangan database.

Data historis penting harus dipertahankan.

Query harus mempertimbangkan efisiensi dan keamanan.

9. Arsitektur Penyimpanan File

ORBIT membutuhkan penyimpanan file untuk:

Foto profil.

Logo organisasi.

Gambar konten publik.

Dokumen LPJ.

Lampiran keuangan.

Dokumen laporan.

Arsitektur harus membedakan:

File Publik

Logo dan gambar yang memang boleh diakses publik.

Foto anggota yang telah disetujui untuk dipublikasikan.

Gambar konten publik.

File Privat

Dokumen LPJ internal.

Bukti transaksi.

Dokumen laporan yang tidak ditujukan untuk publik.

File yang mengandung informasi pribadi.

Ketentuan:

File privat harus melewati pemeriksaan otorisasi sebelum diakses.

Jangan mengandalkan URL tersembunyi sebagai mekanisme keamanan.

File harus divalidasi sebelum disimpan.

Nama file penyimpanan sebaiknya tidak langsung menggunakan nama asli file dari pengguna.

Metadata file disimpan di database.

Sistem harus mempertimbangkan batas ukuran file.

Sistem harus memiliki mekanisme backup file.

Penghapusan file harus mempertimbangkan keterkaitannya dengan data dan arsip.

Lokasi penyimpanan final ditentukan setelah pemilihan teknologi dan lingkungan deployment.

10. Arsitektur Ekstraksi Dokumen LPJ

10.1 Tujuan

Komponen ekstraksi bertujuan membantu Sekretaris mengambil informasi terstruktur dari dokumen LPJ.

10.2 Jenis Dokumen

Format awal:

PDF.

DOCX atau format Word yang disepakati.

Dukungan terhadap PDF hasil scan atau gambar harus dianalisis secara terpisah karena dapat membutuhkan OCR.

10.3 Tahapan Proses

Upload dokumen.

Validasi format dan ukuran.

Penyimpanan file asli.

Identifikasi jenis dokumen.

Pembacaan teks atau OCR jika diperlukan.

Ekstraksi informasi.

Pemetaan hasil ke struktur data.

Penyimpanan hasil sementara.

Peninjauan oleh Sekretaris.

Koreksi.

Konfirmasi.

Penyimpanan hasil terverifikasi.

10.4 Informasi yang Diekstrak

Identitas kegiatan.

Nama kegiatan.

Tanggal.

Lokasi.

Penanggung jawab.

Hasil pelaksanaan.

Anggota atau panitia.

Kendala.

Solusi.

Pemasukan.

Pengeluaran.

Dokumentasi.

Evaluasi.

Rekomendasi.

10.5 Prinsip Keandalan

Ekstraksi tidak boleh dianggap selalu benar.

Sistem harus mempertahankan dokumen asli.

Hasil ekstraksi harus dapat ditelusuri.

Sekretaris harus dapat mengoreksi hasil.

Hanya hasil yang telah dikonfirmasi yang boleh dianggap terverifikasi.

Kegagalan ekstraksi tidak boleh menghilangkan dokumen.

Layanan eksternal, apabila digunakan, harus mempertimbangkan privasi dan keamanan dokumen.

10.6 Teknologi Ekstraksi

Pilihan teknologi belum ditentukan.

AI harus membandingkan pendekatan yang relevan, seperti:

Parsing dokumen secara lokal.

OCR untuk dokumen hasil scan.

Layanan ekstraksi berbasis AI.

Kombinasi parsing lokal dan layanan eksternal.

Rekomendasi harus mempertimbangkan:

Akurasi.

Biaya.

Privasi.

Kemudahan integrasi.

Ketersediaan.

Kebutuhan internet.

Kemampuan menangani format dokumen yang berbeda.

11. Arsitektur Audit dan Logging

Sistem harus membedakan:

Application log.

Error log.

Security log.

Audit log.

Application Log digunakan untuk mencatat kejadian operasional aplikasi.

Error Log digunakan untuk membantu diagnosis kegagalan.

Security Log digunakan untuk mencatat kejadian keamanan, misalnya kegagalan autentikasi.

Audit Log digunakan untuk melacak tindakan admin terhadap data organisasi.

Audit log harus:

Memiliki hubungan dengan identitas admin.

Menyimpan waktu aktivitas.

Menyimpan jenis tindakan.

Menyimpan data yang terdampak.

Menyimpan nilai sebelum dan sesudah apabila relevan.

Tidak dapat diubah melalui antarmuka normal.

Jangan menyimpan password, token, atau informasi rahasia lainnya dalam log.

12. Keamanan Arsitektur

Arsitektur harus mempertimbangkan perlindungan terhadap:

Broken Access Control.

Authentication Failures.

Injection.

Cross-Site Scripting (XSS).

Cross-Site Request Forgery (CSRF), apabila relevan dengan mekanisme autentikasi.

Insecure File Upload.

Sensitive Data Exposure.

Security Misconfiguration.

Kegagalan validasi input.

Penyalahgunaan endpoint internal.

Kontrol keamanan yang perlu dirancang:

Server-side authorization.

Input validation.

Output encoding.

Password hashing.

Session protection.

Secure cookie.

HTTPS.

CSRF protection.

File validation.

Rate limiting.

Pengelolaan secret melalui konfigurasi lingkungan.

Pembatasan akses file privat.

Backup dan pemulihan data.

Audit logging.

AI harus memetakan kontrol keamanan terhadap modul dan alur yang relevan.

13. Arsitektur Deployment

Deployment harus dirancang untuk mendukung aplikasi web ORBIT.

Komponen yang perlu dianalisis:

Web server.

Runtime backend.

Frontend assets.

Database server.

File storage.

Konfigurasi lingkungan.

HTTPS.

Backup.

Logging.

Monitoring.

Lingkungan yang perlu dipertimbangkan:

Development.

Testing.

Production.

Ketentuan:

Konfigurasi development tidak boleh digunakan langsung untuk production tanpa penyesuaian.

Secret tidak boleh dimasukkan ke repository.

Database production harus memiliki backup.

File privat harus tetap terlindungi.

Proses deployment harus dapat diulang dan didokumentasikan.

Teknologi dan layanan deployment belum ditetapkan.

14. Diagram Arsitektur yang Wajib Dibuat

AI harus menghasilkan diagram visual untuk menjelaskan arsitektur ORBIT.

Minimal mencakup:

System Context Diagram
Memperlihatkan aktor dan batas sistem ORBIT.

High-Level Architecture Diagram
Memperlihatkan browser, frontend, backend, database, file storage, dan komponen integrasi.

Application Component Diagram
Memperlihatkan modul dan tanggung jawab setiap komponen.

Authentication and Authorization Flow
Memperlihatkan proses login, identifikasi peran, dan pemeriksaan akses.

Data Flow Diagram
Memperlihatkan aliran data pada proses utama ORBIT.

LPJ Extraction Architecture
Memperlihatkan alur upload, penyimpanan, ekstraksi, peninjauan, koreksi, dan konfirmasi.

Deployment Diagram
Memperlihatkan komponen yang berjalan pada lingkungan deployment.

Diagram harus:

Menggunakan notasi yang jelas.

Menampilkan hubungan dan arah aliran.

Konsisten dengan requirement dan database.

Memiliki keterangan yang dapat dipahami.

Tidak sekadar berupa daftar komponen.

15. Keputusan Teknologi yang Harus Dianalisis

AI harus melakukan analisis dan memberikan rekomendasi untuk:

15.1 Backend

Pertimbangkan:

Framework.

Bahasa pemrograman.

Arsitektur aplikasi.

Sistem routing.

Validasi.

ORM atau data access layer.

Authentication dan authorization.

15.2 Frontend

Pertimbangkan:

Pendekatan server-rendered atau frontend terpisah.

Framework atau library.

Pengelolaan state apabila diperlukan.

Komponen antarmuka.

Integrasi API.

Responsivitas.

15.3 Database

Pertimbangkan:

Relational database.

Storage engine.

Transaction handling.

Indexing.

Backup.

Rekomendasi harus konsisten dengan database.md.

15.4 File Storage

Pertimbangkan:

Local storage.

Object storage.

Pengaturan akses publik dan privat.

Backup dan retensi.

15.5 Document Extraction

Pertimbangkan:

Parsing PDF dan DOCX.

OCR.

AI-based extraction.

Human verification.

15.6 Deployment

Pertimbangkan:

Hosting.

Web server.

Domain dan HTTPS.

Database hosting.

Penyimpanan file.

Biaya operasional.

Untuk setiap pilihan, AI wajib memberikan:

Rekomendasi.

Alasan teknis.

Kelebihan.

Kekurangan.

Dampak terhadap kebutuhan ORBIT.

Risiko dan kebutuhan tambahan.

Jangan menetapkan teknologi sebagai keputusan final sebelum hasil analisis disetujui.

16. Ketergantungan Antar Dokumen

Arsitektur harus konsisten dengan dokumen berikut:

Dokumen

Hubungan

AGENTS.md

Instruksi kerja AI dan batasan proyek

requirement.md

Kebutuhan fungsional dan nonfungsional

database.md

Struktur dan relasi data

design.md

Antarmuka dan pengalaman pengguna

rules.md

Standar implementasi dan keamanan

task.md

Tahapan dan pembagian pekerjaan

Apabila ditemukan ketidaksesuaian:

Identifikasi bagian yang bertentangan.

Jelaskan dampaknya.

Tentukan dokumen yang perlu diperbarui.

Jangan menyelesaikan konflik dengan mengubah keputusan secara diam-diam.

17. Kriteria Penerimaan Architecture Design

Dokumen arsitektur dapat dinyatakan siap apabila:

Struktur arsitektur sesuai dengan kebutuhan ORBIT.

Pemisahan public website dan dashboard internal jelas.

Pembagian tanggung jawab setiap layer jelas.

Pembagian modul sistem jelas.

Mekanisme autentikasi dan otorisasi telah dirancang.

Perbedaan kewenangan Ketua dan Sekretaris diterapkan.

Alur data utama telah dijelaskan.

Integrasi database telah sesuai dengan database.md.

Penyimpanan file publik dan privat telah dibedakan.

Arsitektur ekstraksi LPJ telah dirancang.

Verifikasi manusia pada LPJ tetap dipertahankan.

Audit logging telah dirancang.

Kontrol keamanan telah dipetakan.

Deployment architecture telah dijelaskan.

Diagram arsitektur tersedia dalam bentuk visual.

Teknologi yang dipilih memiliki alasan yang jelas.

Risiko dan batasan teknis telah didokumentasikan.

Tidak ada keputusan teknis yang bertentangan dengan requirement yang telah disetujui.

18. Ketentuan untuk AI dan Developer

Baca AGENTS.md sebelum melakukan pekerjaan.

Gunakan requirement.md sebagai sumber kebutuhan sistem.

Gunakan database.md sebagai acuan rancangan data setelah divalidasi.

Jangan langsung memulai coding ketika arsitektur belum disetujui.

Jangan memilih teknologi hanya berdasarkan popularitas.

Jangan membuat sistem menjadi lebih kompleks daripada kebutuhan.

Jangan mengubah pembagian peran Ketua dan Sekretaris.

Jangan membuat akun untuk seluruh anggota.

Jangan menganggap hasil ekstraksi LPJ sebagai data final tanpa verifikasi.

Jangan membiarkan data privat dapat diakses melalui public endpoint.

Jangan membuat diagram yang hanya berupa teks apabila diagram visual diminta.

Dokumentasikan keputusan arsitektur beserta alasannya.

Tandai hal yang belum diputuskan.

Pastikan seluruh diagram, alur, dan deskripsi konsisten.

Jangan mengimplementasikan perubahan arsitektur tanpa persetujuan apabila perubahan tersebut berdampak pada kebutuhan atau keputusan yang telah disepakati.

Arsitektur baru dapat dianggap final setelah seluruh komponen, alur, teknologi, diagram, dan keputusan teknis dianalisis serta disetujui.