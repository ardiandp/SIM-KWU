# PRD-03 — PROGRAM, KEGIATAN, JADWAL & PENUGASAN

## Tujuan
Mengelola program yang memiliki banyak kelas/kegiatan dan menjadi pusat relasi operasional.

## Entitas
- `activities`: program_id, activity_code, stage, activity_name/class_name, jp, mak_code, organization_id, location_id, participant_target, start_date, end_date, notes, status, created_by.
- `activity_pics`: activity_id, person_id, assignment_notes.
- `activity_committees`: activity_id, person_id, role_title, jp, quantity, rate_snapshot, gross_amount, tax_amount, net_amount, notes.
- `activity_instructors`: activity_id, person_id, jp, start_date, end_date, organization_id opsional, quantity, rate_snapshot, gross_amount, tax_amount, net_amount, notes.

## Kebutuhan Fungsional
- CRUD program/kegiatan dengan kode kegiatan unik.
- Satu program memiliki banyak kegiatan.
- Data kegiatan memuat Tahap, Program Pelatihan, JP, MAK, jumlah/target peserta, tanggal, asal organisasi, lokasi, PIC, dan catatan.
- Pilih PIC/panitia/instruktur dari master person; satu orang dapat muncul pada banyak kegiatan.
- Dukung lebih dari satu PIC/panitia/instruktur per kegiatan jika operasional memerlukan.
- Simpan snapshot nama/peran/tarif pada transaksi jika diperlukan untuk menjaga histori saat master berubah.
- Validasi tanggal selesai tidak lebih awal dari tanggal mulai.
- Deteksi potensi bentrok jadwal untuk orang yang sama; tampilkan peringatan dan minta konfirmasi admin, jangan otomatis menolak tanpa aturan yang disepakati.
- Kalender dan daftar kegiatan dengan filter tanggal, program, tahap, organisasi, lokasi, dan status.
- Status kegiatan: Draft, Terjadwal, Berlangsung, Selesai, Administrasi Selesai, Dibatalkan. Perubahan status dicatat.

## Aturan
- Kegiatan wajib mempunyai program.
- Kode kegiatan unik.
- Jadwal dapat satu hari atau rentang beberapa hari.
- Data penugasan merupakan relasi kegiatan-person, bukan teks bebas.
- Honorarium belum difinalisasi dalam fase ini; simpan parameter penugasan yang diperlukan dan serahkan transaksi final ke fase 05.

## Task AI Agent
Implementasi CRUD, relasi PIC/panitia/instruktur, kalender, filter, validasi bentrok, halaman detail kegiatan dengan tab Ringkasan, Jadwal, PIC, Panitia, Instruktur, Peserta (placeholder), Dokumen (placeholder).

## Acceptance Criteria
- Satu program dapat mempunyai banyak kegiatan.
- Person yang sama dapat ditugaskan di beberapa kegiatan.
- Detail kegiatan menampilkan seluruh penugasan terkait.
- Filter dan kalender menampilkan data sesuai tanggal/status.
- Peringatan bentrok diuji dengan dua kegiatan overlap.
- Perubahan status dan penugasan tercatat.
