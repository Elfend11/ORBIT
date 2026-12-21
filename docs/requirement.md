REQUIREMENT DOCUMENT

ORBIT — Organization Management & Monitoring System

Nama Proyek: ORBIT
Kepanjangan: Organization Management & Monitoring System
Tagline: Organize. Collaborate. Monitor.
Jenis Sistem: Web-Based Organization Management System
Status Dokumen: Draft Kebutuhan Sistem
Versi: 1.0

1. Pendahuluan

1.1 Latar Belakang

ORBIT merupakan sistem informasi berbasis web yang dikembangkan untuk mendukung pengelolaan administrasi, pemantauan program kerja, pengelolaan kegiatan, dokumentasi pertanggungjawaban, serta penyusunan laporan organisasi mahasiswa.

Sistem ini dirancang untuk membantu pengurus organisasi dalam mengelola data dan aktivitas organisasi secara terstruktur, terpusat, dan terdokumentasi.

ORBIT memiliki dua lingkungan utama, yaitu:

Public Website, sebagai media informasi dan publikasi organisasi yang dapat diakses oleh pengunjung tanpa autentikasi.

Internal Management Dashboard, sebagai lingkungan pengelolaan data organisasi yang hanya dapat diakses oleh admin terautentikasi.

ORBIT berfokus pada kebutuhan administrasi dan monitoring organisasi. Sistem tidak dirancang sebagai platform kolaborasi yang mengharuskan seluruh anggota organisasi memiliki akun.

1.2 Tujuan Sistem

ORBIT bertujuan untuk:

Menyediakan pusat informasi resmi organisasi.

Mempermudah pengelolaan data anggota.

Mengelola program kerja dan penugasan secara terstruktur.

Memantau perkembangan pelaksanaan program kerja.

Mengelola jadwal dan informasi kegiatan.

Mengarsipkan dokumen Laporan Pertanggungjawaban (LPJ).

Membantu pencatatan dan rekapitulasi keuangan kegiatan.

Menyediakan evaluasi dan laporan organisasi.

Menyediakan riwayat aktivitas pengelolaan data melalui audit log.

Memberikan akses monitoring kepada Ketua tanpa memberikan kewenangan pengelolaan operasional.

1.3 Ruang Lingkup

ORBIT mencakup:

A. Public Website

Beranda.

Profil organisasi.

Visi dan misi.

Struktur organisasi.

Direktori anggota dengan informasi publik terbatas.

Informasi jumlah anggota berdasarkan angkatan.

B. Internal Management Dashboard

Dashboard monitoring.

Manajemen data anggota.

Manajemen program kerja.

Manajemen penugasan.

Manajemen jadwal kegiatan.

Monitoring progres.

Upload dan ekstraksi LPJ.

Verifikasi hasil ekstraksi LPJ.

Rekapitulasi keuangan.

Evaluasi kegiatan dan program kerja.

Pembuatan dan pengelolaan laporan.

Audit log.

Pengelolaan informasi publik.

Pengelolaan akun admin.

1.4 Batasan Sistem

Sistem hanya ditujukan untuk satu organisasi dalam satu instalasi.

Sistem memiliki dua aktor utama: Pengunjung dan Admin.

Pengunjung tidak perlu login untuk mengakses informasi publik.

Tidak tersedia fitur registrasi akun publik.

Tidak seluruh anggota organisasi memiliki akun ORBIT.

Pengelolaan data operasional dilakukan oleh Sekretaris.

Ketua memiliki akses monitoring dan pengawasan, bukan pengelolaan operasional.

Pembaruan progres anggota dilakukan melalui pencatatan oleh Sekretaris berdasarkan informasi yang diterima dari anggota.

Pengumpulan dokumen LPJ oleh anggota dilakukan di luar sistem. Sekretaris menjadi pihak yang mengunggah dokumen ke ORBIT.

Hasil ekstraksi LPJ wajib ditinjau dan dikonfirmasi oleh Sekretaris sebelum disimpan sebagai data terverifikasi.

Sistem tidak boleh menganggap hasil ekstraksi dokumen selalu akurat.

Teknologi, framework, layanan ekstraksi dokumen, dan metode deployment belum ditetapkan dalam dokumen ini.

2. Identifikasi Aktor

ORBIT memiliki dua aktor utama.

2.1 Pengunjung (Visitor)

Pengunjung merupakan pengguna umum yang mengakses halaman publik ORBIT tanpa melakukan autentikasi.

Hak akses:

