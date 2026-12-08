# PRD-02 — MASTER DATA

## Tujuan
Menyediakan sumber data referensi yang dapat digunakan ulang oleh berbagai kegiatan.

## Modul
1. Program pelatihan.
2. Organisasi/mitra.
3. Lokasi pelatihan.
4. Person (identitas PIC, panitia, instruktur).
5. Rekening bank milik person.
6. Master bank.
7. Tarif honorarium (parameter awal; aturan final dikonfirmasi sebelum fase 05).

## Data dan Field
- `programs`: code, name, description, is_active.
- `organizations`: name, organization_type, address, phone, email, notes, is_active.
- `locations`: name, address, city, province, notes, is_active.
- `people`: full_name, nik, npwp, phone, email, address, notes, is_active. NIK/NPWP string dan boleh null.
- `person_bank_accounts`: person_id, bank_id, account_number (string), account_name, is_primary, is_active. Batasi akses.
- `banks`: name, code, is_active.
- `honorarium_rates`: role_type (committee/instructor), calculation_basis (`per_jp`/`per_day`/`per_activity`), program_id opsional, jp_min/jp_max opsional, unit_rate, effective_from/effective_to, notes, is_active. Struktur diperluas di Fase 5 untuk mendukung basis perhitungan fleksibel.

## Kebutuhan Fungsional
- CRUD dengan validasi, pencarian, pagination, filter aktif/nonaktif.
- Soft deactivate untuk master yang sudah digunakan transaksi.
- Cegah duplikasi berdasarkan identitas yang tersedia; NIK tidak wajib untuk semua orang dan harus dapat dikosongkan.
- Satu person dapat memiliki beberapa rekening; satu ditandai utama.
- Form person tidak memaksa semua atribut sensitif terisi.
- Role operasional mengelola program/organisasi/lokasi/person; data bank dan tarif dibatasi sesuai permission.
- Perubahan master sensitif dan tarif dicatat dalam audit log.

## Task AI Agent
Buat migration SQL, model/helper query sederhana, halaman list/create/edit/detail, validasi, permission, audit log, pencarian dan pagination. Tambahkan data dummy realistis tanpa menggunakan data pribadi nyata dari workbook.

## Acceptance Criteria
- Semua master dapat dibuat, dibaca, diperbarui, dan dinonaktifkan.
- Person dapat ditugaskan kelak ke banyak kegiatan tanpa duplikasi identitas.
- Nomor rekening/NIK/NPWP tersimpan persis sebagai teks.
- Record master yang telah direferensikan tidak dapat dihapus permanen melalui UI.
- Validasi dan hak akses berjalan di server.
