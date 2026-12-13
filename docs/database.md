DATABASE DESIGN DOCUMENT

ORBIT — Organization Management & Monitoring System

Nama Proyek: ORBIT
Dokumen: Database Design
Versi: 1.0
Status: Draft — Menunggu Analisis dan Validasi
Acuan Utama: docs/requirement.md

1. Tujuan Dokumen

Dokumen ini menjelaskan rancangan basis data yang dibutuhkan untuk mendukung seluruh fungsi ORBIT.

Rancangan database harus mampu:

Menyimpan data organisasi dan anggota.

Mengelola akun admin beserta pembagian hak akses.

Menyimpan program kerja dan penugasannya.

Mengelola jadwal kegiatan.

Mendukung perhitungan dan penyesuaian progres.

Menyimpan dokumen LPJ dan hasil ekstraksinya.

Mengelola rekapitulasi keuangan.

Menyimpan evaluasi dan laporan.

Mengelola konten public website.

Mencatat aktivitas admin melalui audit log.

Dokumen ini harus dianalisis kembali sebelum dijadikan skema database final.

2. Prinsip Perancangan Database

Perancangan database ORBIT harus mengikuti prinsip berikut.

2.1 Konsistensi dengan Requirement

Setiap tabel dan relasi harus memiliki dasar kebutuhan yang jelas pada requirement.md.

Jangan membuat tabel hanya karena dianggap umum digunakan dalam aplikasi organisasi.

2.2 Integritas Data

Relasi antarentitas harus menggunakan primary key dan foreign key yang sesuai.

Data yang saling berkaitan harus memiliki aturan integritas agar tidak menghasilkan data yatim atau relasi yang tidak valid.

2.3 Normalisasi

Struktur database harus menghindari:

Duplikasi data yang tidak diperlukan.

Penyimpanan beberapa nilai berbeda dalam satu kolom.

Ketergantungan atribut yang tidak sesuai.

Redundansi data yang dapat menyebabkan inkonsistensi.

Gunakan normalisasi yang sesuai dengan kebutuhan sistem, dengan mempertimbangkan kebutuhan performa dan pelaporan.

2.4 Pemisahan Data Publik dan Privat

Data anggota harus dapat dibedakan berdasarkan tingkat aksesnya.

Informasi yang boleh ditampilkan kepada pengunjung tidak boleh secara otomatis membuka seluruh biodata anggota.

2.5 Riwayat Perubahan

Data penting yang dapat mengalami penyesuaian harus memiliki mekanisme pencatatan riwayat, terutama:

Penyesuaian progres.

Aktivitas admin.

Hasil ekstraksi dan verifikasi LPJ.

Perubahan data penting lainnya sesuai hasil analisis.

2.6 Keamanan

Database harus mendukung penerapan otorisasi aplikasi, perlindungan kredensial, dan pembatasan akses terhadap informasi privat.

2.7 Teknologi Database

MySQL dengan storage engine InnoDB dapat dipertimbangkan sebagai pilihan awal. Namun, teknologi database belum menjadi keputusan final sampai ditetapkan pada architecture.md.

3. Identifikasi Entitas

Berikut adalah inventaris entitas awal berdasarkan kebutuhan ORBIT.

No.

Entitas

Fungsi

1

roles

Menyimpan definisi peran admin

2

admins

Menyimpan akun admin

3

organization_profiles

Menyimpan profil organisasi

4

divisions

Menyimpan data divisi

5

positions

Menyimpan data jabatan

6

members

Menyimpan biodata anggota

7

member_publications

Mengatur informasi anggota yang dipublikasikan

8

work_programs

Menyimpan program kerja

9

tasks

Menyimpan tugas dalam program kerja

10

task_members

Menghubungkan tugas dengan anggota penanggung jawab

11

progress_adjustments

Menyimpan riwayat penyesuaian progres

12

activities

Menyimpan data kegiatan

13

activity_schedules

Menyimpan jadwal kegiatan

14

activity_responsibles

Menghubungkan kegiatan dengan penanggung jawab

15

lpj_documents

Menyimpan informasi dan arsip dokumen LPJ

16

lpj_extractions

Menyimpan hasil ekstraksi dokumen LPJ

