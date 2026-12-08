# PRD-00 — MASTER REQUIREMENTS SIM-KWU

**Nama:** Sistem Informasi Manajemen Pelatihan Kewirausahaan (SIM-KWU)  
**Versi:** 1.0 — baseline awal  
**Status:** Disepakati untuk pengembangan bertahap

## 1. Latar Belakang
Pengelolaan program, kelas/kegiatan, jadwal, PIC, peserta, voucher, panitia, instruktur, honorarium, sertifikat, dan laporan saat ini tersebar pada workbook Excel. Aplikasi menjadi sumber data terpusat dan tetap mendukung import data historis serta export laporan.

## 2. Tujuan
1. Memusatkan data operasional pelatihan dalam MySQL.
2. Menghubungkan seluruh data transaksi dengan kegiatan/kelas.
3. Mengurangi input berulang dan kesalahan rekap.
4. Mengotomatisasi perhitungan honorarium yang dapat dikoreksi admin dengan jejak perubahan.
5. Memudahkan monitoring status administrasi dan pengajuan honorarium.
6. Mempertahankan kompatibilitas proses kerja melalui import/export Excel.

## 3. Keputusan Produk
- Satu program memiliki banyak kelas/kegiatan.
- Peserta dimasukkan admin melalui form atau import Excel; tidak ada pendaftaran mandiri pada versi awal.
- Satu orang dapat ditugaskan pada banyak kegiatan dan dapat memiliki peran berbeda.
- Honorarium dihitung otomatis berdasarkan parameter tarif/JP/jumlah yang berlaku, tetapi admin berwenang melakukan penyesuaian dengan alasan dan audit trail.
- Pengajuan honorarium hanya dicatat dan dilacak; aplikasi tidak melakukan transfer bank atau integrasi pembayaran.
- Data lama diimpor dan data baru dimasukkan melalui aplikasi.
- Teknologi: PHP Native 8.x, MySQL, PDO, HTML/CSS/JavaScript, Bootstrap 5, AdminLTE 4 jika aset template telah tersedia.

## 4. Ruang Lingkup Modul
1. Autentikasi, pengguna, role, dan dashboard.
2. Master program, organisasi, lokasi, orang/personel, bank, dan tarif honorarium.
3. Program, kegiatan/kelas, jadwal, PIC, panitia, dan instruktur.
4. Peserta dan voucher.
5. Honorarium panitia/instruktur dan tracking status pengajuan.
6. Link sertifikat dan dokumen kegiatan.
7. Import/export dan laporan.

## 5. Aktor dan Hak Akses
- **Super Admin:** seluruh fitur, konfigurasi, pengguna, master, transaksi, dan laporan.
- **Admin Operasional:** program/kegiatan, jadwal, personel, peserta, voucher, sertifikat, dan dokumen.
- **Admin Keuangan:** tarif, transaksi honorarium, penyesuaian, status pengajuan, dan laporan keuangan.
- **Viewer/Pimpinan:** hanya melihat dashboard dan laporan yang diizinkan.
Akses data sensitif (NIK, NPWP, rekening) dibatasi berdasarkan role. Hak akses harus diperiksa di sisi server pada setiap endpoint, bukan hanya menyembunyikan menu.

## 6. Konsep Data Inti
- **Program:** kategori/jenis program pelatihan.
- **Kegiatan:** satu penyelenggaraan kelas di bawah program; mempunyai kode, tahap, MAK, JP, tanggal, lokasi, organisasi/mitra, target peserta, PIC, dan status.
- **Person:** identitas unik seseorang; dapat memiliki banyak penugasan.
- **Penugasan:** relasi person dengan kegiatan dan peran (PIC, panitia, instruktur).
- **Peserta:** peserta yang terdaftar pada kegiatan.
- **Voucher:** kode unik yang diterbitkan untuk kegiatan dan dapat dihubungkan dengan peserta.
- **Honorarium:** transaksi per orang/peran/per kegiatan dengan snapshot tarif dan perhitungan.
- **Dokumen:** URL sertifikat, laporan, data peserta, dan dokumentasi terkait kegiatan.

