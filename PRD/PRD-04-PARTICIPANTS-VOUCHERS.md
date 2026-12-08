# PRD-04 — PESERTA, VOUCHER & IMPORT EXCEL

## Tujuan
Mengelola peserta per kegiatan dan kode voucher, termasuk migrasi data workbook lama.

## Entitas
- `participants`: activity_id, full_name, nik, phone, email, organization_id atau organization_name_snapshot, address, bank_account_id opsional, status, notes.
- `vouchers`: activity_id, voucher_code, class_code, participant_id nullable, status, imported_batch_id nullable.
- `import_batches`: source_filename, module_type, uploaded_by, status, total_rows, valid_rows, error_rows, created_at, committed_at.
- `import_row_errors`: batch_id, row_number, field_name, error_message, raw_data_json.

## Kebutuhan Fungsional
- Input peserta manual pada kegiatan tertentu.
- Import peserta/voucher dari XLSX/CSV menggunakan PhpSpreadsheet untuk XLSX jika dependency disetujui/tersedia; CSV fallback dapat disediakan.
- Alur import: upload → pilih sheet → mapping kolom → preview → validasi → tampilkan error/peringatan → konfirmasi → simpan.
- Template mapping dapat disimpan per jenis sheet.
- Mendukung format sheet voucher yang memuat Kode Kelas, kode Voucher, Nama Siswa/Peserta, NIK, rekening, bank, organisasi, alamat, jumlah peserta, tanggal, PIC, instruktur, dan telepon.
- Baris lanjutan/sel kosong akibat merge harus ditangani melalui aturan mapping yang dapat dikonfirmasi admin; jangan otomatis mengisi nilai dari baris atas tanpa preview dan aturan yang eksplisit.
- Generate kode voucher unik; panjang/karakter dapat dikonfigurasi. Jangan menimpa voucher yang telah ada.
- Voucher dapat belum terhubung peserta; status tersedia/terpakai/dibatalkan.
- Export daftar peserta dan voucher ke Excel/CSV.
- Pencarian nama, NIK, voucher; filter status dan organisasi.

## Aturan Validasi
- Voucher unik.
- Peserta harus terkait kegiatan.
- NIK dan rekening disimpan string.
- Data wajib dan opsional mengikuti template yang dipilih.
- Duplikasi peserta tidak boleh diputuskan hanya berdasarkan nama; gunakan NIK jika tersedia dan minta konfirmasi bila ambigu.
- Import gagal sebagian: baris valid dapat disimpan hanya jika admin memilih mode partial import; default adalah tidak commit sampai error kritis diperbaiki.

## Task AI Agent
Buat CRUD peserta, generator voucher, import wizard, staging/preview, validasi duplikasi, export, template contoh, dan dokumentasi format import.

## Acceptance Criteria
- Peserta dapat ditambah manual dan dihubungkan ke kegiatan.
- Kode voucher dapat digenerate dan tidak duplikat.
- Import menampilkan preview serta laporan kesalahan per baris.
- Tidak ada data yang tersimpan sebelum konfirmasi.
- Import data dengan nomor rekening berawalan nol tetap utuh.
- Export menghasilkan data yang dapat dibuka di Excel.