Melihat halaman beranda.

Melihat profil organisasi.

Melihat visi dan misi.

Melihat struktur organisasi.

Melihat direktori anggota yang telah disetujui untuk dipublikasikan.

Melihat jumlah anggota berdasarkan angkatan.

Batasan:

Tidak dapat mengakses dashboard internal.

Tidak dapat melihat data pribadi anggota yang bersifat terbatas.

Tidak dapat mengelola data organisasi.

Tidak dapat membuat akun atau melakukan registrasi.

2.2 Admin

Admin merupakan aktor internal yang telah terautentikasi dan terdiri atas dua peran dengan kewenangan berbeda.

A. Ketua

Ketua bertindak sebagai pengawas dan pemantau pelaksanaan organisasi.

Hak akses:

Melihat dashboard.

Melihat data anggota.

Melihat program kerja.

Melihat penugasan.

Melihat jadwal kegiatan.

Melihat progres pelaksanaan program kerja.

Melihat dokumen dan hasil verifikasi LPJ.

Melihat rekapitulasi keuangan.

Melihat evaluasi.

Melihat laporan.

Melihat audit log.

Melihat informasi publik yang dikelola sistem.

Batasan:

Tidak melakukan pengelolaan data operasional.

Tidak membuat atau mengubah program kerja.

Tidak mengubah penugasan dan jadwal.

Tidak mengubah progres.

Tidak mengunggah atau mengelola LPJ.

Tidak mengelola transaksi keuangan.

Tidak mengubah evaluasi dan laporan.

Tidak mengubah informasi publik.

B. Sekretaris

Sekretaris bertindak sebagai pengelola operasional dan administrasi ORBIT.

Hak akses:

Mengelola data anggota.

Mengelola informasi publik.

Mengelola program kerja.

Mengelola penugasan.

Mengelola jadwal kegiatan.

Memperbarui dan memantau progres.

Mengunggah dokumen LPJ.

Menjalankan proses ekstraksi LPJ.

Meninjau dan mengonfirmasi hasil ekstraksi.

Mengelola rekapitulasi keuangan.

Mengelola evaluasi.

Membuat dan mengelola laporan.

Melihat audit log.

Mengelola data operasional lainnya sesuai kewenangannya.

3. Matriks Hak Akses

Fitur

Pengunjung

Ketua

Sekretaris

Public Website

Lihat

Lihat

Lihat

Login Admin

Tidak

Ya

Ya

Dashboard

Tidak

Lihat

Lihat

Data Anggota

Publik terbatas

Lihat

Kelola

Program Kerja

Tidak

Lihat

Kelola

Penugasan

Tidak

Lihat

Kelola

Jadwal Kegiatan

Tidak

Lihat

Kelola

Monitoring Progres

Tidak

Lihat

Kelola

Upload LPJ

Tidak

Lihat

Kelola

Ekstraksi LPJ

Tidak

Lihat hasil

Jalankan

Verifikasi LPJ

Tidak

Lihat hasil

Kelola

Rekap Keuangan

Tidak

Lihat

Kelola

Evaluasi

Tidak

Lihat

Kelola

Laporan

Tidak

Lihat

Kelola

Audit Log

Tidak

Lihat

Lihat

Informasi Publik

Publik terbatas

Lihat

Kelola

Akun Admin

Tidak

Sesuai ketentuan pengelolaan akun

Sesuai ketentuan pengelolaan akun

Catatan: Mekanisme pembuatan akun admin, perubahan akun, dan pemulihan akun masih perlu ditentukan pada tahap desain teknis.

4. Kebutuhan Fungsional

Kebutuhan fungsional menjelaskan fungsi yang wajib disediakan oleh ORBIT.

4.1 Autentikasi dan Otorisasi Admin

FR-01 — Login Admin

Sistem harus menyediakan halaman login khusus admin.

FR-02 — Validasi Kredensial

Sistem harus memvalidasi kredensial admin sebelum memberikan akses ke dashboard.

FR-03 — Identifikasi Peran

Sistem harus mengidentifikasi peran admin yang berhasil login, yaitu Ketua atau Sekretaris.

FR-04 — Pembatasan Hak Akses

Sistem harus menerapkan hak akses berdasarkan peran admin.

FR-05 — Pembatasan Dashboard

Sistem harus menampilkan dan mengizinkan tindakan sesuai kewenangan masing-masing peran.

FR-06 — Logout

Sistem harus menyediakan fungsi logout untuk mengakhiri sesi admin.

