# IMPLEMENTATION PLAN SIM-KWU

## Urutan fase
| Fase | Dokumen | Output | Dependensi |
|---|---|---|---|
| 1 | PRD-01-FOUNDATION | Aplikasi berjalan, auth, role, layout, schema dasar | Tidak ada |
| 2 | PRD-02-MASTER-DATA | Master program, organisasi, lokasi, person, bank, tarif | Fase 1 |
| 3 | PRD-03-PROGRAM-ACTIVITY | Kegiatan, jadwal, PIC, penugasan | Fase 2 |
| 4 | PRD-04-PARTICIPANTS-VOUCHERS | Peserta, voucher, import/export peserta | Fase 3 |
| 5 | PRD-05-HONORARIUM | Kalkulasi, penyesuaian, tracking pengajuan | Fase 2-3 |
| 6 | PRD-06-DOCUMENTS-REPORTS | Dokumen, sertifikat, laporan, migrasi final, UAT | Fase 3-5 |

## Gate antar fase
Fase berikutnya hanya dimulai setelah acceptance criteria fase aktif terpenuhi, database backup dibuat, dokumentasi setup diperbarui, dan commit tersedia.

## Strategi pengerjaan agent
- Pecah fase menjadi task kecil (maksimal satu fitur vertikal per task).
- Untuk setiap task: inspect → plan → implement → test → document → commit.
- Jangan membuat seluruh CRUD sekaligus tanpa menguji relasi dan permission.
- Prioritaskan alur end-to-end daripada ornamen UI.