17

lpj_committee_members

Menyimpan anggota panitia dalam LPJ

18

lpj_financial_items

Menyimpan rincian keuangan yang diekstrak dari LPJ

19

financial_categories

Menyimpan kategori transaksi

20

financial_transactions

Menyimpan transaksi pemasukan dan pengeluaran

21

financial_attachments

Menyimpan lampiran transaksi

22

evaluations

Menyimpan evaluasi program kerja atau kegiatan

23

reports

Menyimpan informasi laporan organisasi

24

public_contents

Menyimpan konten public website

25

audit_logs

Menyimpan riwayat aktivitas admin

Catatan: Daftar tersebut merupakan kandidat entitas, bukan keputusan final mengenai jumlah tabel. AI wajib memeriksa apakah setiap entitas benar-benar diperlukan, apakah ada entitas yang perlu digabung atau dipisahkan, dan apakah terdapat kebutuhan data yang belum terakomodasi.

4. Rancangan Atribut Entitas

Atribut di bawah merupakan rancangan awal. Tipe data, panjang kolom, nullability, indeks, dan constraint harus divalidasi berdasarkan kebutuhan implementasi.

4.1 roles

Menyimpan definisi peran admin.

Atribut

Keterangan

id

Primary key

name

Nama peran, misalnya Ketua atau Sekretaris

description

Deskripsi peran

created_at

Waktu pembuatan

updated_at

Waktu perubahan

4.2 admins

Menyimpan akun pengguna internal.

Atribut

Keterangan

id

Primary key

role_id

Foreign key ke roles

name

Nama admin

email

Email untuk autentikasi

password

Password yang telah di-hash

is_active

Status akun

last_login_at

Waktu login terakhir

created_at

Waktu pembuatan

updated_at

Waktu perubahan

Ketentuan:

Admin harus memiliki satu peran yang valid.

Email harus unik.

Password tidak boleh disimpan dalam bentuk teks biasa.

Akun tidak dibuat melalui registrasi publik.

4.3 organization_profiles

Menyimpan identitas organisasi.

Atribut

Keterangan

id

Primary key

organization_name

Nama organisasi

acronym

Singkatan organisasi

description

Deskripsi organisasi

vision

Visi organisasi

mission

Misi organisasi

logo_path

Lokasi file logo

contact_email

Email organisasi

contact_phone

Nomor kontak organisasi

address

Alamat organisasi

created_at

Waktu pembuatan

updated_at

Waktu perubahan

Ketentuan:

Satu instalasi ORBIT ditujukan untuk satu organisasi.

Data profil organisasi perlu mendukung pembaruan informasi tanpa membuat banyak identitas organisasi yang tidak diperlukan.

4.4 divisions

Menyimpan informasi divisi organisasi.

Atribut

Keterangan

id

Primary key

name

Nama divisi

description

Deskripsi divisi

created_at

Waktu pembuatan

updated_at

Waktu perubahan

4.5 positions

Menyimpan informasi jabatan organisasi.

Atribut

Keterangan

id

Primary key

name

Nama jabatan

description

Deskripsi jabatan

created_at

Waktu pembuatan

updated_at

Waktu perubahan

4.6 members

Menyimpan biodata anggota.

Atribut

Keterangan

id

Primary key

division_id

Foreign key ke divisions

position_id

Foreign key ke positions

nim

Nomor induk mahasiswa

name

Nama anggota

cohort

Angkatan

email

Email anggota jika diperlukan

phone

Nomor kontak anggota

profile_photo

Lokasi foto profil

biography

Biografi anggota

membership_status

Status keanggotaan

created_at

Waktu pembuatan

updated_at

Waktu perubahan

Ketentuan:

Anggota tidak memiliki akun login ORBIT.

Data anggota dikelola oleh Sekretaris.

Data pribadi hanya dapat diakses melalui kewenangan internal yang sesuai.

Keunikan NIM dan aturan penghapusan data perlu ditentukan pada validasi skema.

4.7 member_publications

Mengatur informasi anggota yang dapat ditampilkan pada public website.

Atribut

Keterangan

id

Primary key

member_id

Foreign key ke members

is_published

Status publikasi