4.2 Public Website

FR-07 — Halaman Beranda

Sistem harus menyediakan halaman beranda yang menampilkan informasi utama organisasi.

FR-08 — Profil Organisasi

Sistem harus menampilkan profil organisasi.

FR-09 — Visi dan Misi

Sistem harus menampilkan visi dan misi organisasi.

FR-10 — Struktur Organisasi

Sistem harus menampilkan struktur organisasi.

FR-11 — Direktori Anggota Publik

Sistem harus menampilkan informasi anggota yang telah disetujui untuk dipublikasikan.

FR-12 — Jumlah Anggota Berdasarkan Angkatan

Sistem harus menampilkan rekapitulasi jumlah anggota berdasarkan angkatan tanpa membuka data pribadi yang tidak diperlukan.

FR-13 — Pengelolaan Informasi Publik

Sistem harus memungkinkan Sekretaris mengelola konten yang ditampilkan pada public website.

4.3 Manajemen Data Anggota

FR-14 — Pengelolaan Data Anggota

Sistem harus memungkinkan Sekretaris menambahkan, melihat, mengubah, dan mengelola data anggota.

FR-15 — Pengelompokan Anggota

Sistem harus mendukung pengelompokan anggota berdasarkan angkatan, divisi, dan jabatan sesuai kebutuhan organisasi.

FR-16 — Pembatasan Data Publik

Sistem harus membedakan data anggota yang dapat ditampilkan kepada publik dan data yang hanya dapat diakses admin.

FR-17 — Persetujuan Publikasi

Sistem harus mendukung pengaturan informasi anggota yang boleh dipublikasikan dengan memperhatikan persetujuan anggota.

4.4 Manajemen Program Kerja

FR-18 — Pengelolaan Program Kerja

Sistem harus memungkinkan Sekretaris menambahkan, melihat, mengubah, dan mengelola program kerja.

FR-19 — Informasi Program Kerja

Sistem harus menyimpan informasi program kerja, sekurang-kurangnya:

Nama program kerja.

Deskripsi.

Tujuan.

Penanggung jawab.

Periode pelaksanaan.

Status pelaksanaan.

Target dan progres.

FR-20 — Monitoring Program Kerja

Sistem harus menyediakan informasi perkembangan setiap program kerja.

4.5 Manajemen Penugasan

FR-21 — Pengelolaan Tugas

Sistem harus memungkinkan Sekretaris membuat dan mengelola tugas yang berkaitan dengan program kerja.

FR-22 — Penetapan Penanggung Jawab

Sistem harus memungkinkan Sekretaris menetapkan anggota sebagai penanggung jawab tugas.

FR-23 — Informasi Tugas

Setiap tugas harus dapat memiliki informasi:

Nama tugas.

Deskripsi.

Program kerja terkait.

Penanggung jawab.

Tenggat waktu.

Status tugas.

FR-24 — Status Tugas

Sistem harus mendukung empat status tugas:

Belum Dikerjakan.

Sedang Dikerjakan.

Menunggu Verifikasi.

Selesai.

FR-25 — Pembaruan Status Tugas

Sekretaris memperbarui status tugas berdasarkan informasi perkembangan yang diterima dari anggota. Status tugas tetap terdiri atas empat nilai: Belum Dikerjakan, Sedang Dikerjakan, Menunggu Verifikasi, dan Selesai. Status Selesai tidak dapat ditetapkan langsung melalui pembuatan atau pembaruan tugas.

FR-26 — Verifikasi Penyelesaian Tugas

Sistem harus memungkinkan Sekretaris memverifikasi penyelesaian tugas sebelum status ditetapkan menjadi Selesai. Verifikasi dan penolakan hanya dapat dilakukan oleh aktor yang diizinkan Policy (Sekretaris aktif) dari status Menunggu Verifikasi.

FR-26A — Penolakan Verifikasi Tugas

Sistem harus memungkinkan Sekretaris menolak tugas berstatus Menunggu Verifikasi dengan alasan penolakan wajib (tidak kosong, maksimal 1.000 karakter). Penolakan mengembalikan status tugas menjadi Sedang Dikerjakan, menghapus metadata verifikasi, menghitung ulang progres program kerja, dan mencatat riwayat penolakan (alasan, admin, waktu, status sebelum/sesudah) pada audit log append-only. Tugas yang ditolak dapat diperbaiki dan diajukan kembali ke Menunggu Verifikasi; tugas tidak pernah menjadi Selesai tanpa verifikasi Sekretaris.

