# Changelog

Seluruh perubahan penting pada **Sistem Informasi Desa Cibatu (Backend Laravel)** dicatat dalam berkas ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), dan proyek ini mengikuti [Semantic Versioning](https://semver.org/spec/v2.0.0.html). Detail harian per commit tersedia di [docs/changelogs/](docs/changelogs/). Untuk pasangan versi lintas repositori dengan portal warga (`cibatu-vibe-ai`), lihat [docs/COMPATIBILITY.md](docs/COMPATIBILITY.md).

---

## [2.1.0] - 2026-12-12

> **Baseline Manajemen Versi** — Detail harian: [2026-12-12_versioning.md](docs/changelogs/2026-12-12_versioning.md)

### Added
- Manajemen versi SemVer resmi di `AGENTS.md`, `CHANGELOG.md` di root, dan matriks kompatibilitas lintas repo di [docs/COMPATIBILITY.md](docs/COMPATIBILITY.md).
- Pembacaan sumber kebenaran versi tunggal dari berkas `VERSION` ke `config('app.version')`.
- Tampilan nomor versi pada footer layout admin terautentikasi (`AuthenticatedLayout.jsx`) beserta pengujian otomatis (`AppVersionVisibilityTest`) yang menjamin halaman publik (`/`, `/login`, `/kebijakan-privasi`, `/ketentuan-layanan`), `/up`, dan `/manifest.json` tidak mengekspos nomor versi.

### Changed
- Menghapus field `"version"` dari `package.json` Laravel agar berkas `VERSION` menjadi satu-satunya sumber kebenaran versi aplikasi.
- Mempertegas larangan `git tag` oleh AI agent di `AGENTS.md` (bersama larangan `git merge` ke `main` dan `git push`).

### Migration & Rollback
- **Migrasi**: Tidak ada perubahan skema database; jalankan `php artisan config:clear` dan rebuild aset frontend (`npm run build`).
- **Rollback**: `git revert <commit_release>` atau checkout tag sebelumnya.

---

## [2.0.3] - 2026-12-12 (`d0b1230`)

> **Security Verification & Operational Fixes** — Detail harian: [2026-12-12_security_verification.md](docs/changelogs/2026-12-12_security_verification.md)

### Added
- Laporan verifikasi keamanan menyeluruh (B.1–B.10) pada [docs/security-verification.md](docs/security-verification.md) beserta matriks penutupan temuan audit dan backlog terprioritas.

### Changed
- Formatting konsisten seluruh berkas PHP lama agar lulus `./vendor/bin/pint --test` secara penuh.

### Fixed
- Menghapus `ENV FRANKENPHP_CONFIG="worker ./public/index.php"` dari `Dockerfile.prod` agar image produksi berjalan normal tanpa override env runtime.
- Mengizinkan origin SeaweedFS lokal (`:8333`) pada directive `img-src` CSP khusus di environment non-produksi (`local`/`testing`).

---

## [2.0.2] - 2026-12-12 (`c4c82b8`)

> **Composer Dependencies Security Upgrade** — Detail harian: [2026-11-25_composer_deps_upgrade.md](docs/changelogs/2026-11-25_composer_deps_upgrade.md)

### Added
- Pengujian otomatis pembuatan PDF surat dummy dengan QR (`PdfGenerationTest`) serta pengujian impor/ekspor Excel (`ExcelImportExportTest`).

### Security
- Upgrade paket terdampak advisory tanpa lompatan mayor: `laravel/framework` (`v12.57.0` → `v12.74.0`), `dompdf/dompdf` (`v3.1.5` → `v3.1.6`), `guzzlehttp/guzzle` (`7.10.0` → `7.17.0`), `symfony/filesystem` & `symfony/yaml` (`v8.1.0` → `v8.1.12`), `maatwebsite/excel` (`3.1.68` → `3.1.70`), dan `phpoffice/phpspreadsheet` (`1.30.4` → `1.30.9`), menutup seluruh 58 advisory Composer awal.

### Removed
- Menghapus paket `laravel/sanctum` yang tidak lagi digunakan, trait `HasApiTokens` di `User.php`, path `sanctum/csrf-cookie` di `config/cors.php`, serta migrasi baru untuk menghapus tabel `personal_access_tokens` (dengan `down()` reversibel).

### Migration & Rollback
- **Migrasi**: Jalankan `composer install --no-dev --optimize-autoloader && php artisan migrate` di server produksi.
- **Rollback**: `php artisan migrate:rollback --step=1 && git revert c4c82b8 && composer install`.

---

## [2.0.1] - 2026-11-09 (`56f4942`)

> **Repo Cleanup B** — Detail harian: [2026-11-09_repo_cleanup.md](docs/changelogs/2026-11-09_repo_cleanup.md)

### Changed
- Menyatukan aturan kerja AI agent menjadi satu sumber utama di `AGENTS.md` dan memindahkan seluruh changelog harian dari `logs/changelogs/` ke `docs/changelogs/`.

### Removed
- Menghapus seluruh direktori mati `app/Http/Controllers/ApiAdminPanel/`, blok komentar rute `ApiAdminPanel` di `routes/api.php`, `PendudukResource`, `CsrfApiMiddleware`, `RecaptchaMiddleware` lama, serta dokumentasi Admin REST API usang di `docs/API.md`.

---

## [2.0.0] - 2026-11-09 (`90181e8`)

> **BREAKING CHANGE — Proxy Signature V2 Redesign (`CIBATU-PROXY-V2`)** — Detail harian: [2026-11-08_proxy_signature_v2_redesign.md](docs/changelogs/2026-11-08_proxy_signature_v2_redesign.md)

### Security
- Mengimplementasikan protokol autentikasi proxy **`CIBATU-PROXY-V2`** berbasis HMAC-SHA256 kanonis dengan dukungan rotasi kunci (`PROXY_SIGNING_KEYS`), nonce replay protection, canonical multipart digest (multi-file & array), allowlist rute, dan `POST` untuk pengecekan status surat (menghapus NIK dari query string `GET`).
- Menerapkan limiter data personal berbasis HMAC NIK (`RateLimitPersonalDataMiddleware`) secara *fail-closed* tanpa kunci cadangan hardcode, serta memverifikasi otorisasi berbasis permission pada rute `check-nik`.

### Changed
- **Breaking Change**: Seluruh klien portal warga wajib menggunakan `cibatu-vibe-ai >= v2.0.0` dan konfigurasi `PROXY_SIGNING_KEY` (>= 32 byte). Skema proxy V1 (`PROXY_KEY` statis) tidak lagi diterima.

### Migration & Rollback
- **Migrasi**: Set `PROXY_SIGNING_KEY` (>= 32 byte), `PROXY_KEY_ID=v1`, `TRUSTED_PROXIES`, dan `PROXY_CACHE_STORE=redis` di `.env` produksi secara sinkron dengan frontend `v2.0.0+`.
- **Rollback**: Kembalikan kedua repo (backend & frontend) secara bersamaan ke seri `1.x` sebelum `90181e8`.

---

## [1.16.1] - 2026-11-08 (`9b3aa5e`)

> **Storage Separation (Public S3/SeaweedFS vs Private Local)** — Detail harian: [2026-11-08_storage_separation.md](docs/changelogs/2026-11-08_storage_separation.md)

### Security
- Memisahkan seluruh dokumen sensitif warga (lampiran surat, foto pengaduan, surat balasan admin, bukti APBDes, dokumen mutasi) ke disk privat `'local'` dengan penamaan acak UUID dan pengunduhan melalui controller terotorisasi `auth` + `Gate`.
- Menonaktifkan HTTP direct serving (`'serve' => false`) pada disk `'local'` dan menghapus rute unduh generik `/file/download/{path}`.
- Menambahkan architecture test `StorageDiskExplicitTest` untuk menegakkan parameter disk eksplisit di seluruh `app/`.

---

## [1.16.0] - 2026-11-08 (`0607ab0`)

> **Security Phase 1 & Pembaruan Fitur (Juni–Sep 2026)** — Detail harian: [2026-11-07_security_phase_1.md](docs/changelogs/2026-11-07_security_phase_1.md)

### Added
- Fitur ekspor kustom penduduk (`wilayahTree` Dusun/RW/RT), penguncian dokumen TTE, optimasi cache konteks AI desa, dan rata-rata statistik teritorial per RT/RW.
- `.dockerignore`, konfigurasi SQLite in-memory untuk test suite, serta migrasi idempotent permission granular (`surat.delete`, `backup.*`, `audit.manage`).

### Security
- Menutup temuan keamanan fase 1: RBAC granular untuk surat/backup/audit log, snapshot pengaman otomatis sebelum restore database, pembersihan PII warga dari log aplikasi, serta pendaftaran `AdminSecurityMiddleware` pada grup middleware `web`.

---

## [1.14.1] - 2026-06-14 (`a434fa0`)

> Tag historis terpublikasi terakhir sebelum gelombang hardening keamanan — Detail harian: [2026-06-14_dynamic_settings_and_version_update.md](docs/changelogs/2026-06-14_dynamic_settings_and_version_update.md)
> *(Catatan: tag `v1.15.0` dilewati karena sebelumnya terpakai di branch `feature/multi-tenancy` pada `d7e9683`.)*

### Changed
- Integrasi pengaturan dinamis desa, pembaruan tautan sosial, dan pembersihan modul pasca rilis `v1.14.0`.