show_name

Izin menampilkan nama

show_photo

Izin menampilkan foto

show_position

Izin menampilkan jabatan

show_cohort

Izin menampilkan angkatan

show_division

Izin menampilkan divisi

consent_at

Waktu persetujuan

updated_at

Waktu perubahan

Ketentuan:

Informasi publik hanya ditampilkan apabila diizinkan dan telah disetujui.

Sistem tidak boleh mengambil seluruh kolom biodata anggota untuk ditampilkan secara langsung ke publik.

Perlu dianalisis apakah persetujuan publikasi cukup direpresentasikan melalui satu status atau perlu mekanisme persetujuan yang lebih terperinci.

4.8 work_programs

Menyimpan program kerja organisasi.

Atribut

Keterangan

id

Primary key

name

Nama program kerja

description

Deskripsi

objectives

Tujuan

person_in_charge

Penanggung jawab

start_date

Tanggal mulai

end_date

Tanggal selesai

target

Target program

status

Status program kerja

created_by

Admin pembuat

created_at

Waktu pembuatan

updated_at

Waktu perubahan

Ketentuan:

Program kerja dapat memiliki beberapa tugas.

Program kerja dapat berkaitan dengan satu atau beberapa kegiatan sesuai hasil analisis kebutuhan.

Status program kerja harus dibedakan dari status tugas.

4.9 tasks

Menyimpan tugas yang menjadi bagian dari program kerja.

Atribut

Keterangan

id

Primary key

work_program_id

Foreign key ke work_programs

name

Nama tugas

description

Deskripsi tugas

due_date

Tenggat waktu

status

Status tugas

created_by

Admin pembuat

created_at

Waktu pembuatan

updated_at

Waktu perubahan

Status tugas yang harus didukung:

Belum Dikerjakan.

Sedang Dikerjakan.

Menunggu Verifikasi.

Selesai.

4.10 task_members

Menghubungkan tugas dengan anggota yang bertanggung jawab.

Atribut

Keterangan

id

Primary key

task_id

Foreign key ke tasks

member_id

Foreign key ke members

assignment_role

Keterangan peran dalam tugas

assigned_at

Waktu penugasan

Ketentuan:

Satu tugas dapat memiliki lebih dari satu anggota penanggung jawab apabila dibutuhkan.

Anggota tidak perlu login untuk menerima atau memperbarui tugas.

Sekretaris mengelola penugasan dan pembaruannya.

4.11 progress_adjustments

Menyimpan riwayat penyesuaian progres program kerja.

Atribut

Keterangan

id

Primary key

work_program_id

Foreign key ke work_programs

automatic_progress

Nilai progres otomatis

adjusted_progress

Nilai progres setelah penyesuaian

reason

Alasan penyesuaian

adjusted_by

Foreign key ke admins

adjusted_at

Waktu penyesuaian

Ketentuan:

Nilai progres otomatis dihitung dari tugas yang selesai.

Penyesuaian manual wajib memiliki alasan.

Setiap penyesuaian harus tersimpan sebagai riwayat.

Nilai otomatis dan nilai hasil penyesuaian tidak boleh saling menimpa tanpa jejak.

Perlu ditentukan bagaimana sistem menyimpan nilai progres terkini apabila tidak ada penyesuaian manual.

4.12 activities

Menyimpan informasi kegiatan organisasi.

Atribut

Keterangan

id

Primary key

work_program_id

Foreign key ke work_programs

name

Nama kegiatan

description

Deskripsi kegiatan

location

Lokasi kegiatan

activity_status

Status kegiatan

created_by

Admin pembuat

created_at

Waktu pembuatan

updated_at

Waktu perubahan

4.13 activity_schedules

Menyimpan jadwal kegiatan.

Atribut

Keterangan

id

Primary key

activity_id

Foreign key ke activities

start_datetime

Waktu mulai

end_datetime

Waktu selesai

schedule_notes

Catatan jadwal

created_at

Waktu pembuatan

updated_at

Waktu perubahan

Ketentuan:

Satu kegiatan dapat memiliki lebih dari satu jadwal apabila memang diperlukan.

Sistem harus dapat menampilkan jadwal secara terstruktur.

