# AGENTS.md — Aturan AI Agent SIM-KWU

1. Baca `PRD/PRD-00-MASTER.md`, PRD fase aktif, `IMPLEMENTATION_PLAN.md`, dan `PROGRESS.md` sebelum coding.
2. Kerjakan hanya fase/task yang diminta. Jangan implementasikan fase berikutnya tanpa instruksi.
3. PHP Native 8.x + MySQL + PDO. Jangan menambahkan Laravel, framework backend, ORM, atau dependency besar tanpa persetujuan.
4. Gunakan AdminLTE 4 yang sudah tersedia bila ditemukan. Jangan menghapus, mengganti, atau menimpa aset tema. Bila belum tersedia, gunakan layout Bootstrap 5 sederhana dan dokumentasikan.
5. Gunakan prepared statements, CSRF, output escaping, validasi server-side, permission server-side, password hashing, dan session aman.
6. Jangan hardcode tarif honorarium atau rumus PPh 21 yang belum dikonfirmasi. Catat pertanyaan terbuka.
7. Data NIK, NPWP, rekening, telepon, kode voucher diperlakukan sebagai string.
8. Import Excel wajib melalui preview, validasi, staging, dan konfirmasi. Jangan melakukan import destruktif.
9. Gunakan transaksi database untuk operasi multi-tabel dan foreign key/index yang sesuai.
10. Buat data dummy sintetis; jangan menyalin data pribadi dari workbook ke seed/demo.
11. Setelah setiap task, jalankan tes, perbarui PROGRESS.md dan CHANGELOG.md, lalu commit Git dengan pesan deskriptif.
12. Jika spesifikasi ambigu, jangan menebak. Tulis `OPEN QUESTION` dan minta keputusan.
13. Jangan mengubah format database/fitur lintas fase tanpa memperbarui PRD dan migration.