4.6 Manajemen Jadwal Kegiatan

FR-27 — Pengelolaan Jadwal

Sistem harus memungkinkan Sekretaris membuat, melihat, mengubah, dan menghapus jadwal kegiatan sesuai aturan pengelolaan data.

FR-28 — Informasi Jadwal

Jadwal kegiatan harus dapat memuat:

Nama kegiatan.

Tanggal.

Waktu.

Lokasi.

Deskripsi.

Penanggung jawab.

Program kerja terkait.

FR-29 — Tampilan Kalender

Sistem harus menyediakan tampilan jadwal kegiatan secara terstruktur dan mudah dipantau.

4.7 Monitoring Progres

FR-30 — Perhitungan Progres Otomatis

Sistem harus menghitung progres program kerja berdasarkan jumlah tugas yang telah selesai dibandingkan dengan total tugas yang terkait.

Rumus dasar:

Progres Otomatis = (Jumlah Tugas Selesai / Total Tugas) × 100%

FR-31 — Penyesuaian Progres Manual

Sistem harus memungkinkan Sekretaris menyesuaikan nilai progres secara manual apabila kondisi pelaksanaan membutuhkan penilaian tambahan.

FR-32 — Alasan Penyesuaian

Setiap penyesuaian progres manual wajib disertai alasan.

FR-33 — Riwayat Penyesuaian

Sistem harus menyimpan:

Nilai progres otomatis.

Nilai progres setelah penyesuaian.

Alasan penyesuaian.

Admin yang melakukan penyesuaian.

Waktu penyesuaian.

FR-34 — Transparansi Progres

Sistem harus dapat menampilkan progres otomatis dan progres hasil penyesuaian secara terpisah agar perubahan tetap dapat ditelusuri.

4.8 Upload dan Ekstraksi LPJ

FR-35 — Upload Dokumen LPJ

Sistem harus memungkinkan Sekretaris mengunggah dokumen LPJ hanya dalam format yang dapat divalidasi dan diproses ekstraksinya, yaitu PDF dan DOCX. Validasi wajib memeriksa kesesuaian ekstensi dan tipe MIME (PDF: `pdf` dengan `application/pdf`; DOCX: `docx` dengan `application/vnd.openxmlformats-officedocument.wordprocessingml.document`), menolak format lain termasuk `.doc` (Word 97-2003), file rusak/palsu, serta ukuran di atas 10 MB. Tidak ada format yang hanya didukung untuk penyimpanan tanpa ekstraksi.

FR-36 — Pengaitan LPJ

Sistem harus memungkinkan Sekretaris menghubungkan dokumen LPJ dengan program kerja atau kegiatan yang sesuai.

FR-37 — Penyimpanan Dokumen Asli

Sistem harus menyimpan dokumen asli yang diunggah sebagai arsip.

FR-38 — Ekstraksi Informasi LPJ

Sistem harus menyediakan proses ekstraksi informasi dari dokumen LPJ yang diunggah.

FR-39 — Informasi Hasil Ekstraksi

Sistem harus dapat mengidentifikasi informasi berikut apabila tersedia dalam dokumen:

Identitas kegiatan.

Nama kegiatan.

Tanggal dan lokasi.

Penanggung jawab.

Pelaksanaan dan hasil kegiatan.

Anggota atau panitia yang terlibat.

Kendala.

Solusi.

Pemasukan.

Pengeluaran.

Dokumentasi.

Evaluasi dan rekomendasi.

FR-40 — Peninjauan Hasil Ekstraksi

Sistem harus menampilkan hasil ekstraksi agar dapat ditinjau oleh Sekretaris.

FR-41 — Koreksi Hasil Ekstraksi

Sistem harus memungkinkan Sekretaris memperbaiki informasi hasil ekstraksi yang tidak sesuai dengan dokumen asli.

FR-42 — Konfirmasi Hasil Ekstraksi

Sistem hanya boleh menyimpan hasil ekstraksi sebagai data terverifikasi setelah dikonfirmasi oleh Sekretaris.

FR-43 — Status Ekstraksi

Sistem harus membedakan status dokumen LPJ: `uploaded` (belum diekstraksi), `extracted` (hasil ekstraksi tersedia dan menunggu peninjauan), `reviewed` (hasil ekstraksi telah dikoreksi), `verified` (telah dikonfirmasi dan immutable), dan `rejected` (ditolak dengan alasan wajib).

