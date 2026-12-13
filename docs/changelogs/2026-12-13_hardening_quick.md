# Changelog — 2026-12-13 (Quick Security Hardening — v2.2.1)

Dokumen ini mencatat seluruh perubahan pada branch `chore/hardening-quick` (berbasis `main` @ `d4318ce`).

---

## [16:02] security — Pengecualian berkas sensitif dari backup ZIP & dokumentasi enkripsi AES-256
- Ringkasan: Memperbarui `config/backup.php` agar mengecualikan `.env`, `.env.*`, `.git`, `storage/logs`, `storage/framework`, `storage/app/backup-temp`, `vendor`, `node_modules`, `.phpunit.cache`, `public/hot`, dan berkas sementara (`*.log`, `*.tmp`, `*.bak`) serta menyetel `relative_path => base_path()`. Mendokumentasikan `BACKUP_ARCHIVE_PASSWORD` (enkripsi AES-256 tanpa nilai di repo) pada `.env.example` dan `docs/SECURITY_DOCUMENTATION.md`. Menambahkan `BackupArchiveExclusionTest` yang membuat ZIP terenkripsi dari fixture dummy dan memverifikasi daftar isi ZIP bebas dari `.env*`, `.git`, dan log.
- File: `config/backup.php`, `.env.example`, `docs/SECURITY_DOCUMENTATION.md`, `tests/Feature/BackupArchiveExclusionTest.php`
- Commit: `2f0d97e`
- Test: `php artisan test --filter=BackupArchiveExclusionTest` (PASS, 2 passed, 32 assertions), `php vendor/bin/pint --dirty --test` (PASS)
- Dampak/risiko: Backup tipe `files`/`full` kini tidak lagi menyertakan kredensial `.env`, riwayat `.git`, atau log aplikasi.
- Rollback: `git revert 2f0d97e`
- Tindakan manual: Set `BACKUP_ARCHIVE_PASSWORD` di `.env` produksi (buat via `openssl rand -base64 32`) dan simpan di password manager terpisah.

---

## [16:06] security — Kirim Gemini API key via header x-goog-api-key dan redaksi log error AiController
- Ringkasan: Mengubah `AiController::chat` agar mengirimkan kunci Gemini melalui header `x-goog-api-key` (bukan query string `?key=`). Memastikan blok catch `ConnectionException` dan `\Throwable` hanya mencatat kelas exception dan kode error tanpa pesan exception mentah atau URL berparameter. Pemindaian `key=/token=/api_key=/secret=` di seluruh `app/` memastikan tidak ada pemanggil serupa lain. Menambahkan `AiControllerSecurityTest`.
- File: `app/Http/Controllers/Api/AiController.php`, `tests/Feature/AiControllerSecurityTest.php`
- Commit: `791b927`
- Test: `php artisan test --filter=AiControllerSecurityTest` (PASS, 3 passed, 22 assertions), `php vendor/bin/pint --dirty --test` (PASS)
- Dampak/risiko: Rendah; API Gemini v1beta resmi mendukung autentikasi header `x-goog-api-key`.
- Rollback: `git revert 791b927`
- Tindakan manual: Tidak ada.

---

## [16:09] chore — Hapus docker-compose.minio.yml dan seluruh referensi MinIO aktif
- Ringkasan: Menghapus `docker-compose.minio.yml` serta membersihkan referensi MinIO (termasuk port `localhost:9000`/`127.0.0.1:9000` di `CspNonceMiddleware.php`, `.env.example`, `StorageHelper.php`, `StrukturDesa.php`, `Navbar.jsx`, dan `Sidebar.jsx`) tanpa menyentuh `docker-compose.dev.yml`.
- File: `docker-compose.minio.yml` (dihapus), `.env.example`, `app/Helpers/StorageHelper.php`, `app/Http/Middleware/CspNonceMiddleware.php`, `app/Models/StrukturDesa.php`, `resources/js/Components/Layout/Navbar.jsx`, `resources/js/Components/Layout/Sidebar.jsx`
- Commit: `c832aa6`
- Test: `git grep -i minio` (0 kecocokan di kode aktif), `php artisan test --filter=SecurityHeadersTest` (PASS, 2 passed, 13 assertions), `php vendor/bin/pint --dirty --test` (PASS)
- Dampak/risiko: Rendah; environment lokal sudah menggunakan SeaweedFS (`docker-compose.dev.yml`).
- Rollback: `git revert c832aa6`
- Tindakan manual: Tidak ada.

---

## [16:12] chore(release) — Persiapan rilis v2.2.1
- Ringkasan: Menaikkan `VERSION` dari `2.2.0` ke `2.2.1` (PATCH), memperbarui `CHANGELOG.md`, dan melengkapi changelog harian ini.
- File: `VERSION`, `CHANGELOG.md`, `docs/changelogs/2026-12-13_hardening_quick.md`
- Commit: *(commit release ini)*
- Test: Seluruh suite `php artisan test`, `php vendor/bin/pint --test` (penuh), dan `npm run build`.
- Dampak/risiko: Rendah.
- Rollback: `git revert <commit_hash>`
- Tindakan manual: Merge `chore/hardening-quick` ke `main` dan buat annotated tag `v2.2.1`.
