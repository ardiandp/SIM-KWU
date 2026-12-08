# CHANGELOG

## 1.0 — Baseline PRD
- Menetapkan ruang lingkup SIM-KWU dan keputusan bisnis.
- Menambahkan PRD per fase 01–06.
- Menambahkan aturan AI Agent, implementation plan, dan progress tracker.

## 1.1 — Fase 1 Foundation
- Menambahkan struktur PHP Native 8 dan konfigurasi database PDO.
- Menambahkan schema MySQL, role, permission, audit log, dan seed awal.
- Mengimplementasikan login, logout, session aman, CSRF, permission server-side, dan pembatasan percobaan login.
- Menambahkan layout AdminLTE 4 existing, dashboard placeholder, dan pengelolaan pengguna dasar.
- Menambahkan README setup, script aktivasi admin, smoke test, dan prosedur backup.

## 1.2 — Fase 2 Master Data
- Menambahkan migration dan tabel program, organisasi, lokasi, person, bank, rekening person, dan tarif honorarium.
- Menambahkan CRUD master dengan pencarian, pagination, filter status, validasi, soft deactivate, dan audit log.
- Menambahkan dukungan NIK/NPWP/rekening sebagai string serta satu rekening utama per person.
- Membatasi master bank, tarif, dan rekening person dengan permission server-side.
- Menambahkan seed data sintetis dan smoke test tabel master.

## 1.3 — Fase 3 Program and Activity
- Menambahkan tabel kegiatan, PIC, panitia, dan instruktur beserta foreign key.
- Menambahkan CRUD kegiatan, filter tanggal/program/tahap/organisasi/lokasi/status, dan detail bertab.
- Menambahkan perubahan status dengan audit log.
- Menambahkan penugasan banyak person dan peringatan bentrok jadwal yang dapat dikonfirmasi admin.
- Menambahkan placeholder Peserta dan Dokumen serta seed kegiatan sintetis.

## 1.4 — Fase 4 Participants and Vouchers
- Menambahkan tabel peserta, voucher, import batch, staging, error baris, dan template mapping.
- Menambahkan CRUD peserta, pencarian, filter, audit log, dan soft status.
- Menambahkan generator voucher unik, penugasan peserta, pembatalan voucher, dan export CSV.
- Menambahkan wizard import CSV dengan staging, mapping, preview, validasi, partial import, dan konfirmasi commit.
- Menambahkan template CSV dan perlindungan leading-zero untuk NIK/rekening sebagai teks.
