# SIM-KWU

Sistem Informasi Manajemen Pelatihan Kewirausahaan.

## Fase Aktif

Fase 1 - Foundation. Fungsi CRUD master data, program, peserta, honorarium, dan laporan belum termasuk.

## Persyaratan

- PHP 8.x
- MySQL 8.x
- Web server Apache atau PHP built-in server
- Tidak diperlukan Composer atau framework tambahan
- Layout menggunakan aset AdminLTE 4 yang sudah tersedia di `assets/adminlte4/dist/`

## Setup Lokal

1. Salin `config/local.php.example` menjadi `config/local.php`, lalu sesuaikan kredensial database.
2. Sebagai alternatif, set environment variable `SIMKWU_DB_HOST`, `SIMKWU_DB_PORT`, `SIMKWU_DB_NAME`, `SIMKWU_DB_USER`, dan `SIMKWU_DB_PASS`.
3. Jalankan schema dan seed:

```powershell
mysql -u root -p < database/schema.sql
mysql -u root -p < database/seed.sql
```
Untuk Fase 2, jalankan migration dan seed dummy sintetis:

```powershell
mysql -u root -p < database/migrations/002_master_data.sql
mysql -u root -p < database/seed_master_data.sql
```

Untuk Fase 3, jalankan migration dan seed kegiatan sintetis:

```powershell
mysql -u root -p < database/migrations/003_activities.sql
mysql -u root -p < database/seed_activities.sql
```

Untuk Fase 4, jalankan migration dan seed peserta/voucher sintetis:

```powershell
mysql -u root -p < database/migrations/004_participants_vouchers.sql
mysql -u root -p < database/seed_participants_vouchers.sql
```

Fase 4 mendukung input peserta, generator voucher, staging/preview/konfirmasi CSV, export CSV, serta template CSV contoh.
Untuk XLSX, gunakan file CSV dahulu; format XLSX memerlukan PhpSpreadsheet dan persetujuan dependency terpisah.

Untuk Fase 5, jalankan migration dan seed honorarium sintetis:

```powershell
mysql -u root -p < database/migrations/005_honorarium.sql
mysql -u root -p < database/seed_honorarium.sql
```

Fase 5 mendukung generate honorarium dari penugasan kegiatan, basis perhitungan fleksibel (`per_jp`, `per_day`, `per_activity`, `manual`), verifikasi manual PPh 21, penyesuaian nilai beralasan dengan audit trail, tracking status pengajuan, rekap, export CSV, serta pengujian di `php tests/honorarium_test.php`.

Untuk Fase 6, jalankan migration dan seed dokumen/sertifikat sintetis:

```powershell
mysql -u root -p < database/migrations/006_documents_reports.sql
mysql -u root -p < database/seed_documents_reports.sql
```

Fase 6 menyediakan manajemen tautan dokumen & sertifikat kegiatan, 7 laporan operasional/keuangan beserta export CSV, import historis & rekonsiliasi workbook (`modules/reports/historical_import.php`), serta uji end-to-end di `php tests/e2e_test.php`.

Restore backup dapat diuji dengan:

```powershell
mysql -u root -p sim_kwu < database_backup.sql
```

4. Aktifkan akun admin awal:

```powershell
php scripts/create_admin.php
```

Script meminta password baru secara interaktif dan tidak menyimpan password plaintext.

5. Jalankan aplikasi:

```powershell
php -S 127.0.0.1:8080
```

Buka `http://127.0.0.1:8080/login.php`. Untuk Laragon, pastikan dokument root menunjuk ke folder proyek dan `SIMKWU_APP_URL` disesuaikan bila URL bukan `/SIM-KWU-PRD`.

## Keamanan

- Password menggunakan `password_hash()` dan `password_verify()`.
- Seluruh form POST wajib menyertakan CSRF token.
- Endpoint pengguna memeriksa permission dan login pada server.
- Session memakai cookie HttpOnly, SameSite=Lax, timeout 2 jam, dan session ID diregenerasi saat login.
- Login dibatasi 5 percobaan selama 15 menit per session.
- Kredensial lokal disimpan di `config/local.php` atau environment variable dan dikecualikan dari Git.
- Detail exception dicatat ke `logs/app.log`; pengguna hanya melihat pesan ramah.

## Uji Dasar

1. Jalankan `php tests/smoke_test.php`.
2. Akses `/index.php` sebelum login: harus dialihkan ke `/login.php`.
3. Login salah: harus menolak.
4. Login admin valid: harus masuk ke dashboard.
5. Akses halaman pengguna dengan role viewer: harus HTTP 403.
6. Logout: harus mengakhiri session dan mengarahkan ke login.
7. POST pengguna tanpa CSRF: harus ditolak.
8. Matikan/ubah kredensial database: aplikasi harus menampilkan pesan ramah dan mencatat detail exception.

## Backup

Sebelum gate fase berikutnya, buat backup:

```powershell
mysqldump -u root -p sim_kwu > database_backup.sql
```