4.14 activity_responsibles

Menghubungkan kegiatan dengan anggota penanggung jawab.

Atribut

Keterangan

id

Primary key

activity_id

Foreign key ke activities

member_id

Foreign key ke members

responsibility

Deskripsi tanggung jawab

4.15 lpj_documents

Menyimpan informasi dan arsip dokumen LPJ.

Atribut

Keterangan

id

Primary key

work_program_id

Foreign key ke work_programs jika relevan

activity_id

Foreign key ke activities jika relevan

document_name

Nama dokumen

original_file_name

Nama file asli

file_path

Lokasi file

file_type

Jenis file

file_size

Ukuran file

extraction_status

Status ekstraksi

uploaded_by

Foreign key ke admins

uploaded_at

Waktu unggah

created_at

Waktu pembuatan

updated_at

Waktu perubahan

Ketentuan:

File asli harus tetap diarsipkan.

Dokumen dapat dikaitkan dengan kegiatan atau program kerja yang sesuai.

Aturan keterkaitan dokumen harus mencegah hubungan yang ambigu.

Format yang direncanakan adalah PDF dan Word.

4.16 lpj_extractions

Menyimpan hasil ekstraksi dokumen LPJ.

Atribut

Keterangan

id

Primary key

lpj_document_id

Foreign key ke lpj_documents

extraction_version

Versi atau percobaan ekstraksi

extracted_data

Data hasil ekstraksi terstruktur

verification_status

Status verifikasi

reviewed_by

Admin yang meninjau

reviewed_at

Waktu peninjauan

confirmed_by

Admin yang mengonfirmasi

confirmed_at

Waktu konfirmasi

correction_notes

Catatan koreksi

created_at

Waktu pembuatan

Ketentuan:

Hasil ekstraksi harus dapat dibedakan dari data yang telah dikonfirmasi.

Sistem harus mendukung peninjauan dan koreksi oleh Sekretaris.

Perlu ditentukan apakah data hasil ekstraksi disimpan dalam bentuk JSON, tabel terstruktur, atau kombinasi keduanya.

Riwayat percobaan ekstraksi perlu dipertimbangkan agar hasil sebelumnya tidak hilang tanpa jejak.

4.17 lpj_committee_members

Menyimpan anggota panitia yang tercantum dalam LPJ.

Atribut

Keterangan

id

Primary key

lpj_document_id

Foreign key ke lpj_documents

member_id

Foreign key ke members jika dapat dicocokkan

member_name

Nama yang tercantum dalam LPJ

committee_role

Jabatan atau peran kepanitiaan

Ketentuan:

Nama yang tercantum dalam LPJ tidak selalu dapat dicocokkan secara otomatis dengan data anggota.

Sistem harus dapat menyimpan nama sebagaimana tercantum dalam dokumen meskipun belum berhasil dicocokkan.

4.18 lpj_financial_items

Menyimpan rincian pemasukan dan pengeluaran yang tercantum dalam LPJ.

Atribut

Keterangan

id

Primary key

lpj_document_id

Foreign key ke lpj_documents

item_type

Jenis pemasukan atau pengeluaran

description

Keterangan transaksi

amount

Nominal

transaction_date

Tanggal transaksi jika tersedia

created_at

Waktu pembuatan

Ketentuan:

Data ini merepresentasikan rincian keuangan dari dokumen LPJ.

Data hasil ekstraksi tidak otomatis menjadi transaksi keuangan terverifikasi.

Perlu ditentukan hubungan antara rincian keuangan LPJ dan transaksi keuangan internal untuk mencegah pencatatan ganda.

4.19 financial_categories

Menyimpan kategori transaksi keuangan.

Atribut

Keterangan

id

Primary key

name

Nama kategori

type

Jenis pemasukan atau pengeluaran

description

Deskripsi kategori

created_at

Waktu pembuatan

updated_at

Waktu perubahan

4.20 financial_transactions

Menyimpan transaksi keuangan.

Atribut

Keterangan

id

Primary key

work_program_id

Foreign key ke work_programs jika relevan

activity_id

Foreign key ke activities jika relevan

category_id

Foreign key ke financial_categories

transaction_type

