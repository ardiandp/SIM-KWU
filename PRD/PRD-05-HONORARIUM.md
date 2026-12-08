# PRD-05 — HONORARIUM & TRACKING PENGAJUAN

## Tujuan
Menghitung honorarium panitia dan instruktur secara otomatis, menyediakan penyesuaian manual yang diaudit, serta melacak status pengajuan.

## Sumber Kebutuhan Workbook
Data panitia memuat program, organisasi, nama, NIK, NPWP, rekening, bank, JP, tanggal, jumlah panitia, harga satuan, jumlah, dan PPh 21. Data instruktur memuat PIC BPKK/BBPKK, lokasi, organisasi, nama instruktur, JP, tanggal mulai/selesai, identitas, rekening, jumlah instruktur, harga satuan, jumlah, PPh 21, jumlah diterima, status pengajuan, dan catatan tambahan.

## Entitas
- `honorarium_rates` (perluasan dari Fase 2): tambah `calculation_basis` (`per_jp`, `per_day`, `per_activity`).
- `honorarium_transactions`: activity_id, person_id, role_type, source_assignment_type, source_assignment_id, rate_id, days, jp, quantity, unit_rate, gross_amount, tax_amount, tax_verified_manual, tax_notes, net_amount, calculation_method (`per_jp`, `per_day`, `per_activity`, `manual`), status, submitted_reference, notes, is_archived, created_by.
- `honorarium_adjustments`: transaction_id, field_name, old_value, new_value, reason, adjusted_by, adjusted_at.
- `honorarium_status_histories`: transaction_id, old_status, new_status, reference_no, notes, changed_by, changed_at.

## Keputusan Bisnis Disepakati
1. **Basis perhitungan tarif:** Fleksibel per tarif/konfigurasi (`per_jp`: `jp × unit_rate × quantity`, `per_day`: `days × unit_rate × quantity`, `per_activity`: `unit_rate × quantity`, dan `manual`).
2. **Arti kuantitas (`quantity`):** Pengali transaksi per orang (default `1` per penugasan orang, dapat diubah).
3. **Kebijakan PPh 21:** Belum ditetapkan — input & verifikasi manual oleh Admin Keuangan (tanpa persentase hardcode), disertai status verifikasi manual dan catatan pajak.
4. **Status pengajuan & referensi:** `Draft`, `Diperiksa`, `Proses Pengajuan`, `Sudah Diajukan`, `Selesai`, `Ditolak/Dikembalikan` + `submitted_reference` (mis. nomor SIKU/SPM) dan riwayat perubahan status.

## Aturan Perhitungan
- Rumus dasar bruto yang diusulkan: JP × tarif per JP × jumlah orang, hanya jika tarif memang didefinisikan per JP. Jika tarif pada kebijakan merupakan tarif per kegiatan atau skema lain, rumus harus disesuaikan.
- Tarif diambil dari master tarif berdasarkan peran/program/periode; transaksi menyimpan snapshot tarif saat dihitung.
- PPh 21 tidak boleh di-hardcode sebagai persentase tunggal. Parameter dan metode harus dikonfirmasi pemilik proses/keuangan sesuai ketentuan yang berlaku.
- Jika kebijakan pajak belum ditetapkan, nilai pajak dapat dimasukkan/diubah oleh role keuangan dan diberi label verifikasi manual.
- Net = bruto − pajak/potongan yang dicatat. Validasi agar hasil tidak negatif kecuali ada alasan khusus yang disetujui.
- Admin dapat mengubah JP, kuantitas, tarif, bruto, pajak atau net sesuai permission; setiap perubahan wajib disertai alasan dan audit trail.
- Perubahan master tarif tidak mengubah transaksi historis yang telah dibuat.

## Tracking Status
Status awal yang disarankan: Draft, Diperiksa, Proses Pengajuan, Sudah Diajukan, Selesai. Catatan/referensi pengajuan (misalnya nomor SIKU/SPM) dapat disimpan. Status pembayaran hanya dicatat manual; tidak ada integrasi bank.

## Kebutuhan Fungsional
- Generate transaksi honorarium dari penugasan panitia/instruktur.
- Daftar honorarium per kegiatan, person, peran, periode, dan status.
- Edit/penyesuaian dengan alasan.
- Riwayat status dan perubahan nilai.
- Rekap bruto, pajak, dan net per kegiatan/periode/peran.
- Export Excel.
- Pembatasan akses data sensitif dan finansial.

## Task AI Agent
Implementasikan kalkulasi berdasarkan konfigurasi, snapshot tarif, penyesuaian terkontrol, tracking status, audit log, rekap dan export. Buat test unit/functional untuk rumus dan pembulatan.

## Acceptance Criteria
- Perhitungan otomatis sesuai konfigurasi tarif yang telah disetujui.
- Admin keuangan dapat melakukan penyesuaian dengan alasan.
- Riwayat nilai/status dapat dilihat dan tidak dapat diubah oleh viewer.
- Transaksi lama tidak berubah ketika tarif master diperbarui.
- Pajak tidak memakai asumsi hardcode yang belum disahkan.
- Export merekonsiliasi dengan total pada layar.

## OPEN QUESTIONS sebelum implementasi final
1. Apakah tarif panitia/instruktur dihitung per JP, per hari, per kegiatan, atau kombinasi?
2. Apakah jumlah panitia/instruktur pada baris merupakan jumlah orang atau pengali transaksi per orang?
3. Formula/parameter PPh 21 apa yang secara resmi digunakan untuk setiap kategori?
4. Status final dan bukti/referensi apa yang harus dicatat setelah pengajuan?
