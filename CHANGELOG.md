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

## 1.5 — Fase 5 Honorarium
- Menambahkan kolom `calculation_basis` pada `honorarium_rates` serta tabel `honorarium_transactions`, `honorarium_adjustments`, dan `honorarium_status_histories`.
- Menambahkan permission `honorarium.view` untuk Viewer/Pimpinan dan `honorarium.manage` untuk Admin Keuangan/Super Admin serta masking data identitas/rekening sensitif.
- Mengimplementasikan generator transaksi honorarium dari penugasan panitia dan instruktur kegiatan dengan snapshot tarif yang tidak berubah saat master tarif diperbarui.
- Mengimplementasikan perhitungan bruto fleksibel (`per_jp`, `per_day`, `per_activity`, `manual`), input/verifikasi manual PPh 21 tanpa hardcode, dan penyesuaian nilai dengan alasan wajib serta audit trail.
- Mengimplementasikan tracking status pengajuan (`Draft`, `Diperiksa`, `Proses Pengajuan`, `Sudah Diajukan`, `Selesai`, `Ditolak/Dikembalikan`) beserta nomor referensi, rekap layar, export CSV yang merekonsiliasi dengan total layar, serta unit/functional test (`tests/honorarium_test.php`).

## 1.6 — Fase 6 Documents, Reports & Final QA
- Menambahkan tabel `activity_documents`, `activity_certificates`, `historical_import_batches`, dan `historical_import_rows` beserta permission `documents.view` dan `documents.manage`.
- Mengimplementasikan modul tautan dokumen & sertifikat (`modules/documents/index.php`) dengan validasi skema URL `http`/`https`, link aman `rel="noopener noreferrer"`, serta integrasi tab Dokumen pada detail kegiatan.
- Mengimplementasikan helper laporan bersama (`includes/reports.php`), halaman laporan (`modules/reports/index.php`), dan export CSV (`modules/reports/export.php`) untuk 7 jenis laporan dengan filter konsisten, pembatasan laporan keuangan, dan masking NIK tanpa `people.sensitive.view`.
- Mengimplementasikan modul import historis & rekonsiliasi workbook (`includes/historical_import.php`, `modules/reports/historical_import.php`) untuk rekap kegiatan, link sertifikat, data panitia, data instruktur, dan voucher dengan deteksi kehilangan leading zero/presisi numerik Excel.
- Memperbarui dashboard (`index.php`), sidebar navigasi (`includes/sidebar.php`), serta menambahkan end-to-end & regression test (`tests/e2e_test.php`).
