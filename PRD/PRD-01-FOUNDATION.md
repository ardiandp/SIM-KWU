# PRD-01 — FOUNDATION & AUTHENTICATION

## Tujuan
Membangun fondasi PHP Native + MySQL yang aman dan dapat digunakan seluruh modul berikutnya.

## Prasyarat
- PHP 8.x dan MySQL tersedia.
- AdminLTE 4 boleh digunakan jika file aset telah disediakan di proyek. Jika belum tersedia, buat layout Bootstrap 5 minimal tanpa mengunduh/mengganti tema secara otomatis.

## Ruang Lingkup
1. Struktur direktori modular.
2. Konfigurasi database PDO.
3. Login, logout, session, dan proteksi halaman.
4. Pengguna dan role dasar.
5. Layout header/sidebar/footer reusable.
6. Dashboard placeholder.
7. SQL schema awal dan seed akun awal.

## Struktur Direktori Minimal
```text
/config/database.php
/config/app.php
/includes/auth.php
/includes/permissions.php
/includes/csrf.php
/includes/functions.php
/includes/header.php
/includes/sidebar.php
/includes/footer.php
/modules/dashboard/index.php
/modules/users/
/database/schema.sql
/database/seed.sql
/assets/
index.php
login.php
logout.php
```

## Kebutuhan Fungsional
- Sistem dapat terhubung ke MySQL melalui PDO dengan exception mode dan charset utf8mb4.
- Kredensial database tidak ditulis di file publik/repository; sediakan `.env.example` atau konfigurasi lokal yang dikecualikan dari Git. Jika tanpa library dotenv, baca environment variable atau file konfigurasi lokal di luar webroot.
- Login menggunakan username/email dan password hash.
- Setelah login, session ID diregenerasi.
- Halaman modul memeriksa autentikasi dan permission pada server.
- Logout menghapus session dan cookie secara aman.
- Role awal: super_admin, admin_operasional, admin_keuangan, viewer.
- Dashboard menampilkan placeholder statistik sampai fase data tersedia.
- Tampilkan pesan error yang ramah; detail exception hanya dicatat ke log server.

## Database Minimal
`users(id, name, username, email, password_hash, role_id, is_active, last_login_at, created_at, updated_at)`
`roles(id, name, slug, created_at)`
`permissions(id, name, slug)`
`role_permissions(role_id, permission_id)`
`audit_logs(id, user_id, action, entity_type, entity_id, old_values_json, new_values_json, ip_address, created_at)`
Gunakan foreign key dan unique index pada username/email/slug yang relevan.

## Keamanan Wajib
PDO prepared statements; CSRF untuk POST/PUT/DELETE; output escaping; password_hash/password_verify; validasi server-side; pembatasan percobaan login sederhana; session cookie HttpOnly, SameSite dan Secure saat HTTPS; larangan menyimpan password plaintext.

## Task AI Agent
1. Periksa isi proyek dan aset AdminLTE 4 yang sudah ada; jangan menimpa aset.
2. Buat struktur direktori dan konfigurasi.
3. Buat schema dan seed role/akun admin awal dengan instruksi mengganti password.
4. Implementasikan auth, middleware/helper permission, CSRF, dan layout.
5. Buat dashboard placeholder.
6. Tambahkan README setup lokal.
7. Uji login valid/invalid, logout, akses tanpa login, akses role tidak berwenang, CSRF invalid, dan koneksi database gagal.

## Acceptance Criteria
- Instalasi lokal mengikuti README berhasil.
- Login/logout berjalan dan session terlindungi.
- Endpoint terlindungi tidak dapat diakses tanpa login.
- Permission diverifikasi di server.
- Tidak ada kredensial rahasia atau password plaintext di repository.
- Layout konsisten dan aset AdminLTE 4 existing tetap utuh.
- Seluruh tes dasar lulus.

## Di Luar Fase
CRUD master data, program/kegiatan, peserta, honorarium, import Excel produksi, dan laporan.