Pemasukan atau pengeluaran

description

Keterangan transaksi

amount

Nominal transaksi

transaction_date

Tanggal transaksi

recorded_by

Admin pencatat

created_at

Waktu pencatatan

updated_at

Waktu perubahan

Ketentuan:

Transaksi pemasukan dan pengeluaran harus dapat dibedakan.

Saldo dihitung dari total pemasukan dikurangi total pengeluaran.

Hubungan transaksi dengan program kerja atau kegiatan harus jelas.

Aturan koreksi atau pembatalan transaksi perlu ditentukan pada tahap validasi.

4.21 financial_attachments

Menyimpan bukti atau lampiran transaksi.

Atribut

Keterangan

id

Primary key

financial_transaction_id

Foreign key ke financial_transactions

file_name

Nama file

file_path

Lokasi file

file_type

Jenis file

uploaded_at

Waktu unggah

4.22 evaluations

Menyimpan evaluasi kegiatan atau program kerja.

Atribut

Keterangan

id

Primary key

work_program_id

Foreign key ke work_programs jika relevan

activity_id

Foreign key ke activities jika relevan

evaluation_content

Isi evaluasi

achievements

Pencapaian

obstacles

Kendala

supporting_factors

Faktor pendukung

solutions

Solusi

recommendations

Rekomendasi

created_by

Admin pembuat

created_at

Waktu pembuatan

updated_at

Waktu perubahan

4.23 reports

Menyimpan informasi laporan organisasi.

Atribut

Keterangan

id

Primary key

title

Judul laporan

report_type

Jenis laporan

description

Deskripsi

period_start

Awal periode

period_end

Akhir periode

file_path

Lokasi dokumen laporan jika tersedia

created_by

Admin pembuat

created_at

Waktu pembuatan

updated_at

Waktu perubahan

4.24 public_contents

Menyimpan konten public website.

Atribut

Keterangan

id

Primary key

title

Judul konten

slug

Identitas URL konten

content_type

Jenis konten

content

Isi konten

image_path

Lokasi gambar jika tersedia

publication_status

Status publikasi

published_at

Waktu publikasi

created_by

Admin pembuat

created_at

Waktu pembuatan

updated_at

Waktu perubahan

4.25 audit_logs

Menyimpan aktivitas penting admin.

Atribut

Keterangan

id

Primary key

admin_id

Foreign key ke admins

action

Jenis tindakan

module

Modul yang terdampak

entity_type

Jenis data yang terdampak

entity_id

ID data yang terdampak

old_values

Data sebelum perubahan jika relevan

new_values

Data setelah perubahan jika relevan

ip_address

Alamat IP jika tersedia

user_agent

Informasi browser/perangkat jika tersedia

created_at

Waktu aktivitas

Ketentuan:

Audit log harus dapat menunjukkan siapa melakukan tindakan apa dan kapan.

Nilai sebelum dan sesudah perubahan disimpan apabila relevan.

Audit log tidak boleh dapat diubah atau dihapus melalui antarmuka normal.

5. Relasi Antarentitas

Relasi berikut merupakan rancangan konseptual awal.

Entitas Utama

Relasi

Entitas Terkait

roles

One-to-Many

admins

divisions

One-to-Many

members

positions

One-to-Many

members

members

One-to-One atau One-to-Many

member_publications

work_programs

One-to-Many

tasks

tasks

One-to-Many

task_members

members

One-to-Many

task_members

work_programs

One-to-Many

progress_adjustments

admins

One-to-Many

progress_adjustments

work_programs

One-to-Many atau sesuai kebutuhan

activities

activities

One-to-Many

activity_schedules

activities

One-to-Many

activity_responsibles

members

One-to-Many

activity_responsibles

work_programs / activities

One-to-Many atau sesuai aturan

lpj_documents

lpj_documents

One-to-Many

lpj_extractions

lpj_documents

One-to-Many

lpj_committee_members

lpj_documents

One-to-Many

lpj_financial_items

financial_categories

One-to-Many

financial_transactions

financial_transactions

One-to-Many

financial_attachments

work_programs / activities

One-to-Many atau sesuai aturan

financial_transactions

work_programs / activities

One-to-Many atau sesuai aturan

