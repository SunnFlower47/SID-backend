# Changelog — 2026-11-08 (Pemisahan Storage Eksisting & Integrasi SeaweedFS)

Dokumen ini mencatat seluruh perbaikan bertahap pada branch `chore/storage-separation`.

---

## 📌 Backlog (Untuk Fase Berikutnya — Tidak Dikerjakan Sekarang)
1. **Pengecualian Berkas Spatie Backup**: Konfigurasi `config/backup.php` pada backup tipe file untuk mengecualikan `.env*`, `.git`, `storage/logs`, dan `storage/framework`.
2. **Editor Berita Image Upload**: Refaktor ReactQuill dari format inline Base64 menjadi upload berkas terpisah ke disk publik (`s3`/`public`).

---

## [00:43] test — Tambahkan test arsitektur untuk penegakan disk eksplisit pada penyimpanan berkas
- Ringkasan: Membuat unit architecture test `StorageDiskExplicitTest` yang secara otomatis memindai seluruh kode `app/` untuk mendeteksi pemanggilan `store()`, `storeAs()`, atau `Storage::put()` yang tidak menentukan parameter disk secara eksplisit, guna mencegah regresi kebocoran berkas sensitif ke disk publik.
- File: `tests/Unit/Architecture/StorageDiskExplicitTest.php`
- Commit: `901693f`
- Test: `php artisan test --filter=StorageDiskExplicitTest` (berhasil mendeteksi 11 pelanggaran eksisting yang akan diperbaiki bertahap)
- Dampak/risiko: Tidak ada dampak runtime, menjadi guard rail arsitektur codebase.
- Rollback: `git rm tests/Unit/Architecture/StorageDiskExplicitTest.php`
- Tindakan manual: Tidak ada.
