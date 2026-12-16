# Dokumen Desain Implementasi 2FA (TOTP) Panel Admin *(Final Disetujui)*

- **Status**: Disetujui dengan Keputusan Final 1–10 (Siap Implementasi pada `feat/two-factor`)
- **Branch Desain**: `docs/2fa-design` (berbasis `main` @ `975adf18ef4074f0eb88030f328f3bc98d85453c` / `v2.4.0`; target implementasi setelah `main` memuat `v2.4.x` terbaru termasuk `v2.4.1`)
- **Lingkup**: Autentikasi Dua Faktor berbasis **TOTP (RFC 6238)** untuk seluruh pengguna panel admin Laravel 12 + Inertia React 19 (tidak berlaku bagi API publik portal warga).
- **Standar Bukti**: `[Terbukti]` = diverifikasi langsung dari berkas/perintah pada repo ini; `[Belum terbukti]` = bergantung pada runtime produksi atau uji manual; `[Asumsi]` = keputusan desain/inferensi yang diusulkan.

---

## 1. Kondisi Saat Ini & Pembaruan Baseline (`v2.4.x`)

Dokumen baseline sebelumnya ([docs/auth-baseline.md](../auth-baseline.md)) mengukur kondisi pada `v2.3.1`. Setelah Batch 5 (**`v2.4.0`**) dan Batch 4b (**`v2.4.1`**), kondisi nyata alur autentikasi saat ini adalah sebagai berikut:

| Komponen | Kondisi Aktual (`main` `v2.4.0` / `v2.4.1`) | Bukti (`file:baris`) |
| :--- | :--- | :--- |
| **Titik sesi terautentikasi** | `POST /login` memanggil `LoginRequest::authenticate()` → `Auth::attempt($this->only('email', 'password'), false)` → `$request->session()->regenerate()` → menyimpan `auth.authenticated_at` ke session. Begitu `Auth::attempt()` lolos, `Auth::check()` bernilai `true`. `[Terbukti]` | [AuthenticatedSessionController.php:33-46](../../app/Http/Controllers/Auth/AuthenticatedSessionController.php#L33-L46), [LoginRequest.php:47](../../app/Http/Requests/Auth/LoginRequest.php#L47) |
| **Throttle & Audit Login** | Dual-scope: `email\|IP` (`AUTH_LOGIN_MAX_ATTEMPTS=5`) dan global `IP` (`AUTH_LOGIN_IP_MAX_ATTEMPTS=30`), `decay=60s`. Kegagalan & lockout dicatat ke Spatie `activity('auth')` memakai `user_id` (jika ada) atau `email_hmac` HMAC-SHA256 (jika tidak ada), tanpa password. `[Terbukti]` | [LoginRequest.php:49-158](../../app/Http/Requests/Auth/LoginRequest.php#L49-L158), [config/auth.php:135-139](../../config/auth.php#L135-L139) |
| **Remember-Me** | Dimatikan total (`Auth::attempt(..., false)`) dan checkbox UI dihapus dari `Login.jsx`. `[Terbukti]` | [LoginRequest.php:47](../../app/Http/Requests/Auth/LoginRequest.php#L47), [Login.jsx](../../resources/js/Pages/Auth/Login.jsx) |
| **Middleware Web & Sesi** | Grup `web` memuat `CaptureActivityLogData`, `CspNonceMiddleware`, `AdminSecurityMiddleware`, `AuthenticateSession`, `EnforceAdminSessionLifetime`, `HandleInertiaRequests`, dan `PreserveIndexFiltersMiddleware`. `[Terbukti]` | [bootstrap/app.php:51-59](../../bootstrap/app.php#L51-L59) |
| **`AuthenticateSession`** | Aktif memverifikasi `password_hash_web` pada tiap request. `SessionRevocationService` memutus sesi lain saat ganti sandi mandiri (mempertahankan sesi aktif) dan memutus seluruh sesi saat reset sandi atau ubah sandi oleh admin. `[Terbukti]` | [SessionRevocationService.php](../../app/Services/Auth/SessionRevocationService.php), [AuthenticateSession.php](../../vendor/laravel/framework/src/Illuminate/Session/Middleware/AuthenticateSession.php#L45-L75) |
| **`EnforceAdminSessionLifetime`** | Menegakkan batas umur sesi absolut opsional `ADMIN_SESSION_ABSOLUTE_MINUTES=720` (12 jam), dipadukan dengan sliding idle `SESSION_LIFETIME=60` menit dan cookie `SameSite=strict`, `http_only=true`, `encrypt=true`. `[Terbukti]` | [EnforceAdminSessionLifetime.php](../../app/Http/Middleware/EnforceAdminSessionLifetime.php), [config/session.php:35-202](../../config/session.php#L35-L202) |
| **Reset Password** | Token kedaluwarsa `15` menit (`AUTH_PASSWORD_RESET_EXPIRE=15`), broker throttle `60s`, route `throttle:5,1`, `recaptcha.forgot`/`recaptcha.reset`, respons seragam anti-enumerasi, dan merotasi `remember_token` + menghapus seluruh sesi user. `[Terbukti]` | [config/auth.php:95-102](../../config/auth.php#L95-L102), [routes/auth.php:19-28](../../routes/auth.php#L19-L28), [PasswordResetLinkController.php:38-41](../../app/Http/Controllers/Auth/PasswordResetLinkController.php#L38-L41), [NewPasswordController.php:50-75](../../app/Http/Controllers/Auth/NewPasswordController.php#L50-L75) |
| **Seeder & CLI Super Admin** | `RolesAndPermissionsSeeder` hanya membuat user dev di `local`/`testing`; `php artisan user:create-super-admin {name} {email}` interaktif (`$this->secret()`, menolak `--no-interaction`, `Password::defaults()` min 12 char, audit `activity('rbac')`). `[Terbukti]` | [RolesAndPermissionsSeeder.php:69-135](../../database/seeders/RolesAndPermissionsSeeder.php#L69-L135), [CreateSuperAdminCommand.php](../../app/Console/Commands/CreateSuperAdminCommand.php) |
| **Otorisasi Admin & RBAC** | 5 role (`Super Admin`, `Admin Desa`, `Staf Desa`, `Kepala Desa`, `Viewer`), hierarki `RoleHierarchyService`, dan modul rute `routes/tenant/*.php` memakai `can:*` / `Gate::authorize(...)`. `[Terbukti]` | [RolesAndPermissionsSeeder.php:34-68](../../database/seeders/RolesAndPermissionsSeeder.php#L34-L68), [SettingsController.php](../../app/Http/Controllers/Tenant/Admin/SettingsController.php) |

---

## 2. Keputusan Pustaka TOTP & QR (Keputusan Final 1)

Lingkungan: **PHP `8.4.27`**, **Laravel Framework `^12.77.0`**. `[Terbukti]`

- **Pustaka TOTP (Tetap Dipakai — Tanpa Pindah Pustaka)**:
  - Menggunakan **`pragmarx/google2fa-laravel` (`v3.0.1`)** yang sudah terpasang di [composer.json:25](../../composer.json#L25) dengan versi **`pragmarx/google2fa`** yang ter-resolve (**`v8.0.3`**), kompatibel dengan Laravel `^6..^13` (termasuk Laravel 12) dan PHP 8.4, serta memiliki `verifyKeyNewer($secret, $key, $oldTimestamp, $window)` di [Google2FA.php:500-516](../../vendor/pragmarx/google2fa/src/Google2FA.php#L500-L516) (`0` security advisory di `composer audit`). `[Terbukti]`
  - Alternatif lain (`spomky-labs/otphp`, `laravel/fortify`) tidak dipilih sesuai Keputusan #1.
- **Pustaka QR (Tetap Dipakai — Tanpa Layanan Eksternal)**:
  - Menggunakan **`chillerlan/php-qrcode` (`6.0.1`, rilis `2026-03-18`)** yang sudah dipakai di [SuratPengajuanService.php:15-160](../../app/Services/Pelayanan/SuratPengajuanService.php#L15-L160) `[Terbukti]`.
  - QR `otpauth://totp/...` dirender di server memakai `QRMarkupSVG` menjadi data-URI `data:image/svg+xml;base64,...`, sepenuhnya luring tanpa request ke pihak ketiga, dan dirender di React via `<img src={qrDataUri} />` agar kompatibel dengan `img-src 'self' data:` di [CspNonceMiddleware.php:56](../../app/Http/Middleware/CspNonceMiddleware.php#L56) serta aturan ESLint `react/no-danger`. `[Terbukti]`
  - `simplesoftwareio/simple-qrcode` (`4.2.0`) ditolak karena berstatus *abandoned* (`composer show`). `[Terbukti]`

---

## 3. Penutupan Titik Bypass 2FA (Keputusan Final 6 & 7)

| Titik Potensial Bypass | Kondisi Sebelumnya | Keputusan & Implementasi Wajib |
| :--- | :--- | :--- |
| **1. `routes/auth.php:31-38` (`confirm-password`, `PUT /password`)** | Berada di grup `auth` terpisah dari `routes/web.php:37` [routes/auth.php:31-38](../../routes/auth.php#L31-L38) `[Terbukti]`. | **Wajib melewati middleware `two_factor.verified`** bila pengguna sudah terdaftar/terkonfirmasi 2FA (atau bila kebijakan mewajibkan 2FA). |
| **2. `GET /api/v1/contact-messages/notifications`** | Terdaftar di [routes/api.php:137](../../routes/api.php#L137) hanya dengan `['throttle:100,1', 'auth']` (sementara rute duplikatnya sudah ada di [routes/tenant/pelayanan.php:98](../../routes/tenant/pelayanan.php#L98) memakai `ContactMessageController` ber-`can:surat.view`) `[Terbukti]`. | **Pindahkan/konsolidasikan ke grup admin `web`** ([routes/tenant/pelayanan.php:98](../../routes/tenant/pelayanan.php#L98)) dengan `auth`, `two_factor.verified`, dan **`can:surat.view`**; hapus duplikatnya dari `routes/api.php:137`. |
| **3. Sesi pra-challenge (`LoginRequest`)** | `Auth::attempt()` langsung mengisi session user sebelum 2FA diverifikasi `[Terbukti]`. | **Middleware `EnsureTwoFactorAuthenticated` (`two_factor.verified`) fail-closed** pada grup `web` (tepat setelah `EnforceAdminSessionLifetime`, sebelum `HandleInertiaRequests`) dengan allowlist eksplisit nama route (`two-factor.*`, `logout`, `clear-session-message`). |
| **4. Reset Password** | [NewPasswordController.php:63-64](../../app/Http/Controllers/Auth/NewPasswordController.php#L63-L64) tidak auto-login `[Terbukti]`. | Reset password tidak boleh menghapus/menonaktifkan kolom `two_factor_*`; setelah reset, user tetap masuk challenge 2FA. |
| **5. Remember-Me** | Sudah dimatikan (`Auth::attempt(..., false)`) `[Terbukti]`. | Tetap mati total dan tidak ada cookie "ingat perangkat". |
| **6. Serialisasi `HandleInertiaRequests` & Model `User`** | [HandleInertiaRequests.php:40-42](../../app/Http/Middleware/HandleInertiaRequests.php#L40-L42) membagikan seluruh objek `$request->user()` `[Terbukti]`. | **`HandleInertiaRequests` hanya membagikan field eksplisit**: `id`, `name`, `email`, `roles` (nama role), `two_factor_enabled` (boolean), `two_factor_enforced` (boolean), dan `two_factor_grace_until` (bukan seluruh model). Selain itu `two_factor_secret`, `two_factor_recovery_codes`, dan `two_factor_last_used_timestep` dimasukkan ke **`User::$hidden`** (serta tidak ada di `$fillable`). |
| **7. Impersonasi / CLI / Seeder** | 0 rute impersonasi; `user:create-super-admin` & seeder dev membuat akun dengan `two_factor_confirmed_at = NULL` `[Terbukti]`. | Akun tanpa 2FA saat `TWO_FACTOR_ENFORCED=true` diarahkan ke setup enrollment (dengan grace window) saat login; sesi menyimpan `two_factor_verified_user_id` yang dicocokkan dengan `$request->user()->id`. |

---

## 4. Rancangan Teknis Final 2FA

### 4.1 TOTP RFC 6238 & Anti-Replay Atomik (Keputusan Final 8)
- **Parameter**: HMAC-SHA-1, 6 digit, langkah 30 detik, toleransi ±1 langkah (`window = 1`).
- **Update Timestep Atomik**:
  - Verifikasi kode memakai `Google2FA::verifyKeyNewer($plainSecret, $code, $user->two_factor_last_used_timestep, 1)`.
  - Pembaruan timestep dijalankan di dalam **`DB::transaction()`** memakai **update bersyarat**:
    ```php
    $updated = User::where('id', $user->id)
        ->where(function ($q) use ($matchedTimestep) {
            $q->whereNull('two_factor_last_used_timestep')
              ->orWhere('two_factor_last_used_timestep', '<', $matchedTimestep);
        })
        ->update(['two_factor_last_used_timestep' => $matchedTimestep]);
    ```
  - Jika `$updated !== 1`, transaksi dianggap kalah balap/replay dan verifikasi **ditolak** (dibuktikan lewat test konkurensi).

### 4.2 Enkripsi Secret, `APP_KEY`, & Bukti `APP_PREVIOUS_KEYS` (Keputusan Final 9)
- **Enkripsi & Status Aktif**: `two_factor_secret` disimpan terenkripsi menggunakan Laravel `Encrypter` (`Crypt::encryptString` / cast `'encrypted'`, AES-256-CBC + HMAC-SHA256) dan hanya aktif setelah kode TOTP pertama dikonfirmasi (`two_factor_confirmed_at !== null`).
- **Bukti Dukungan `APP_PREVIOUS_KEYS` pada Laravel Terpasang (`v12.77.0`) `[Terbukti]`**:
  - [config/app.php:114-118](../../config/app.php#L114-L118) mem-parsing `APP_PREVIOUS_KEYS` (dipisah koma) menjadi array `$config['previous_keys']`.
  - [EncryptionServiceProvider.php:32-36](../../vendor/laravel/framework/src/Illuminate/Encryption/EncryptionServiceProvider.php#L32-L36) memanggil `->previousKeys(...)` pada instance `Encrypter`.
  - [Encrypter.php:165-198](../../vendor/laravel/framework/src/Illuminate/Encryption/Encrypter.php#L165-L198) melakukan iterasi pada `$this->getAllKeys()` (kunci aktif + `previousKeys`), memvalidasi MAC tiap kunci, dan mendekripsi ciphertext lama termasuk atribut model terenkripsi (`decrypt` / `decryptString`).
  - *(Pada implementasi nanti, sertakan feature test eksplisit yang mengenkripsi `two_factor_secret` dengan `APP_KEY` lama lalu merotasi ke `APP_KEY` baru + `APP_PREVIOUS_KEYS` dan membuktikan TOTP tetap terbaca.)*
- **Prosedur Menjaga & Mencadangkan `APP_KEY`**:
  1. Simpan salinan `APP_KEY` produksi di password manager / secret vault terpisah milik pengelola desa sebelum mengaktifkan 2FA.
  2. Jangan pernah meng-commit `.env` atau menyertakan `.env` dalam arsip backup (`config/backup.php` sudah mengecualikan `.env*`).
  3. **Prosedur Rotasi Bertahap**:
     - Pindahkan kunci lama ke `APP_PREVIOUS_KEYS=<APP_KEY_LAMA>` dan pasang kunci baru pada `APP_KEY=<APP_KEY_BARU>` (enkripsi baru memakai kunci baru; `two_factor_secret` lama tetap dapat didekripsi memakai `APP_PREVIOUS_KEYS`).
     - Jalankan perintah/migrasi re-enkripsi seluruh `users.two_factor_secret` agar tersimpan ulang dengan `APP_KEY` baru.
     - Hapus `APP_PREVIOUS_KEYS` hanya setelah dipastikan seluruh baris berhasil didekripsi ulang dengan kunci baru.

### 4.3 Recovery Codes (Keputusan Final 8)
- **8 kode** sekali pakai format `XXXXX-XXXXX` (alfanumerik kapital aman bebas `0/O/1/I`, ~50 bit entropi per kode, dibangkitkan dengan `random_int()`), ditampilkan **satu kali** saat konfirmasi aktivasi atau regenerasi.
- Disimpan sebagai JSON array berisi hash `Hash::make($normalizedCode)` pada `two_factor_recovery_codes`.
- **Konsumsi Atomik**: di dalam `DB::transaction()`, kunci row dengan `User::whereKey($user->id)->lockForUpdate()->firstOrFail()`, cari tepat 1 hash yang cocok (`Hash::check`), keluarkan hash tersebut dari array, simpan, lalu tandai `two_factor_verified`.
- Regenerasi seluruh kode mewajibkan step-up **Tingkat 1 (`step.up:totp`)**.

### 4.4 Challenge 2FA, Throttle, Audit, & Interaksi Middleware
- Saat password valid untuk user ber-2FA aktif:
  - Set `auth.two_factor_verified = false`, redirect ke `GET /two-factor/challenge`.
  - Saat challenge (TOTP atau recovery code) sukses: panggil **`$request->session()->regenerate()`** (tetap menjaga `auth.authenticated_at`), lalu set `auth.two_factor_verified = true`, `auth.two_factor_verified_user_id = $user->id`, `auth.two_factor_verified_at = now()->timestamp`.
- **Middleware `EnsureTwoFactorAuthenticated` (`two_factor.verified`)**:
  - Dipasang fail-closed di grup `web` (setelah `AuthenticateSession` & `EnforceAdminSessionLifetime`, sebelum `HandleInertiaRequests`) dan pada `routes/auth.php:31-38` (`confirm-password`, `PUT /password`).
  - Route allowlist yang dikecualikan saat pra-verifikasi 2FA: `two-factor.challenge`, `two-factor.verify`, `two-factor.setup`, `two-factor.enable`, `two-factor.confirm`, `two-factor.skip-grace`, `logout`, `clear-session-message`.
  - Kompatibilitas dengan `AuthenticateSession` dan `EnforceAdminSessionLifetime`: jika `AuthenticateSession` memutus sesi (ganti/reset sandi) atau idle `60m` / batas absolut `720m` habis, seluruh state session (`auth.two_factor_verified`) ikut terhapus sehingga sesi baru wajib melewati password + 2FA lagi.
- **Throttle Challenge & Lockout**:
  - Per `user_id|IP`: default `AUTH_2FA_MAX_ATTEMPTS=5` / `AUTH_2FA_DECAY_SECONDS=60`.
  - Per `IP` global: default `AUTH_2FA_IP_MAX_ATTEMPTS=30` / `60s`.
  - Pesan error seragam (`"Kode autentikasi tidak valid."`) dan lockout memakai `trans('auth.throttle')`; kegagalan beruntun & lockout dicatat di `activity('auth')` **tanpa menyimpan kode TOTP/recovery code**.

### 4.5 Step-Up Authentication Dua Tingkat (Keputusan Final 3 & 4)
Durasi jendela step-up pendek: **`AUTH_STEP_UP_TIMEOUT=300` detik (5 menit)**. Disimpan terpisah dalam session:
- **Tingkat 1 — `step.up:totp`** (`auth.step_up_totp_at`):
  - Jika user sudah aktif 2FA: wajib memasukkan **kode TOTP 6 digit segar** (memperbarui `two_factor_last_used_timestep` atomik juga!).
  - Jika user belum aktif 2FA (opt-in / dalam grace period): wajib **`current_password`**.
  - **Rute wajib `step.up:totp`**:
    - Semua mutasi role (`settings.roles.create/update/delete`),
    - Mutasi user biasa (`settings.users.create/update/delete` ketika bukan Super Admin),
    - `audit-log.clear`,
    - `admin.surat-pengajuan.destroy` & `destroy-legacy`,
    - Regenerasi / nonaktifkan 2FA milik sendiri (`two-factor.recovery-codes.regenerate`, `two-factor.disable`).
- **Tingkat 2 — `step.up:strict`** (`auth.step_up_strict_at`):
  - Wajib **Password saat ini + kode TOTP segar** (jika 2FA aktif; jika belum aktif 2FA saat grace, wajib password saat ini dan blokir/peringatkan untuk aktivasi).
  - **Rute wajib `step.up:strict`**:
    - `backup.download`, `backup.delete`, dan `backup.restore` ([routes/tenant/admin.php:110-112](../../routes/tenant/admin.php#L110-L112)),
    - Membuat/mengubah/menghapus akun **Super Admin** (baik role target saat ini maupun role baru bernilai `Super Admin` di `SettingsController`),
    - **Reset 2FA pengguna lain** (`settings.users.reset-2fa`).

### 4.6 Rollout, Pemulihan Darurat, & Runbook Operasional (Keputusan Final 2, 5, 10)
- **Rollout (Tanpa Kill-Switch `TWO_FACTOR_ENABLED`)**:
  - `TWO_FACTOR_ENFORCED=false` (default awal; fitur aktif opt-in di profil, seluruh kode & rute jalan).
  - `TWO_FACTOR_GRACE_DAYS=7`: saat `TWO_FACTOR_ENFORCED=true`, user yang belum mengonfirmasi 2FA diarahkan ke `/two-factor/setup` dengan jendela masa tenggang 7 hari (bisa menunda sementara dalam masa tenggang, dan wajib selesai setelah melewati grace deadline). Berlaku wajib untuk **semua pengguna panel termasuk `Kepala Desa` & `Viewer`**.
  - Tidak ada fitur *"ingat perangkat"*.
- **Pemulihan**:
  - **Admin Reset (`POST /settings/users/{user}/reset-2fa`)**: hanya **Super Admin** (`Gate::authorize('users.edit')` + `isSuperAdmin($actor)` + `step.up:strict`), dilarang mereset diri sendiri via jalur admin, menghapus kolom `two_factor_*` target, mencabut seluruh sesi target via `SessionRevocationService::revokeAllSessionsForUser($user)`, mencatat `activity('rbac')` & `activity('auth')`.
  - **CLI Darurat (`php artisan user:reset-2fa {email}`)**: hanya CLI server interaktif (`$this->input->isInteractive()`, tolak `--no-interaction`), verifikasi target & konfirmasi, hapus `two_factor_*` target, putus seluruh sesi DB target, catat `activity('rbac')`.
  - Rollback kode darurat dilakukan via git tag rilis sebelumnya (`v2.4.x`), **bukan** lewat env kill-switch.
- **Runbook Operasional Desa (Wajib)**:
  1. **Minimal dua (2) akun `Super Admin`** aktif yang dipegang oleh **dua orang berbeda** di pemerintahan desa (mencegah titik kegagalan tunggal).
  2. **Recovery code dicetak / dicatat di kertas**, dimasukkan ke amplop tersegel, dan disimpan di brankas fisik / lokasi aman perangkat desa (tidak di grup WhatsApp atau file cloud publik).
  3. **Satu ponsel/perangkat autentikator per akun** — dilarang berbagi satu akun operator/admin oleh banyak staf; setiap petugas memiliki akun masing-masing sesuai RBAC.
  4. Pastikan jam server VM/container selalu sinkron NTP (`chrony`/`systemd-timesyncd`) dan salinan `APP_KEY` tersimpan aman di luar server.

### 4.7 Event Audit Log
Dicatat ke `activity('auth')` / `activity('rbac')` tanpa secret/OTP/recovery code/password:
`two_factor_setup_started`, `two_factor_enabled`, `two_factor_disabled`, `two_factor_recovery_regenerated`, `two_factor_failed`, `two_factor_locked`, `two_factor_recovery_used`, `two_factor_step_up_confirmed`, `two_factor_reset_by_admin`, `two_factor_reset_cli`.

### 4.8 UI Inertia React & Kepatuhan CSP Nonce-Only
- `Auth/TwoFactorChallenge.jsx`, `Auth/TwoFactorSetup.jsx` (`<img src={qrDataUri} />` SVG + salin manual secret + tampilkan 8 recovery code sekali + download `.txt`), `Auth/ConfirmStepUp.jsx` (mendukung mode `totp` & mode `strict` password+TOTP), dan kartu pengelolaan 2FA di Profil + tombol `Reset 2FA` khusus Super Admin di [Settings/Index.jsx](../../resources/js/Pages/Tenant/Settings/Index.jsx).
- Bebas inline `<script>`, bebas `eval`, bebas `dangerouslySetInnerHTML`, 100% kompatibel dengan [CspNonceMiddleware.php](../../app/Http/Middleware/CspNonceMiddleware.php).

---

## 5. Skema Database, Route, & Urutan Commit (8 Commit Kecil)

- **Migrasi `users`** (semua `nullable`, rollback `dropColumn` ke-5 kolom):
  - `two_factor_secret` (`text`, terenkripsi, `$hidden`)
  - `two_factor_recovery_codes` (`text`, JSON array hash, `$hidden`)
  - `two_factor_confirmed_at` (`timestamp`)
  - `two_factor_last_used_timestep` (`unsignedBigInteger`, `$hidden`)
  - `two_factor_grace_until` (`timestamp`)
- **Urutan 8 Commit Kecil pada `feat/two-factor`**:
  1. `feat(2fa): add users two-factor migration, User hidden/casts, Inertia allowlist, and config` (migrasi, `User::$hidden`, `HandleInertiaRequests` field eksplisit, `config/auth.php` + `.env.example`, test serialisasi Inertia & bukti `APP_PREVIOUS_KEYS`)
  2. `feat(2fa): implement TwoFactorService with atomic timestep/recovery and SVG QR` (`Google2FA`, `chillerlan/php-qrcode` `QRMarkupSVG`, transaksi atomik & `lockForUpdate`, test service + konkurensi)
  3. `feat(2fa): enforce TwoFactorChallenge flow, fail-closed middleware, and close bypasses` (`EnsureTwoFactorAuthenticated` pada `web` + `routes/auth.php:31-38`, pindahkan `contact-messages/notifications` dari `routes/api.php:137` ke `routes/tenant/pelayanan.php`, `TwoFactorChallengeController`, throttle ganda + audit, test challenge/bypass/sesi)
  4. `feat(2fa): add TwoFactorSetup enrollment, grace period rollout, and profile management` (`TwoFactorSetupController`, `TwoFactorRecoveryCodeController`, test opt-in, grace deadline, semua role termasuk `Kepala Desa`)
  5. `feat(2fa): add two-tier step-up authentication middleware and enforcement` (`EnsureRecentStepUpMiddleware` `step.up:totp` & `step.up:strict`, `StepUpConfirmationController`, pasang pada backup, mutasi `settings.users.*`/`settings.roles.*`, `audit-log.clear`, hapus surat, kelola 2FA, + test)
  6. `feat(2fa): add Super Admin reset-2fa endpoint and emergency user:reset-2fa CLI` (`SettingsController@resetUserTwoFactor` + `ResetUserTwoFactorCommand` interaktif + test)
  7. `feat(2fa-ui): add Inertia React pages for 2FA challenge, setup, step-up, and settings` (`TwoFactorChallenge.jsx`, `TwoFactorSetup.jsx`, `ConfirmStepUp.jsx`, `Settings/Index.jsx`, ESLint & `npm run build` + CSP nonce check)
  8. `chore(release): v2.5.0` (`VERSION`, `CHANGELOG.md`, `docs/COMPATIBILITY.md`, runbook operasional di `docs/runbooks/two-factor.md` / `docs/design/two-factor.md`)

---

## 6. Risiko & Rollback
- **Risiko Lockout**: diatasi dengan rollout awal `TWO_FACTOR_ENFORCED=false`, grace window 7 hari saat enforcement nyala, minimal 2 akun Super Admin beda orang, cetak recovery code, NTP server, pencadangan `APP_KEY` + dukungan `APP_PREVIOUS_KEYS`, dan perintah darurat server `php artisan user:reset-2fa`.
- **Rollback**: Tanpa kill-switch env—rollback dilakukan dengan mengembalikan kode ke tag rilis `v2.4.x` (`git revert`) diikuti `php artisan optimize:clear` dan `npm run build` (kolom DB `two_factor_*` bersifat nullable sehingga aman, atau `migrate:rollback --step=1` bila tidak dilanjutkan).
