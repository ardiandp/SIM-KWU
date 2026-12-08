# PRD-06 — DOKUMEN, SERTIFIKAT, LAPORAN & FINAL TESTING

## Tujuan
Mengelola tautan dokumen per kegiatan dan menyediakan laporan yang menggantikan rekap manual Excel.

## Entitas
- `activity_documents`: activity_id, document_type, title, url, description, uploaded_by, created_at.
- `activity_certificates`: activity_id, organization_id opsional, certificate_url, certificate_date, notes. Jika satu kegiatan memiliki beberapa tautan/kelompok sertifikat, gunakan beberapa record.

## Kebutuhan Fungsional Dokumen
- Simpan link sertifikat, link laporan, link data peserta, link dokumentasi foto, dan dokumen lain.
- Mendukung URL eksternal (misalnya Google Drive atau sistem sertifikat eksternal).
- Validasi format URL dan tampilkan tautan sebagai link aman dengan `rel="noopener noreferrer"`.
- Data link sertifikat yang berasal dari sheet terpisah harus dapat dihubungkan ke kegiatan melalui proses pemetaan/rekonsiliasi.

## Laporan
1. Rekap program dan kegiatan berdasarkan periode/tahap/status.
2. Rekap jadwal kegiatan dan lokasi.
3. Rekap peserta per kegiatan/organisasi.
4. Rekap voucher tersedia/terpakai.
5. Rekap PIC, panitia, instruktur per kegiatan.
6. Rekap honorarium bruto, PPh 21, net, dan status pengajuan.
7. Rekap kelengkapan dokumen/sertifikat.
8. Export Excel/CSV dengan filter yang sama dengan layar.

## Migrasi dan Rekonsiliasi
- Sediakan import terpisah untuk rekap kegiatan, link sertifikat, data panitia, data instruktur, dan sheet voucher.
- Setiap import harus menyimpan nama file, sheet, waktu, pengguna, jumlah baris sukses/gagal, dan pesan error.
- Data hasil import harus dapat direkonsiliasi dengan total workbook sumber.
- Jangan menganggap nomor rekening yang tersimpan sebagai angka di Excel dapat dipulihkan sempurna; tandai data yang format aslinya telah kehilangan leading zero atau presisi untuk verifikasi.
- Data historis yang tidak dapat dipetakan secara pasti tetap masuk staging untuk pemeriksaan, bukan dipaksa masuk ke tabel transaksi.

## Pengujian Akhir
- Uji alur end-to-end: buat program → buat kegiatan → assign PIC/panitia/instruktur → input/import peserta → generate voucher → buat honorarium → ubah status pengajuan → simpan sertifikat/dokumen → cetak/export laporan.
- Uji role dan akses data sensitif.
- Uji import file dengan header bervariasi, baris kosong, merged cells, dan nomor rekening.
- Uji backup dan restore.
- Uji pagination/filter dan performa pada dataset dummy yang cukup besar.

## Acceptance Criteria
- Semua link dokumen tersimpan dan terhubung ke kegiatan yang benar.
- Laporan dapat difilter dan diekspor.
- Total laporan konsisten dengan transaksi sumber.
- Import historis memiliki log dan ringkasan rekonsiliasi.
- Seluruh skenario end-to-end dan regresi lulus.
