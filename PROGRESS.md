# PROGRESS SIM-KWU

## Status saat ini
- [x] Baseline kebutuhan dan keputusan bisnis disepakati.
- [x] Struktur PRD master dan fase disusun.
- [x] Fase 1 — Foundation.
- [x] Fase 2 — Master Data.
- [x] Fase 3 — Program & Activity.
- [x] Fase 4 — Participants & Vouchers.
- [x] Fase 5 — Honorarium.
- [x] Fase 6 — Documents & Reports.

## Catatan terbuka
- Konfirmasi aturan tarif panitia/instruktur dan basis perhitungan: **Disepakati** (fleksibel per tarif/konfigurasi: `per_jp`, `per_day`, `per_activity`, `manual`; `quantity` sebagai pengali transaksi per orang).
- Konfirmasi formula/parameter PPh 21: **Disepakati sementara** (belum ditetapkan rumus tetap; menggunakan input & verifikasi manual Admin Keuangan tanpa persentase hardcode).
- Konfirmasi status final pengajuan honorarium dan data referensi pengajuan: **Disepakati** (`Draft`, `Diperiksa`, `Proses Pengajuan`, `Sudah Diajukan`, `Selesai`, `Ditolak/Dikembalikan` + nomor referensi SIKU/SPM).
- Konfirmasi apakah satu kegiatan dapat mempunyai beberapa organisasi/kelompok peserta dan beberapa lokasi/jadwal sesi.
- Konfirmasi aturan pengisian data turunan dari merged cells saat import (ditangani via preview staging & konfirmasi manual tanpa menebak otomatis).

Perbarui file ini setelah setiap task dan commit.