evaluations

admins

One-to-Many

audit_logs

AI harus memvalidasi kardinalitas relasi, termasuk kemungkinan relasi many-to-many dan kebutuhan tabel penghubung.

6. Aturan Integritas Data

Rancangan database wajib mempertimbangkan aturan berikut.

6.1 Primary Key

Setiap tabel utama harus memiliki primary key yang konsisten.

6.2 Foreign Key

Setiap relasi harus menggunakan foreign key yang sesuai untuk menjaga integritas referensial.

6.3 Unique Constraint

Pertimbangkan unique constraint untuk:

Email admin.

NIM anggota.

Slug konten publik.

Data lain yang berdasarkan kebutuhan harus unik.

6.4 Check Constraint dan Validasi

Pertimbangkan validasi untuk:

Nilai progres dalam rentang 0–100.

Nominal transaksi tidak negatif.

Tanggal akhir tidak lebih awal daripada tanggal mulai.

Status hanya menggunakan nilai yang diperbolehkan.

Jenis transaksi hanya pemasukan atau pengeluaran.

Validasi harus dilakukan pada lapisan aplikasi dan, apabila sesuai, diperkuat pada database.

6.5 Aturan Penghapusan

AI harus menganalisis penggunaan:

RESTRICT.

CASCADE.

SET NULL.

Penghapusan data tidak boleh menyebabkan hilangnya dokumen, riwayat, atau audit trail yang masih dibutuhkan.

Data yang telah digunakan dalam laporan atau transaksi historis perlu mempertimbangkan mekanisme arsip atau penonaktifan daripada penghapusan permanen.

7. Kebutuhan Indeks

Indeks harus dirancang berdasarkan pola akses dan relasi.

Kandidat kolom yang perlu dianalisis:

Foreign key.

Email admin.

NIM anggota.

Angkatan anggota.

Status program kerja.

Status tugas.

Tenggat tugas.

Tanggal kegiatan.

Tanggal transaksi.

Status ekstraksi LPJ.

Waktu aktivitas audit log.

Jangan membuat indeks secara berlebihan. Setiap indeks harus memiliki alasan berdasarkan kebutuhan pencarian, pengurutan, atau join.

8. Kebutuhan Penyimpanan File

ORBIT akan mengelola beberapa jenis file:

Foto profil anggota.

Logo organisasi.

Gambar konten publik.

Dokumen LPJ.

Lampiran transaksi.

Dokumen laporan.

Ketentuan:

File tidak boleh disimpan sebagai data biner dalam tabel tanpa alasan teknis yang kuat.

Database menyimpan metadata dan lokasi file.

File privat tidak boleh dapat diakses publik hanya karena mengetahui URL atau path.

Dokumen LPJ asli harus tetap dipertahankan.

Validasi tipe file dan ukuran harus diterapkan.

Strategi penyimpanan file perlu ditentukan dalam architecture.md.

9. Kebutuhan Riwayat dan Audit

Database harus mendukung pelacakan perubahan.

Minimal:

Penyesuaian progres memiliki tabel riwayat tersendiri.

Perubahan data penting dicatat dalam audit log.

Hasil ekstraksi LPJ dapat dibedakan dari hasil yang telah dikonfirmasi.

Dokumen asli tetap dipertahankan meskipun hasil ekstraksi diperbaiki.

Data historis yang dibutuhkan untuk laporan tidak boleh hilang akibat perubahan data terbaru.

10. Rancangan ERD

AI wajib membuat ERD berdasarkan struktur yang telah divalidasi.

ERD harus:

Menampilkan seluruh entitas yang benar-benar dibutuhkan.

Menampilkan primary key dan foreign key.

Menampilkan relasi dan kardinalitas.

Memperlihatkan tabel penghubung untuk relasi many-to-many.

Konsisten dengan kebutuhan fungsional dan aturan bisnis.

Tidak memasukkan tabel yang tidak memiliki dasar kebutuhan.

Tidak menghilangkan entitas yang diperlukan untuk memenuhi requirement.

ERD harus dibuat sebagai diagram visual menggunakan notasi yang jelas, bukan hanya dijelaskan melalui paragraf atau daftar relasi.

