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

---

## [00:45] refactor — Hapus route unduh generik tidak aman /file/download/{path}
- Ringkasan: Menghapus route generik `/file/download/{path}` pada `routes/web.php` dan fungsi pembantu `StorageHelper::downloadFile` setelah diverifikasi secara menyeluruh bahwa tidak ada kode frontend, backend, blade, email, atau export yang menggunakannya. Menutup celah pengunduhan berkas privat via encoding base64 tanpa otorisasi.
- File: `routes/web.php`, `app/Helpers/StorageHelper.php`
- Commit: `98f8068`
- Test: Grep verifikasi 0 pemanggil, `php artisan route:list`
- Dampak/risiko: Menghilangkan endpoint rentan tanpa mengganggu modul aktif.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [00:47] security — Hardening disk local dengan menonaktifkan HTTP direct serving ('serve' => false)
- Ringkasan: Mengubah opsi `'serve' => false` pada disk `'local'` (`config/filesystems.php`). Telah diverifikasi melalui pemindaian kode bahwa tidak ada pemanggilan `temporaryUrl()` maupun `Storage::disk('local')->url()` di seluruh `app/` dan `resources/`. Mencegah disk privat dilayani langsung oleh server tanpa kontrol otorisasi controller.
- File: `config/filesystems.php`
- Commit: `12ad946`
- Test: Verifikasi grep 0 temuan direct URL, `php artisan config:clear`
- Dampak/risiko: Memastikan berkas di `storage/app/private` hanya dapat diakses melalui controller terotorisasi.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [00:49] feat — Kunci lampiran surat ke disk private dengan nama UUID dan unduhan terotorisasi
- Ringkasan: Mengganti penamaan berkas fisik lampiran surat pengajuan dari pola berbasis NIK menjadi UUID acak (`Str::uuid()`), mengunci penyimpanan berkas ke disk privat `'local'`, menghapus fallback disk public/s3 pada controller unduh admin, serta menambahkan test feature otorisasi unduhan lampiran (izin `surat.view`). Juga menambahkan konfigurasi SQLite in-memory dan database migration guards untuk kelancaran test suite.
- File: `app/Http/Controllers/Api/SuratPengajuanApiController.php`, `app/Http/Controllers/Tenant/Pelayanan/SuratPengajuanController.php`, `app/Services/Pelayanan/SuratPengajuanService.php`, `phpunit.xml`, `database/migrations/*`, `tests/Feature/Storage/LampiranSuratStorageTest.php`
- Commit: `5f35b8b`
- Test: `php artisan test --filter=LampiranSuratStorageTest` (2 passed)
- Dampak/risiko: Nama berkas pada storage tidak lagi mengekspos NIK pengaju; pengunduhan berkas privat terisolasi di disk local dengan perlindungan otorisasi.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.
