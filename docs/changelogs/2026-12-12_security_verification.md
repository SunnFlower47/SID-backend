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
- Commit: 8df2ff1
- Test: `./vendor/bin/pint --test` penuh (`passed`, exit code 0), `php artisan test` (144 passed, 3 skipped pada SeaweedFsIntegrationTest karena container SeaweedFS offline; 555 assertions; 10.99s).
- Dampak/risiko: Sangat rendah (hanya whitespace, import ordering, trailing comma, dan gaya sintaks standar PSR/Laravel).
- Rollback: `git revert 8df2ff1`
- Tindakan manual: Tidak ada.

## [14:56] docs(security) -- Bagian B: Laporan Verifikasi Keamanan Menyeluruh (docs/security-verification.md)
- Ringkasan: Menyusun laporan verifikasi keamanan read-only di `docs/security-verification.md` mencakup matriks penutupan 1.1–10.2 & S1–S9, audit autentikasi/sesi, otorisasi menyeluruh seluruh route web & tenant, sink XSS/SSRF/redirect, unggah/impor Excel, konfigurasi/infrastruktur & header nyata `curl -I`, pemindaian secret Gitleaks via Docker (`--redact`) di kedua repo, audit dependensi Composer/NPM terkini, audit frontend `cibatu-vibe-ai`, serta backlog terprioritas dan gerbang prasyarat sebelum implementasi 2FA. Tidak ada perubahan kode untuk temuan Bagian B.
- File:
  - docs/security-verification.md
  - docs/changelogs/2026-12-12_security_verification.md
- Commit: 
- Test: `./vendor/bin/pint --test` penuh (passed), `php artisan test` (144 passed, 3 skipped; 555 assertions), `npm run build` (sukses), `git diff` diverifikasi bebas secret dan PII asli.
- Dampak/risiko: Nol risiko fungsional (hanya dokumentasi audit).
- Rollback: `git revert <commit_hash>`
- Tindakan manual: Tinjau `docs/security-verification.md`, lakukan cek manual yang terdaftar, dan tentukan persetujuan batch perbaikan prioritas B.10.