Catatan: Metode dan teknologi ekstraksi dokumen belum ditentukan. Sistem harus tetap menyediakan proses peninjauan dan koreksi manusia.

4.9 Manajemen Rekapitulasi Keuangan

FR-44 — Pencatatan Pemasukan

Sistem harus memungkinkan Sekretaris mencatat pemasukan kegiatan.

FR-45 — Pencatatan Pengeluaran

Sistem harus memungkinkan Sekretaris mencatat pengeluaran kegiatan.

FR-46 — Kategori Transaksi

Sistem harus mendukung pengelompokan transaksi berdasarkan kategori.

FR-47 — Perhitungan Saldo

Sistem harus menghitung saldo berdasarkan total pemasukan dikurangi total pengeluaran.

FR-48 — Riwayat Transaksi

Sistem harus menyediakan riwayat transaksi keuangan yang dapat ditinjau oleh Ketua dan Sekretaris sesuai hak aksesnya.

FR-49 — Lampiran Transaksi

Sistem harus mendukung penyimpanan lampiran atau bukti transaksi apabila tersedia.

4.10 Manajemen Evaluasi

FR-50 — Pengelolaan Evaluasi

Sistem harus memungkinkan Sekretaris mencatat dan mengelola evaluasi program kerja atau kegiatan.

FR-51 — Informasi Evaluasi

Evaluasi dapat memuat:

Hasil pelaksanaan.

Pencapaian target.

Kendala.

Faktor pendukung.

Solusi.

Rekomendasi perbaikan.

FR-52 — Riwayat Evaluasi

Sistem harus menyimpan evaluasi yang berkaitan dengan program kerja atau kegiatan.

4.11 Laporan dan Arsip

FR-53 — Pembuatan Laporan

Sistem harus memungkinkan Sekretaris menyusun laporan berdasarkan data yang tersedia.

FR-54 — Akses Laporan

Sistem harus memungkinkan Ketua melihat laporan organisasi.

FR-55 — Arsip Dokumen

Sistem harus menyediakan pengelolaan arsip dokumen organisasi, termasuk dokumen LPJ.

FR-56 — Informasi Laporan

Laporan dapat mencakup data program kerja, progres, kegiatan, keuangan, dan evaluasi sesuai kebutuhan.

4.12 Audit Log

FR-57 — Pencatatan Aktivitas

Sistem harus mencatat aktivitas penting yang dilakukan oleh admin.

FR-58 — Informasi Audit Log

Audit log sekurang-kurangnya menyimpan:

Identitas admin.

Waktu aktivitas.

Jenis tindakan.

Data yang terdampak.

Nilai sebelum dan sesudah perubahan apabila relevan.

FR-59 — Akses Audit Log

Ketua dan Sekretaris dapat melihat audit log sesuai hak aksesnya.

FR-60 — Perlindungan Audit Log

Audit log tidak boleh diubah atau dihapus melalui antarmuka pengelolaan normal ORBIT.

4.13 Pengelolaan Akun Admin

FR-61 — Pengelolaan Akun

Sistem harus menyediakan mekanisme pengelolaan akun admin untuk peran Ketua dan Sekretaris.

FR-62 — Pembatasan Akun

Sistem tidak menyediakan pembuatan akun mandiri oleh pengunjung atau anggota organisasi.

Catatan: Mekanisme provisioning, perubahan kredensial, dan pemulihan akun perlu ditentukan pada tahap desain teknis.

5. Kebutuhan Nonfungsional

5.1 Keamanan

NFR-01: Sistem harus menerapkan autentikasi untuk seluruh akses dashboard internal.

NFR-02: Sistem harus menerapkan otorisasi berdasarkan peran Ketua dan Sekretaris.

NFR-03: Sistem harus mencegah pengguna mengakses fungsi di luar hak aksesnya, termasuk melalui akses langsung ke URL atau endpoint.

NFR-04: Kredensial admin harus disimpan secara aman dan tidak dalam bentuk teks biasa.

NFR-05: Data pribadi anggota harus dilindungi dari akses publik yang tidak berwenang.

NFR-06: Sistem harus memvalidasi file yang diunggah berdasarkan format, ukuran, dan ketentuan keamanan yang ditetapkan pada tahap implementasi.

NFR-07: Sistem harus melindungi audit log dari perubahan yang tidak sah.

5.2 Privasi Data

NFR-08: Sistem harus membedakan informasi anggota yang bersifat publik dan privat.

