# Changelog

Seluruh perubahan penting pada **Sistem Informasi Desa Cibatu (Backend Laravel)** dicatat dalam berkas ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), dan proyek ini mengikuti [Semantic Versioning](https://semver.org/spec/v2.0.0.html). Detail harian per commit tersedia di [docs/changelogs/](docs/changelogs/). Untuk pasangan versi lintas repositori dengan portal warga (`cibatu-vibe-ai`), lihat [docs/COMPATIBILITY.md](docs/COMPATIBILITY.md).

---

## [2.5.0] - 2026-12-19

> **Two-Factor Authentication (TOTP RFC 6238), Two-Tier Step-Up, & Docker Prod Verify Script** — Detail harian: [2026-12-19_two_factor.md](docs/changelogs/2026-12-19_two_factor.md) | Desain: [two-factor.md](docs/design/two-factor.md) | Runbook: [two-factor.md](docs/runbooks/two-factor.md)

### Added
- Skema database 2FA pada tabel `users` (`two_factor_secret` terenkripsi, `two_factor_recovery_codes`, `two_factor_confirmed_at`, `two_factor_last_used_timestep`, `two_factor_grace_until`) beserta `User::$hidden` dan helper `hasTwoFactorEnabled()`.
- Service `TwoFactorService` berbasis `pragmarx/google2fa` (`v8.0.3`, TOTP RFC 6238, window ±1, update timestep bersyarat atomik) dan `chillerlan/php-qrcode` (`QRMarkupSVG` SVG data-URI luring), serta 8 kode pemulihan sekali pakai ber-hash dengan konsumsi atomik `lockForUpdate()`.
- Middleware fail-closed `EnsureTwoFactorAuthenticated` (`two_factor.verified`) dan alur `TwoFactorChallengeController` (throttle ganda `user_id|IP` & `IP`, audit `activity('auth')` tanpa kode, `session()->regenerate()`).
- Alur pendaftaran `TwoFactorSetupController` dan `TwoFactorRecoveryCodeController` dengan flag rollout `TWO_FACTOR_ENFORCED=false` (default opt-in) dan `TWO_FACTOR_GRACE_DAYS=7` (tanpa kill-switch `TWO_FACTOR_ENABLED`).
- Step-up authentication dua tingkat `EnsureRecentStepUpMiddleware` (`step.up:totp` & `step.up:strict`, jendela `AUTH_STEP_UP_TIMEOUT=300` detik) dan `StepUpConfirmationController` untuk mutasi user/role, akun `Super Admin`, backup download/restore/delete, `audit-log.clear`, hapus surat, kelola 2FA, dan reset 2FA pengguna.
- Endpoint reset 2FA oleh `Super Admin` (`POST /settings/users/{user}/reset-2fa`) dan perintah CLI darurat interaktif `php artisan user:reset-2fa {email}` yang mencabut seluruh sesi aktif target.
- Antarmuka Inertia React CSP nonce-only: `Auth/TwoFactorChallenge.jsx`, `Auth/TwoFactorSetup.jsx`, `Auth/ConfirmStepUp.jsx`, serta integrasi kartu kelola 2FA dan tombol `Reset 2FA` di `Tenant/Settings/Index.jsx`.
- Skrip `scripts/verify-docker-prod.sh` beserta panduan [verify-docker-prod.md](docs/runbooks/verify-docker-prod.md) untuk verifikasi image `Dockerfile.prod` di VM Docker melalui `git archive`.

### Security
- Allowlist eksplisit shared props `auth.user` di `HandleInertiaRequests` (`id`, `name`, `email`, `roles`, `two_factor_enabled`, `two_factor_enforced`, `two_factor_grace_until`) sehingga secret/recovery code tidak pernah terkirim ke Inertia.
- Menutup bypass 2FA pada `routes/auth.php:31-38` (`confirm-password`, `PUT /password`) dengan `two_factor.verified`.
- Menghapus rute duplikat `GET /api/v1/contact-messages/notifications` di `routes/api.php` dan menyelaraskan `ContactMessageController` ke permission khusus `contact-messages.view` / `contact-messages.manage` / `contact-messages.delete` (sebelumnya `can:surat.view`).
- Membuktikan melalui automated test bahwa rotasi `APP_PREVIOUS_KEYS` pada Laravel `v12.77.0` dapat mendekripsi `two_factor_secret` terenkripsi.

### Migration & Rollback
- **Migrasi**: Jalankan `php artisan migrate`, `php artisan optimize:clear`, dan rebuild aset frontend (`npm run build`). Biarkan `TWO_FACTOR_ENFORCED=false` sampai minimal 2 akun `Super Admin` selesai mengaktifkan 2FA dan mencetak recovery code.
- **Perubahan Perilaku Izin**: `Staf Desa` tidak lagi memiliki akses ke Pesan Kontak karena tidak memegang `contact-messages.view` di `RolesAndPermissionsSeeder`.
- **Rollback**: Kembalikan kode ke tag `v2.4.1`, jalankan `php artisan optimize:clear` dan `npm run build` (kolom DB `two_factor_*` bersifat nullable sehingga aman; jalankan `php artisan migrate:rollback --step=1` bila diperlukan).

---

## [2.4.1] - 2026-12-16

> **Symfony Security Patch Batch (32 Advisories Closed)** — Detail harian: [2026-12-16_deps_composer_3.md](docs/changelogs/2026-12-16_deps_composer_3.md)

### Security
- Memperbarui paket langsung `symfony/html-sanitizer` (`7.4.24 => v7.4.27`) dan `symfony/dom-crawler` (`v7.4.12 => v7.4.27`) serta menaikkan batas minimum keduanya di `composer.json` menjadi `^7.4.27` (menutup 7 advisory termasuk `CVE-2026-151736` *high*).
- Memperbarui 6 paket runtime transitif `symfony/error-handler`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mailer`, `symfony/mime`, dan `symfony/routing` (`v7.4.26 => v7.4.27`), menutup seluruh 25 advisory tersisa sehingga `composer audit` kembali bersih (`0` advisories).

### Migration & Rollback
- **Migrasi**: Jalankan `composer install --no-dev` dan `php artisan optimize:clear` di produksi, serta rebuild container Docker bila menggunakan `Dockerfile.prod`.
- **Rollback**: `git revert <range_commit>` lalu `composer install --no-dev`.

---

## [2.4.0] - 2026-12-14

> **Authentication Hardening (Pre-2FA Gate) & Surat Verification URL Config** — Detail harian: [2026-12-14_auth_hardening.md](docs/changelogs/2026-12-14_auth_hardening.md) | Baseline: [auth-baseline.md](docs/auth-baseline.md)

### Added
- Perintah Artisan interaktif `php artisan user:create-super-admin {name} {email}` (`CreateSuperAdminCommand`) untuk pembuatan atau pemulihan akun Super Admin di produksi tanpa password CLI flag/env dan tercatat pada `activity('rbac')`.
- Konfigurasi batas umur sesi absolut opsional `ADMIN_SESSION_ABSOLUTE_MINUTES` (default `720` menit / 12 jam, `0` untuk menonaktifkan) melalui middleware `EnforceAdminSessionLifetime`.
- Verifier kebocoran kata sandi tangguh `ResilientNotPwnedVerifier` (`AUTH_PASSWORD_UNCOMPROMISED`, aktif otomatis di `production`) yang melewati pemeriksaan bila layanan HIBP tidak terjangkau tanpa data sensitif di log.
- Konfigurasi env opsional `SURAT_VERIFIKASI_URL` sebagai basis tautan verifikasi dan QR Code surat (`config('app.verifikasi_url')`).

### Fixed
- Memperbaiki generasi tautan verifikasi surat dan `TteController` agar bersumber dari env `SURAT_VERIFIKASI_URL`/`APP_URL` (bukan nilai `DesaSetting` yang ter-hardcode) dengan nama cache QR berbasis hash SHA-1 link.
- Memperbaiki entri `@vite` pada view [verifikasi-surat.blade.php](resources/views/verifikasi-surat.blade.php) dari `resources/js/app.jsx` yang tidak ada menjadi `resources/js/app.js` sesuai `vite.config.js` dan manifest build.

### Security
- Kebijakan kata sandi terpusat `Password::defaults()` minimal 12 karakter tanpa kompleksitas wajib di seluruh jalur akun (profil, ubah sandi, reset sandi, manajemen user admin, dan CLI `user:create-super-admin`).
- Throttle login ganda per `email|IP` (`AUTH_LOGIN_MAX_ATTEMPTS=5`) dan global per-IP (`AUTH_LOGIN_IP_MAX_ATTEMPTS=30`), pesan gagal & lockout seragam anti-enumerasi, audit `activity('auth')` ber-HMAC untuk email tak dikenal (tanpa email mentah/password), serta penonaktifan total fitur `remember-me`.
- Penyelarasan sliding idle session `SESSION_LIFETIME=60` dan `SESSION_SAME_SITE=strict`, pengaktifan `AuthenticateSession` pada grup middleware `web`, dan pencabutan sesi perangkat lain / seluruh sesi target (`SessionRevocationService`) saat ganti sandi, reset sandi, atau ubah sandi oleh admin.
- Pengerasan reset kata sandi: masa berlaku token `15` menit (`AUTH_PASSWORD_RESET_EXPIRE=15`), throttle broker `60` detik + route `throttle:5,1`, dan respons seragam anti-enumerasi akun.
- Pembatasan pembuatan akun dev default pada `RolesAndPermissionsSeeder` dan data demo pada `DatabaseSeeder` hanya untuk `APP_ENV=local|testing` dengan kata sandi `DEV_DEFAULT_USER_PASSWORD` atau string acak satu kali.
- Penguncian `POST /settings/clear-cache` dengan permission `can:settings.edit`.

### Removed
- Menghapus endpoint peninggalan `GET /api/v1/csrf-token`, `POST /clear-cache`, dan `POST /clear-optimization-cache`.
- Menghapus controller tidak terpakai `RegisteredUserController` dan `Tenant\Admin\UserController`.

### Migration & Rollback
- **Migrasi**: Jalankan `php artisan optimize:clear` dan `npm run build` di produksi; pastikan `.env` produksi memakai `SESSION_LIFETIME=60`, `SESSION_SAME_SITE=strict`, `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES` menunjuk IP reverse proxy resmi (bukan `*`), serta siapkan akun Super Admin awal via `php artisan user:create-super-admin`.
- **Rollback**: `git revert <range_commit>` lalu `npm run build` dan `php artisan optimize:clear`.

---

## [2.3.1] - 2026-12-14

> **Composer Advisory Patch Batch & Evidence Rules** — Detail harian: [2026-12-14_deps_composer_2.md](docs/changelogs/2026-12-14_deps_composer_2.md)

### Added
- Menambahkan standar pelabelan bukti (`ATURAN BUKTI`: `[Terbukti]`/`[Belum terbukti]`/`[Asumsi]` dan tabel Klaim → Bukti) pada [AGENTS.md](AGENTS.md).

### Security
- Memperbarui `laravel/framework` ke `^12.77.0` (`v12.74.0 => v12.77.0`, sekaligus menutup advisory `league/commonmark` `2.10.8 => 2.10.12` dan `nesbot/carbon` `3.15.1 => 3.15.2` — total 12 advisory *medium*).
- Memperbarui `guzzlehttp/guzzle` ke `^7.18.0` (`7.17.0 => 7.18.0`, menutup 2 advisory *low*).
- Memperbarui `masterminds/html5` (`2.10.0 => 2.13.0`, menutup 2 advisory *medium* pada parser HTML yang juga dipakai `symfony/html-sanitizer` dan `dompdf`).
- Memperbarui `laravel/pint` (dev) ke `^1.32.3` (`v1.29.1 => v1.32.3`, menutup 1 advisory *medium* `PKSA-dsy9-9bhh-pkx6`) dan merapikan 6 berkas PHP sesuai preset terbaru sehingga `composer audit` bersih (0 advisories).

### Migration & Rollback
- **Migrasi**: Jalankan `composer install --no-dev` dan `php artisan optimize:clear` di produksi.
- **Rollback**: `git revert <range_commit>` lalu `composer install --no-dev`.

---

## [2.3.0] - 2026-12-13

> **XSS, SSRF, CSP & TLS Hardening + Quill Image Upload** — Detail harian: [2026-12-13_xss_ssrf_hardening.md](docs/changelogs/2026-12-13_xss_ssrf_hardening.md)

### Added
- Endpoint unggah gambar editor Quill (`POST /berita/upload-image`) dengan permission `berita.create`/`berita.edit`, `throttle:30,1`, validasi magic-byte PNG/JPG/WebP (maks 2 MB), dan nama UUID pada disk publik eksplisit (`BeritaImageService`).
- Perintah Artisan idempoten `berita:sanitize-html` dan `berita:migrate-base64-images` (default `--dry-run`, opsi `--apply`) untuk mensterilkan konten dan gambar inline base64 pada berita lama.
- Korpus uji XSS lintas repo [docs/xss-test-corpus.json](docs/xss-test-corpus.json) (21 skenario) beserta komponen shared React `SafeHtml.jsx` (`DOMPurify`), `swalHtml.js` (builder DOM node bebas string HTML), `paginationLabel.js`, dan aturan ESLint `react/no-danger: error`.

### Security
- Sanitasi HTML berita sisi server saat `store`/`update` menggunakan `symfony/html-sanitizer` (`HtmlSanitizerService`) dengan allowlist tag/atribut ketat, larangan `data:` URL / `javascript:` / `style` / `svg` / `iframe` / `form`, serta pemaksaan `rel="noopener noreferrer"`.
- Menghapus seluruh penggunaan `dangerouslySetInnerHTML` ad-hoc dan interpolasi HTML pada `Swal.fire({ html })` di aplikasi React Tenant.
- Memperketat `CspNonceMiddleware` pada `APP_ENV=production` agar menghapus `'unsafe-inline'`, `'unsafe-eval'`, `script-src-attr 'unsafe-inline'`, dan host dev Vite (`5173–5175`), membatasi `frame-ancestors 'self'`, serta memasang `nonce` pada print template `tidak-mampu-anak.blade.php`.
- Menghapus `Http::get($storedUrl)` dan `file_get_contents()` pada `DesaInfoApiController::getGeoJson()` untuk menutup SSRF & path traversal (`..`, skema non-http, host/IP non-otoritas storage, dan pengecekan `realpath` di root disk lokal).
- Menghapus `withoutVerifying()` permanen pada `SyncPbbMapagbumiJob`, menambahkan konfigurasi `PBB_SYNC_VERIFY_TLS` (hanya boleh `false` di `local`) dan `PBB_SYNC_CA_BUNDLE`, serta merahasiakan parameter NOP dari log.

### Migration & Rollback
- **Migrasi**: Jalankan `composer install --no-dev` dan `npm run build` di produksi; jalankan `php artisan berita:migrate-base64-images` (`--dry-run` lalu `--apply`) dan `php artisan berita:sanitize-html` (`--dry-run` lalu `--apply`) bila ada data berita lama; siapkan `PBB_SYNC_CA_BUNDLE` di `.env` produksi bila server Mapagbumi daerah masih memakai sertifikat tanpa intermediate CA terpercaya.
- **Rollback**: `git revert <range_commit>` dan jalankan ulang `php artisan config:clear && npm run build`.

---

## [2.2.1] - 2026-12-13

> **Quick Security Hardening (Backup, Gemini API, MinIO Cleanup)** — Detail harian: [2026-12-13_hardening_quick.md](docs/changelogs/2026-12-13_hardening_quick.md)

### Security
- Mengecualikan `.env`, `.env.*`, `.git`, `storage/logs`, `storage/framework`, `storage/app/backup-temp`, `vendor`, `node_modules`, dan berkas sementara (`*.log`, `*.tmp`, `*.bak`) dari arsip backup `config/backup.php` serta mendokumentasikan enkripsi arsip ZIP AES-256 (`BACKUP_ARCHIVE_PASSWORD`) di `.env.example` dan `docs/SECURITY_DOCUMENTATION.md` beserta pengujian `BackupArchiveExclusionTest`.
- Memindahkan pengiriman Gemini API key di `AiController` dari query string (`?key=`) ke HTTP header `x-goog-api-key` dan mensterilkan log error dari pesan exception/URL berparameter (`AiControllerSecurityTest`).

### Removed
- Menghapus `docker-compose.minio.yml` (kredensial bawaan lemah) beserta seluruh referensi MinIO aktif di konfigurasi, CSP (`localhost:9000`/`127.0.0.1:9000`), helper, dan komentar UI karena storage lokal telah digantikan SeaweedFS.

### Migration & Rollback
- **Migrasi**: Tidak ada migrasi DB. Set `BACKUP_ARCHIVE_PASSWORD` (`openssl rand -base64 32`) pada `.env` produksi dan jalankan `php artisan config:clear`.
- **Rollback**: `git revert <range_commit>` dan `php artisan config:clear`.

---

## [2.2.0] - 2026-12-12

> **Authorization & RBAC Hardening** — Detail harian: [2026-12-12_authz_hardening.md](docs/changelogs/2026-12-12_authz_hardening.md)

### Added
- Role baru **`Kepala Desa`** (izin seluruh `*.view` milik `Viewer` + `surat.tte`, level hierarki setara `Viewer`, tanpa manajemen pengguna/ekspor) beserta 4 permission baru: `buku_administrasi.view`, `buku_administrasi.export`, `surat.tte`, dan `aset_inventaris.export` via migrasi idempotent `2026_12_12_000001_harden_rbac_permissions_and_roles.php` (tanpa mengubah role akun pengguna yang sudah ada).
- Service hierarki role (`RoleHierarchyService`) untuk anti-eskalasi ketat dan audit log kategori `rbac` pada `SettingsController`.
- Audit log kategori `export` pada seluruh aksi `ExportController` dan ekspor `BukuAdministrasiController` (mencatat pelaku, jenis ekspor, format, dan jumlah baris tanpa isi data/PII).
- Tabel `user_notification_reads` (`2026_12_12_000002_create_user_notification_reads_table.php`) untuk isolasi status baca notifikasi per pengguna.
- Suite pengujian baru: `RbacParityTest`, `SettingsPrivilegeEscalationTest`, `ModuleAuthorizationHardeningTest`, `PelayananAndMutasiAuthzTest`, `DesaSettingsSecurityTest`, dan `NotificationAndPublicPengaduanSecurityTest`.

### Changed
- **Perubahan Perilaku Notifikasi**: Membuka atau menandai notifikasi sebagai dibaca (`POST /notifications/mark-read`) **tidak lagi mengubah kolom `status`** pada `SuratPengajuan` maupun `Pengaduan` ke `diproses`; status baca kini dicatat per pengguna di `user_notification_reads`, sedangkan perubahan status bisnis surat/pengaduan wajib melalui aksi eksplisit di halaman detail/edit masing-masing modul.
- `TteController::sign` kini mensyaratkan `surat.tte` (khusus `Super Admin` & `Kepala Desa`, bukan `Admin Desa`/`Staf Desa`/`Viewer`); `checkStatus`/`download`/`verify` tetap `surat.view`.
- `ExportController` dan `TrashPendudukController` tidak lagi memakai `settings.view` generik, melainkan permission granular per modul (`*.export`, `penduduk.restore`, `penduduk.force_delete`) sehingga `Staf Desa` dapat mengekspor modul pelayanan dan `Viewer` terblokir dari ekspor/hapus permanen.
- Memperbaiki bug FormRequest `StoreBantuanSosialRequest` & `UpdateBantuanSosialRequest` yang sebelumnya mengecek permission `'pelayanan_informasi'` tidak terdaftar sehingga memulihkan akses `Admin Desa` dan `Staf Desa`.

### Security
- Menutup eskalasi hak di `SettingsController` (target akun & role yang ditetapkan wajib *strictly lower*, direct permission hanya untuk `Super Admin`, larangan ubah role/permission diri sendiri, proteksi `Super Admin` terakhir, proteksi rename/delete role `Super Admin`, serta pemindahan `Gate::authorize` keluar `try/catch` agar HTTP `403` deterministik).
- Menambahkan permission granular + allowlist slug pada `BukuAdministrasiController`, permission + `scopeBindings()` parent-child pada `BantuanSosialController`, permission CRUD penuh pada `PengaduanController`, permission pada `CheckDomisiliController`, serta permission + `throttle:60,1` + panjang kata kunci minimal 3 + kolom minimal + batas hasil pada 4 endpoint AJAX `MutasiController`.
- Memperketat validasi unggahan `DesaSettingsController` berdasarkan isi/MIME (menolak SVG & polyglot `.php`, batas ukuran, nama UUID, disk publik eksplisit) dan memisahkan izin `settings.edit`/`settings.export`/`settings.import`.
- Mengganti `$request->all()` di `Api/PengaduanController::submit` dengan whitelist eksplisit 11 field publik (mengabaikan `tanggapan`, `tanggal_tanggapan`, `user_id`, dan memaksa `status = 'baru'`).

### Removed
- Menghapus permanen `DesaSettingsController::reset()` dan rute `POST /settings/desa/reset` yang sebelumnya menjalankan `truncate` dan `migrate:refresh`.

### Migration & Rollback
- **Migrasi**: Jalankan `php artisan migrate && php artisan permission:cache-reset && npm run build`.
- **Rollback**: `php artisan migrate:rollback --step=2 && php artisan permission:cache-reset` lalu `git revert <range_commit>`.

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