## 7. Aturan Bisnis Global
1. Setiap kegiatan wajib terkait dengan satu program.
2. Kode kegiatan unik. Kode voucher unik secara global atau minimal unik per kegiatan; implementasi awal gunakan unik global untuk mencegah duplikasi.
3. Satu person dapat memiliki banyak penugasan lintas kegiatan.
4. Data rekening, NIK, NPWP, dan telepon disimpan sebagai string; jangan dikonversi menjadi integer/float.
5. Tanggal disimpan sebagai DATE; rentang tanggal di Excel harus dipetakan ke tanggal mulai dan tanggal selesai saat dapat dipastikan. Nilai ambigu harus ditandai untuk pemeriksaan, bukan ditebak.
6. Nilai honorarium dihitung dari parameter tarif dan JP sesuai kebijakan yang dikonfigurasi. Jangan hardcode tarif atau tarif pajak.
7. Setiap perubahan manual pada nilai honorarium wajib menyimpan nilai awal, nilai baru, pengguna, waktu, dan alasan.
8. Perhitungan pajak hanya mengikuti parameter/rumus resmi yang ditetapkan pemilik proses. Jika belum ditetapkan, sistem menyimpan input/hasil pajak yang diverifikasi admin dan tidak mengklaim sebagai kalkulator pajak final.
9. Import Excel harus menyediakan pemetaan kolom, preview, validasi, ringkasan error, dan konfirmasi sebelum commit.
10. Import tidak boleh menimpa data master/transaksi secara diam-diam. Sediakan mode tambah saja dan mode pembaruan dengan aturan pencocokan yang eksplisit.
11. Penghapusan transaksi yang telah dipakai/terkait data lain sebaiknya menggunakan status nonaktif/arsip, bukan hard delete.
12. Perubahan status pengajuan dicatat dalam riwayat.

## 8. Status yang Disarankan
**Kegiatan:** Draft → Terjadwal → Berlangsung → Selesai → Administrasi Selesai; status Dibatalkan dapat digunakan dengan alasan.

**Honorarium:** Draft → Diperiksa → Proses Pengajuan → Sudah Diajukan → Selesai; status Ditolak/Dikembalikan dapat ditambahkan bila proses nyata memerlukannya. Status harus dapat dikonfigurasi atau disepakati sebelum fase 05.

## 9. Kebutuhan Non-Fungsional
- PHP Native terstruktur per modul; gunakan PDO prepared statements.
- Password menggunakan `password_hash()` dan `password_verify()`.
- CSRF token untuk seluruh form mutasi.
- Validasi server-side; escaping output untuk mencegah XSS.
- Session security: regenerate ID setelah login, timeout, logout yang benar.
- Upload dibatasi tipe/ukuran dan disimpan di lokasi non-executable; tahap awal lebih mengutamakan URL dokumen eksternal.
- Database memakai foreign key, index, transaksi SQL untuk operasi multi-tabel.
- Semua waktu mengikuti zona Asia/Jakarta; simpan konsisten dan tampilkan format Indonesia.
- Audit log untuk perubahan data penting.
- Backup database dan prosedur restore didokumentasikan.

## 10. Batasan Versi Awal
Tidak termasuk: portal peserta, aplikasi mobile, pembayaran online, transfer bank, integrasi WhatsApp, tanda tangan elektronik, LMS, absensi pembelajaran, dan workflow approval bertingkat.

## 11. Definisi Selesai Global
Fitur dianggap selesai jika alur utama berfungsi, validasi dan otorisasi server-side berjalan, tidak ada error kritis, skenario uji fase lulus, dokumentasi diperbarui, dan perubahan di-commit ke Git dengan pesan yang deskriptif.

## 12. Sumber Data dan Catatan Migrasi
Workbook yang menjadi acuan: Jadwal dan PIC KWU BBPKK Bekasi Desember 2026, Data Panitia Kewirausahaan, dan Data Instruktur Kewirausahaan. Workbook jadwal memuat rekap kegiatan, link sertifikat, sheet jadwal harian, dan beberapa sheet kode voucher. Workbook panitia memuat program, organisasi, nama, NIK, NPWP, rekening, bank, JP, tanggal, jumlah, harga satuan, jumlah, dan PPh 21. Workbook instruktur memuat PIC BPKK/BBPKK, lokasi, organisasi, instruktur, JP, tanggal mulai/selesai, identitas, rekening, tarif, jumlah, PPh 21, jumlah diterima, serta status pengajuan.

Format Excel tidak selalu konsisten: terdapat sel gabungan/kosong, baris lanjutan, variasi header, dan angka identitas/rekening yang mungkin tersimpan sebagai numerik. Karena itu migrasi wajib melalui staging/preview dan rekonsiliasi manual; jangan menganggap setiap baris kosong sebagai data kosong final atau menggabungkan baris otomatis tanpa aturan.

## 13. Prinsip Kerja AI Agent
Baca `AGENTS.md`, `IMPLEMENTATION_PLAN.md`, dan PRD fase aktif sebelum mengubah kode. Kerjakan hanya fase yang diminta. Jangan mengganti template AdminLTE 4 yang telah disediakan. Jangan menambahkan framework/backend dependency tanpa persetujuan. Setelah setiap task: jalankan tes, perbarui `PROGRESS.md`, dan buat commit Git. Jika menemukan keputusan bisnis yang belum jelas, catat sebagai `OPEN QUESTION` dan jangan menebak.