NFR-09: Publikasi foto profil dan informasi anggota harus memperhatikan persetujuan anggota.

NFR-10: Informasi sensitif anggota tidak boleh ditampilkan pada public website.

5.3 Keandalan dan Integritas Data

NFR-11: Sistem harus menjaga konsistensi data antar modul.

NFR-12: Proses penyimpanan data yang saling berkaitan harus menjaga integritas transaksi.

NFR-13: Dokumen LPJ asli harus tetap tersedia sebagai arsip meskipun hasil ekstraksi mengalami koreksi.

NFR-14: Sistem harus menjaga riwayat perubahan penting agar dapat ditelusuri.

5.4 Kemudahan Penggunaan

NFR-15: Antarmuka harus mudah dipahami oleh admin.

NFR-16: Informasi dashboard harus disajikan secara terstruktur dan mudah dipantau.

NFR-17: Sistem harus menyediakan navigasi yang konsisten antara modul.

NFR-18: Sistem harus memberikan umpan balik yang jelas terhadap tindakan pengguna, seperti keberhasilan, kegagalan, validasi, dan status pemrosesan.

5.5 Kompatibilitas dan Responsivitas

NFR-19: Sistem harus dapat diakses melalui browser modern.

NFR-20: Antarmuka harus menyesuaikan ukuran layar desktop, tablet, dan perangkat mobile.

5.6 Pemeliharaan

NFR-21: Sistem harus memiliki struktur yang memungkinkan pengembangan dan pemeliharaan secara bertahap.

NFR-22: Implementasi harus mengikuti standar dan aturan teknis yang nantinya ditetapkan dalam rules.md.

6. Aturan Bisnis

Bagian ini menetapkan aturan operasional yang harus menjadi acuan implementasi.

BR-01 — Ruang Lingkup Organisasi

Satu instalasi ORBIT hanya mengelola satu organisasi.

BR-02 — Aktor Sistem

Aktor sistem hanya Pengunjung dan Admin. Ketua dan Sekretaris merupakan variasi peran dari aktor Admin.

BR-03 — Registrasi

Tidak tersedia registrasi akun publik.

BR-04 — Pembagian Kewenangan

Ketua memiliki hak monitoring, sedangkan Sekretaris memiliki hak pengelolaan operasional.

BR-05 — Data Anggota

Data anggota dikelola oleh Sekretaris. Ketua hanya memiliki akses melihat.

BR-06 — Data Publik

Hanya informasi anggota yang telah disetujui untuk dipublikasikan yang dapat ditampilkan kepada pengunjung.

BR-07 — Pembaruan Tugas

Pembaruan status tugas dilakukan oleh Sekretaris berdasarkan informasi yang diterima dari anggota.

BR-08 — Verifikasi Tugas

Tugas tidak dapat dinyatakan Selesai sebelum melalui verifikasi Sekretaris. Penolakan verifikasi wajib memiliki alasan, mengembalikan tugas ke Sedang Dikerjakan, memungkinkan perbaikan dan pengajuan ulang, serta tercatat pada audit log append-only. Verifikasi dan penolakan hanya dapat dilakukan oleh aktor yang diizinkan Policy.

BR-09 — Perhitungan Progres

Progres otomatis dihitung berdasarkan jumlah tugas selesai dibandingkan total tugas dalam program kerja terkait.

BR-10 — Penyesuaian Progres

Sekretaris dapat melakukan penyesuaian progres dengan alasan wajib dan riwayat yang tersimpan.

BR-11 — Dokumen LPJ

Dokumen LPJ dikumpulkan anggota kepada Sekretaris melalui mekanisme di luar ORBIT.

BR-12 — Upload LPJ

Sekretaris menjadi pihak yang mengunggah dokumen LPJ ke ORBIT. Dokumen yang diterima hanya PDF dan DOCX yang dapat diproses ekstraksinya, dengan ekstensi dan tipe MIME yang sesuai serta ukuran maksimal 10 MB; format lain termasuk `.doc`, file rusak/palsu, dan ketidaksesuaian ekstensi-MIME ditolak.

BR-13 — Verifikasi Ekstraksi

Hasil ekstraksi LPJ tidak boleh langsung dianggap sebagai data final sebelum diperiksa dan dikonfirmasi Sekretaris.

BR-14 — Arsip LPJ

Dokumen LPJ asli harus tetap disimpan sebagai arsip.

BR-15 — Keuangan

Saldo kegiatan dihitung dari total pemasukan dikurangi total pengeluaran.

