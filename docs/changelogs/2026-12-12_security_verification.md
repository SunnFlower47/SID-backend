# Changelog: 2026-12-12 -- Perbaikan Dockerfile.prod, Pint Penuh, dan Verifikasi Keamanan (Branch chore/security-verify)

## [14:52] build(docker) -- Bagian A.1: Hapus ENV FRANKENPHP_CONFIG worker dari Dockerfile.prod
- Ringkasan: Menghapus baris `ENV FRANKENPHP_CONFIG="worker ./public/index.php"` dari `Dockerfile.prod` karena aplikasi Laravel ini menggunakan entrypoint PHP-SAPI standar (`public/index.php`) dan tidak memakai worker loop / Laravel Octane. Image `desa-cibatu-prod` berhasil dibangun ulang dan dijalankan tanpa override `FRANKENPHP_CONFIG`, Caddy, command, maupun entrypoint.
- File:
  - Dockerfile.prod
  - docs/changelogs/2026-12-12_security_verification.md
- Commit: fe4271d
- Test: `docker build -f Dockerfile.prod -t desa-cibatu-prod .` (sukses), container runtime uji dengan `APP_KEY` sementara, `SERVER_NAME=:80`, dan SQLite sementara: `GET /up -> HTTP 200`, `GET /login -> HTTP 200` (Inertia component `Auth/Login`).
- Dampak/risiko: Rendah. Menghilangkan kegagalan startup worker FrankenPHP saat deploy image produksi.
- Rollback: `git revert fe4271d`
- Tindakan manual: Tidak ada.

## [14:53] style(pint) -- Bagian A.2: Format seluruh berkas PHP lama dengan Laravel Pint
- Ringkasan: Menjalankan `./vendor/bin/pint` pada seluruh repositori dalam satu commit khusus formatting tanpa perubahan logika untuk menutup temuan S9 (305 berkas PHP lama dirapikan sesuai standar preset Pint).
- File:
  - 305 berkas PHP di `app/`, `config/`, `database/`, `routes/`, dan `tests/`
  - docs/changelogs/2026-12-12_security_verification.md
- Commit: 
- Test: `./vendor/bin/pint --test` penuh (`passed`, exit code 0), `php artisan test` (144 passed, 3 skipped pada SeaweedFsIntegrationTest karena container SeaweedFS offline; 555 assertions; 10.99s).
- Dampak/risiko: Sangat rendah (hanya whitespace, import ordering, trailing comma, dan gaya sintaks standar PSR/Laravel).
- Rollback: `git revert <commit_hash>`
- Tindakan manual: Tidak ada.