Format diagram dapat dipilih sesuai tooling proyek, misalnya Mermaid ER Diagram atau format diagram lain yang dapat dipelihara dalam repository.

11. Data Dictionary

AI harus menghasilkan data dictionary final yang mencakup seluruh tabel.

Setiap kolom harus memiliki informasi:

Nama tabel.

Nama kolom.

Tipe data.

Panjang atau presisi.

Primary key / foreign key.

Nullability.

Default value.

Unique constraint jika ada.

Deskripsi fungsi kolom.

Data dictionary harus konsisten dengan ERD dan skema database final.

12. Hal yang Harus Dianalisis dan Diputuskan

Sebelum menetapkan skema final, AI wajib menganalisis:

Apakah pemisahan roles dan admins diperlukan atau dapat disederhanakan?

Apakah satu anggota dapat memiliki lebih dari satu jabatan atau divisi?

Apakah satu program kerja dapat memiliki banyak kegiatan?

Apakah satu kegiatan dapat memiliki beberapa jadwal?

Apakah hubungan LPJ dengan program kerja dan kegiatan sudah tepat?

Apakah data hasil ekstraksi LPJ lebih baik disimpan dalam JSON, tabel terstruktur, atau kombinasi?

Bagaimana membedakan data ekstraksi dan data yang telah diverifikasi?

Bagaimana menghubungkan rincian keuangan LPJ dengan transaksi keuangan agar tidak terjadi duplikasi?

Apakah riwayat progres membutuhkan tabel khusus tambahan?

Apakah audit log perlu menyimpan snapshot perubahan dalam format JSON?

Apakah tabel laporan cukup menyimpan file dan metadata atau membutuhkan detail data laporan tersendiri?

Apakah pengelolaan sesi admin membutuhkan tabel khusus atau dapat menggunakan mekanisme framework?

Bagaimana pengelolaan data lintas periode kepengurusan?

Bagaimana strategi pengarsipan dan penghapusan data?

Apakah seluruh entitas kandidat benar-benar diperlukan?

Setiap rekomendasi harus disertai alasan, dampak terhadap requirement, dan konsekuensi terhadap implementasi.

13. Kriteria Penerimaan Database Design

Rancangan database dapat dinyatakan siap apabila:

Seluruh kebutuhan data dalam requirement.md telah terakomodasi.

Tidak terdapat entitas tanpa fungsi yang jelas.

Tidak terdapat kebutuhan penting yang belum memiliki representasi data.

Primary key dan foreign key telah ditentukan.

Relasi dan kardinalitas telah divalidasi.

Struktur data telah dianalisis dari sisi normalisasi.

Pembagian data publik dan privat telah diperhatikan.

Riwayat penyesuaian progres dapat ditelusuri.

Dokumen LPJ asli dan hasil ekstraksinya dapat dikelola secara terpisah.

Proses verifikasi LPJ didukung oleh struktur data.

Pencatatan transaksi dan rekapitulasi keuangan tidak menghasilkan duplikasi.

Audit log mendukung pelacakan aktivitas admin.

ERD tersedia dalam bentuk diagram visual.

Data dictionary tersedia dan konsisten dengan ERD.

Seluruh keputusan yang belum disepakati telah ditandai secara jelas.

14. Ketentuan untuk AI dan Developer

requirement.md merupakan acuan kebutuhan sistem.

Jangan mengubah kebutuhan bisnis hanya untuk menyesuaikan rancangan database.

Jangan langsung membuat migration sebelum rancangan database disetujui.

Jangan menganggap daftar entitas awal sebagai skema final.

Jangan menambahkan tabel tanpa alasan kebutuhan yang jelas.

Jangan menghilangkan tabel atau relasi tanpa menjelaskan dampaknya.

Jangan membuat ERD yang hanya berupa teks apabila diagram visual diminta.

Pastikan ERD, data dictionary, dan rancangan skema saling konsisten.

Tandai setiap asumsi yang belum dikonfirmasi.

Dokumentasikan perubahan rancangan dan alasan perubahan.

Database design baru dapat dianggap final setelah dianalisis, direvisi bila diperlukan, dan disetujui sebelum implementasi database dimulai.