BR-16 — Audit Log

Aktivitas penting admin harus tercatat dan tidak dapat diubah melalui antarmuka normal.

BR-17 — Hak Akses

Seluruh tindakan pengelolaan harus melewati pemeriksaan otorisasi, bukan hanya menyembunyikan tombol pada antarmuka.

7. Kebutuhan Data Utama

Sistem membutuhkan kelompok data berikut. Daftar ini merupakan inventaris kebutuhan data awal, bukan keputusan final mengenai jumlah tabel atau struktur database.

Kelompok Data

Informasi yang Dikelola

Admin

Akun, kredensial, dan peran admin

Profil Organisasi

Identitas, deskripsi, visi, misi

Anggota

Biodata, angkatan, divisi, jabatan

Publikasi Anggota

Informasi anggota yang disetujui untuk publik

Divisi dan Jabatan

Struktur organisasi

Program Kerja

Identitas, tujuan, periode, penanggung jawab

Tugas

Deskripsi, penanggung jawab, tenggat, status

Penyesuaian Progres

Nilai otomatis, nilai penyesuaian, alasan, riwayat

Kegiatan dan Jadwal

Informasi kegiatan dan waktu pelaksanaan

Dokumen LPJ

File asli dan keterkaitan dengan kegiatan

Hasil Ekstraksi LPJ

Data hasil pembacaan dokumen dan status verifikasi

Keuangan LPJ

Pemasukan dan pengeluaran dalam LPJ

Transaksi Keuangan

Pemasukan, pengeluaran, kategori, bukti

Evaluasi

Hasil evaluasi dan rekomendasi

Laporan

Dokumen dan hasil rekapitulasi

Konten Publik

Informasi yang ditampilkan pada website

Audit Log

Riwayat aktivitas admin

Struktur entitas, relasi, atribut, constraint, dan normalisasi akan ditentukan dalam database.md berdasarkan kebutuhan yang telah dijelaskan pada dokumen ini.

8. Alur Bisnis Utama

8.1 Akses Pengunjung

Pengunjung membuka website ORBIT.

Sistem menampilkan halaman publik.

Pengunjung memilih informasi yang ingin dilihat.

Sistem menampilkan informasi sesuai batas publikasi.

Pengunjung tidak dapat memasuki dashboard internal.

8.2 Akses Admin

Admin membuka halaman login.

Admin memasukkan kredensial.

Sistem memvalidasi kredensial.

Sistem mengidentifikasi peran admin.

Sistem menampilkan dashboard sesuai kewenangan.

Admin menggunakan fitur yang diizinkan.

Admin melakukan logout untuk mengakhiri sesi.

8.3 Pengelolaan Program Kerja

Sekretaris membuka modul program kerja.

Sekretaris membuat atau memilih program kerja.

Sekretaris mengisi informasi program kerja.

Sekretaris menyimpan data.

Sistem menampilkan program kerja.

Sekretaris dapat menambahkan tugas dan penanggung jawab.

Sistem menyediakan informasi program kerja untuk monitoring Ketua.

8.4 Monitoring Progres

Sekretaris membuka program kerja.

Sekretaris melihat daftar tugas.

Sekretaris memperbarui status berdasarkan laporan anggota.

Jika tugas diajukan untuk verifikasi, Sekretaris dapat memverifikasi atau menolaknya.

Penolakan wajib disertai alasan dan mengembalikan status ke Sedang Dikerjakan agar tugas dapat diperbaiki dan diajukan kembali.

Sistem menghitung progres otomatis.

Jika diperlukan, Sekretaris melakukan penyesuaian manual.

Sekretaris mengisi alasan penyesuaian.

Sistem menyimpan nilai dan riwayat perubahan.

Ketua dapat melihat hasil monitoring.

8.5 Pengelolaan LPJ

Anggota menyerahkan dokumen LPJ kepada Sekretaris melalui mekanisme di luar sistem.

Sekretaris membuka modul LPJ.

Sekretaris mengunggah dokumen PDF atau DOCX yang ekstensi dan tipe MIME-nya sesuai.

Sekretaris menghubungkan dokumen dengan kegiatan atau program kerja.

Sistem menyimpan dokumen asli.

Sistem menjalankan proses ekstraksi.

Sistem menampilkan hasil ekstraksi.

Sekretaris memeriksa dan mengoreksi hasil.

Sekretaris mengonfirmasi hasil.

Sistem menyimpan data yang telah diverifikasi dan mempertahankan dokumen asli sebagai arsip.

