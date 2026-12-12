# Changelog: 2026-12-12 -- Perbaikan Dockerfile.prod, Pint Penuh, dan Verifikasi Keamanan (Branch chore/security-verify)

## [14:52] build(docker) -- Bagian A.1: Hapus ENV FRANKENPHP_CONFIG worker dari Dockerfile.prod
- Ringkasan: Menghapus baris `ENV FRANKENPHP_CONFIG="worker ./public/index.php"` dari `Dockerfile.prod` karena aplikasi Laravel ini menggunakan entrypoint PHP-SAPI standar (`public/index.php`) dan tidak memakai worker loop / Laravel Octane. Image `desa-cibatu-prod` berhasil dibangun ulang dan dijalankan tanpa override `FRANKENPHP_CONFIG`, Caddy, command, maupun entrypoint.
- File:
  - Dockerfile.prod
  - docs/changelogs/2026-12-12_security_verification.md
- Commit: 
- Test: `docker build -f Dockerfile.prod -t desa-cibatu-prod .` (sukses), container runtime uji dengan `APP_KEY` sementara, `SERVER_NAME=:80`, dan SQLite sementara: `GET /up -> HTTP 200`, `GET /login -> HTTP 200` (Inertia component `Auth/Login`).
- Dampak/risiko: Rendah. Menghilangkan kegagalan startup worker FrankenPHP saat deploy image produksi.
- Rollback: `git revert <commit_hash>`
- Tindakan manual: Tidak ada.