8.6 Monitoring Ketua

Ketua login.

Sistem mengidentifikasi peran Ketua.

Sistem menampilkan dashboard monitoring.

Ketua memilih informasi yang ingin ditinjau.

Sistem menampilkan data sesuai hak akses baca.

Ketua dapat melihat laporan dan audit log.

Ketua tidak dapat mengubah data operasional.

9. Kriteria Penerimaan Sistem

ORBIT dinyatakan memenuhi kebutuhan dasar apabila:

Pengunjung dapat mengakses seluruh informasi publik tanpa login.

Pengunjung tidak dapat mengakses dashboard internal.

Tidak tersedia registrasi akun publik.

Ketua dan Sekretaris dapat login dengan hak akses berbeda.

Ketua hanya dapat melihat data operasional.

Sekretaris dapat mengelola data operasional.

Data anggota dapat dibedakan antara informasi publik dan privat.

Program kerja dapat dikelola dan dikaitkan dengan tugas.

Tugas mendukung empat status yang telah ditetapkan.

Tugas tidak dapat menjadi Selesai tanpa verifikasi Sekretaris; penolakan verifikasi wajib beralasan, mengembalikan tugas ke Sedang Dikerjakan, memungkinkan perbaikan/pengajuan ulang, dan tercatat riwayatnya di audit log.

Progres otomatis dapat dihitung berdasarkan penyelesaian tugas.

Penyesuaian progres manual wajib memiliki alasan dan riwayat.

Jadwal kegiatan dapat dikelola dan ditampilkan secara terstruktur.

Dokumen LPJ PDF atau DOCX dapat diunggah dan diarsipkan.

Format di luar PDF/DOCX (termasuk `.doc`), ketidaksesuaian ekstensi-MIME, file rusak/palsu, atau ukuran di atas 10 MB ditolak tanpa menyimpan data/file.

Hasil ekstraksi LPJ dapat ditinjau, dikoreksi, dan dikonfirmasi.

Data keuangan dapat direkapitulasi.

Evaluasi dapat dicatat dan diakses sesuai kewenangan.

Laporan dapat dibuat dan dilihat sesuai kewenangan.

Aktivitas penting admin tercatat dalam audit log.

Audit log tidak dapat diubah melalui antarmuka normal.

Sistem menerapkan pemeriksaan otorisasi pada setiap tindakan yang dilindungi.

10. Hal yang Belum Diputuskan

Hal-hal berikut tidak boleh diasumsikan sebagai keputusan final oleh AI atau developer sebelum dianalisis dan disepakati:

Framework backend.

Framework atau teknologi frontend.

Versi database dan konfigurasi deployment.

Metode autentikasi dan manajemen sesi.

Mekanisme pembuatan awal akun Ketua dan Sekretaris.

Mekanisme reset password.

Layanan atau library untuk ekstraksi dokumen LPJ.

Batas maksimal ukuran dan jumlah file.

Detail format ekspor laporan.

Mekanisme backup dan pemulihan data.

Detail periode kepengurusan dan pengarsipan antarperiode.

Detail desain visual dan identitas antarmuka.

Detail kebutuhan performa dan target waktu respons.

AI harus menganalisis dampak setiap keputusan terhadap kebutuhan sistem, lalu memberikan rekomendasi yang disertai alasan. Jangan mengubah rekomendasi menjadi keputusan final tanpa persetujuan.

11. Ketentuan Penggunaan Dokumen

Dokumen ini menjadi acuan utama untuk memahami kebutuhan ORBIT.

Setiap analisis, desain, dan implementasi harus:

Mengacu pada kebutuhan yang telah ditetapkan di sini.

Mempertahankan pembagian aktor dan kewenangan.

Tidak menambahkan fitur yang bertentangan dengan batasan sistem.

Tidak mengasumsikan seluruh anggota memiliki akun.

Tidak mengasumsikan Ketua memiliki hak pengelolaan operasional.

Mempertahankan verifikasi manusia pada hasil ekstraksi LPJ.

Mempertahankan pencatatan riwayat perubahan yang diwajibkan.

Menandai kebutuhan yang belum jelas sebagai hal yang perlu dianalisis, bukan mengarang keputusan.

Mengusulkan perubahan kebutuhan hanya dengan alasan dan dampak yang jelas.

Perubahan terhadap kebutuhan sistem harus didokumentasikan melalui pembaruan versi dokumen ini dan diselaraskan dengan dokumen desain lainnya.