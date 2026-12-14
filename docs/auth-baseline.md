# Baseline Autentikasi & Gerbang Pra-2FA (`sistem-desa-cibatu`)

Dokumen ini merupakan hasil pengukuran Fase 1 (**tanpa perubahan perilaku kode aplikasi**) pada branch `chore/auth-hardening` (berbasis `main` @ `2507c8b` / `v2.3.1`). Setiap klaim diberi label:
- **`[Terbukti]`**: diverifikasi langsung dari berkas sumber (`file:baris`) atau output perintah/pengujian aktual.
- **`[Belum terbukti]`**: bergantung pada nilai `.env` / infrastruktur server produksi yang tidak dapat diinspeksi langsung dari repo.
- **`[Kurang]`**: kontrol keamanan yang tidak tersedia atau tidak memadai pada implementasi saat ini.

---

## 1. Alur Login Nyata & Manajemen Sesi

1. **Route, Controller/FormRequest & Middleware** `[Terbukti]`:
   - `GET /login` (`name: login`): `routes/auth.php:11-12` (`web`, `guest`) → `AuthenticatedSessionController::create()` ([AuthenticatedSessionController.php:20-28](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Auth/AuthenticatedSessionController.php#L20-L28)).
   - `POST /login`: `routes/auth.php:14` (`web`, `guest`, `recaptcha`) → `AuthenticatedSessionController::store()` memakai `LoginRequest` ([LoginRequest.php:14-103](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Requests/Auth/LoginRequest.php#L14-L103)). Middleware `recaptcha` (`VerifyRecaptcha.php:20`) dilewati bila `services.recaptcha.enabled` bernilai `false`.
   - `POST /logout` (`name: logout`): `routes/web.php:42` (`web`, `auth`) → `AuthenticatedSessionController::destroy()`.
   - Grup middleware `web` (`bootstrap/app.php:50-56`) memuat `CaptureActivityLogData`, `CspNonceMiddleware`, `AdminSecurityMiddleware`, `HandleInertiaRequests`, dan `PreserveIndexFiltersMiddleware`, serta **belum** memuat `AuthenticateSession` maupun middleware *idle timeout* admin `[Kurang]`.
2. **Throttle (Kunci, Batas & Kebocoran)** `[Terbukti]` / `[Kurang]`:
   - `LoginRequest::throttleKey()` (`L101`) memakai `Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip())`.
   - `LoginRequest::ensureIsNotRateLimited()` (`L80`) membatasi maksimal **5 kali** per kombinasi `email|ip` dengan decay default 60 detik (`RateLimiter::hit($this->throttleKey())`).
   - **Kekurangan `[Kurang]`**: Tidak ada rate limiter **per-IP global**, sehingga penyerang dari 1 IP dapat melakukan *password spraying* terhadap ratusan email tanpa terblokir (dibuktikan oleh `AuthBaselineCharacterizationTest::test_login_throttle_is_scoped_to_email_plus_ip_only_allowing_password_spraying`).
   - Kegagalan login hanya ditulis ke `Log::warning('Failed login attempt', ...)` (`LoginRequest.php:48-53`) tanpa dicatat ke tabel audit log (`activity_log`) `[Kurang]`.
3. **Pesan Error** `[Terbukti]` / `[Kurang]`:
   - Gagal kredensial → `trans('auth.failed')`; gagal throttle → `trans('auth.throttle')` (pesan berbeda dengan `auth.failed`).
   - `LoginRequest::rules()` (`L33`) menerapkan `'password' => ['required', 'string', 'min:8', 'max:255']` yang membocorkan panjang minimal ke penyerang bila password kurang dari 8 karakter, sebelum `Auth::attempt()` dijalankan `[Kurang]`.
4. **Regenerasi Sesi saat Login & Invalidasi saat Logout** `[Terbukti]`:
   - `AuthenticatedSessionController::store()` (`L41`) memanggil `$request->session()->regenerate()`.
   - `AuthenticatedSessionController::destroy()` (`L61-66`) memanggil `Auth::guard('web')->logout()`, `$request->session()->invalidate()`, dan `$request->session()->regenerateToken()`.
   - Dibuktikan oleh `AuthBaselineCharacterizationTest::test_login_regenerates_session_and_logout_invalidates_and_rotates_token` dan `AuthenticationTest`.
5. **Remember-Me** `[Terbukti]` / `[Kurang]`:
   - Aktif untuk seluruh admin (`LoginRequest.php:46`: `$this->boolean('remember')`; UI [Login.jsx:203-213](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/resources/js/Pages/Auth/Login.jsx#L203-L213) menampilkan checkbox *Ingat saya*), dibuktikan oleh `test_login_remember_me_is_currently_enabled_and_sets_remember_cookie` `[Kurang]`.
6. **Masa Sesi & Idle Timeout** `[Terbukti]` / `[Kurang]`:
   - `config/session.php:35,37`: `lifetime = (int) env('SESSION_LIFETIME', 30)` menit (`.env.example:41` menulis `120`), `expire_on_close = false`.
   - Tidak ada mekanisme *idle timeout* terpisah untuk pengguna admin terautentikasi di middleware (`test_session_cookie_defaults_and_absence_of_idle_timeout_middleware`) `[Kurang]`.
7. **Atribut Cookie per Environment** `[Terbukti]` / `[Belum terbukti]`:
   - `config/session.php:50,172,185,202,215`: `encrypt = true`, `secure = true`, `http_only = true`, `same_site = 'strict'`, `partitioned = false` (dikendalikan env, tanpa percabangan `app()->environment()`).
   - `.env.example:45-46` menulis `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax` (tidak konsisten dengan default `'strict'` di `config/session.php`).
   - Nilai aktual `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_SECURE_COOKIE`, dan `SESSION_SAME_SITE` pada server produksi **`[Belum terbukti]`** dari repo ini.

---

## 2. Kebijakan Password Saat Ini

- **`Password::defaults()`** `[Terbukti]` / `[Kurang]`: Tidak dikonfigurasi di [AppServiceProvider.php](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Providers/AppServiceProvider.php) maupun [AuthServiceProvider.php](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Providers/AuthServiceProvider.php). Aplikasi memakai default Laravel: **minimal 8 karakter**, tanpa pemeriksaan *uncompromised*.
- **Peta Jalur Pembuatan & Perubahan Password**:

| Jalur | Lokasi (`file:baris`) | Memakai `Password::defaults()`? | Aturan Sekarang & Catatan |
| :--- | :--- | :--- | :--- |
| Profil ubah password (`PATCH /profile/password`) | [ProfileController.php:47](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Tenant/ProfileController.php#L47) | Ya | `['required', Password::defaults(), 'confirmed']` (saat ini hanya min 8) |
| Breeze ubah password (`PUT /password`) | [PasswordController.php:20](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Auth/PasswordController.php#L20) | Ya | `['required', Password::defaults(), 'confirmed']` (saat ini hanya min 8) |
| Reset password (`POST /reset-password`) | [NewPasswordController.php:42](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Auth/NewPasswordController.php#L42) | Ya | `['required', 'confirmed', Rules\Password::defaults()]` (saat ini hanya min 8) |
| Admin buat user (`POST /settings/users`) | [SettingsController.php:131](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Tenant/Admin/SettingsController.php#L131) | **Tidak `[Kurang]`** | `'required|min:8|confirmed'` (menerima `"12345678"`, terbukti via test) |
| Admin ubah user (`PUT /settings/users/{user}`) | [SettingsController.php:64-65](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Tenant/Admin/SettingsController.php#L64-L65) | **Tidak `[Kurang]`** | `'nullable|min:8'` & `'nullable|same:password'` |
| Registrasi publik (nonaktif/404) | [RegisteredUserController.php:36](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Auth/RegisteredUserController.php#L36) | Ya | Tidak memiliki route di `routes/auth.php`, tetapi file controller masih ada |
| Legacy `UserController` (tidak dirutekan) | [UserController.php:53,105](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Tenant/Admin/UserController.php#L53) | **Tidak `[Kurang]`** | Tidak terdaftar di `routes/`; masih memakai `'min:8|confirmed'` |
| Seeder akun dev/admin | [RolesAndPermissionsSeeder.php:74-105](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/database/seeders/RolesAndPermissionsSeeder.php#L74-L105) | **Tidak `[Kurang]`** | Password literal lemah 8 karakter (`Hash::make(...)`) |

---

## 3. Reset Password

1. **Masa Berlaku Token & Throttle** `[Terbukti]`:
   - `config/auth.php:99-100`: `expire = 60` menit, `throttle = 60` detik pada broker `users`.
   - `routes/auth.php:19-28`: rute `POST /forgot-password` dan `POST /reset-password` memakai middleware `guest` + `recaptcha.forgot`/`recaptcha.reset` **tanpa route-level `throttle:`**; `RecaptchaForgotPasswordMiddleware.php:24` & `RecaptchaResetPasswordMiddleware.php:24` juga bypass saat `local`/`testing` atau `app.debug=true`.
2. **Kebocoran Keberadaan Akun (*Account Enumeration*)** `[Terbukti]` / `[Kurang]`:
   - `PasswordResetLinkController::store()` (`L42-45`): membedakan status sukses (`passwords.sent`) vs error validasi (`passwords.user`), dibuktikan oleh `test_password_reset_leaks_user_existence`.
   - `NewPasswordController::store()` (`L67-70`): secara eksplisit membedakan `'Email tidak ditemukan.'` (`Password::INVALID_USER`) vs `'Token reset password tidak valid atau sudah digunakan.'` (`Password::INVALID_TOKEN`), dibuktikan oleh `test_password_reset_leaks_user_existence`.
3. **Pembatalan Sesi Lain Setelah Reset / Ganti Password** `[Terbukti]` / `[Kurang]`:
   - `ProfileController::updatePassword()` (`L50-54`) dan `PasswordController::update()` (`L23-27`) hanya meng-update kolom `password` tanpa `logoutOtherDevices()`, tanpa rotasi `remember_token`, dan tanpa menghapus sesi aktif lain.
   - `NewPasswordController::store()` (`L51-54`) merotasi `remember_token`, namun karena `AuthenticateSession` tidak terpasang di grup `web` (`bootstrap/app.php:50-56`) dan baris pada tabel `sessions` tidak dihapus, sesi perangkat lain tetap aktif (dibuktikan oleh `test_password_update_does_not_invalidate_other_sessions`).
   - `SettingsController::updateUser()` (`L89-93`) saat mengubah password pengguna lain juga tidak mencabut sesi aktif target.

---

## 4. Seeder dan Akun Bawaan

- **`RolesAndPermissionsSeeder.php:70-119`** `[Terbukti]` / `[Kurang]`: membuat 6 akun (`superadmin@desacibatu.com`, `admin@desacibatu.com`, `sekretaris@desacibatu.com`, `staf@desacibatu.com`, `kepaladesa@desacibatu.com`, `viewer@desacibatu.com`) dengan password literal lemah yang sama (8 karakter).
- **Guard `APP_ENV=production`** `[Terbukti]` / `[Kurang]`: `DatabaseSeeder.php:15-17` tetap memanggil `RolesAndPermissionsSeeder::class` di lingkungan `production`, dan `RolesAndPermissionsSeeder` tidak menolak berjalan di `production` (dibuktikan oleh `test_seeder_runs_in_production_and_creates_default_users_with_literal_password`).
- **Migrasi, Factory & Command** `[Terbukti]`:
  - `database/migrations/*`: tidak ada migrasi yang menyisipkan akun user maupun password.
  - `database/factories/UserFactory.php:31`: menyetel password dummy default `'password'` untuk kebutuhan unit/feature test (factory bukan seeder produksi).
  - `app/Console/Commands/*`: belum tersedia perintah Artisan untuk membuat akun Super Admin produksi (`user:create-super-admin`).

---

## 5. Pintu Lain (Backdoor, Debug Route, Token, Endpoint CSRF)

- **Route Debug / Impersonasi / Passwordless Login** `[Terbukti]`:
  - Pemindaian `php artisan route:list --json` dan pencarian `Auth::login(`, `Auth::loginUsingId`, `createToken` pada `app/` & `routes/` mengonfirmasi **tidak ada** route `/telescope`, `/horizon`, `/tinker`, `/_ignition`, impersonasi, Sanctum token, maupun route login tanpa password.
  - Route `/register` dan `/verify-email` mengembalikan **HTTP `404`** (`RegistrationTest`, `EmailVerificationTest`), meski berkas controller [RegisteredUserController.php](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Auth/RegisteredUserController.php) dan [UserController.php](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Tenant/Admin/UserController.php) masih ada di repositori (`RegisteredUserController::store` memanggil `Auth::login($user)` jika suatu saat dirutekan kembali).
- **Endpoint CSRF API Publik (`GET /api/v1/csrf-token`)** `[Terbukti]` / `[Kurang]`:
  - [routes/api.php:163-168](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/routes/api.php#L163-L168) mengekspos `GET /api/v1/csrf-token` secara publik (`middleware(['throttle:60,1'])`) tanpa autentikasi maupun `proxy.signature.v2`. Karena grup middleware `api` bersifat stateless tanpa session, `csrf_token()` mengembalikan `null` — endpoint ini peninggalan skema lama dan layak dihapus/dikunci.
- **Endpoint `/clear-cache` & `/clear-optimization-cache`** `[Terbukti]`:
  - [routes/web.php:51-64](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/routes/web.php#L51-L64) dan [routes/tenant/admin.php:28-32](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/routes/tenant/admin.php#L28-L32) hanya mengecek `auth` (bukan permission khusus).

---

## 6. Tabel Ringkasan Kontrol → Status → Bukti

| Kontrol Keamanan | Status | Bukti |
| :--- | :--- | :--- |
| Regenerasi ID sesi saat login | **Memadai** `[Terbukti]` | [AuthenticatedSessionController.php:41](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Auth/AuthenticatedSessionController.php#L41); `AuthBaselineCharacterizationTest` PASS. |
| Invalidasi sesi & rotasi token saat logout | **Memadai** `[Terbukti]` | [AuthenticatedSessionController.php:62-66](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Auth/AuthenticatedSessionController.php#L62-L66); `AuthBaselineCharacterizationTest` PASS. |
| Registrasi & verifikasi email publik dinonaktifkan | **Memadai** `[Terbukti]` | [routes/auth.php:10-38](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/routes/auth.php#L10-L38); `RegistrationTest` & `EmailVerificationTest` PASS (catatan: file controller yatim masih ada). |
| Tidak ada route debug/tinker/telescope/impersonasi | **Memadai** `[Terbukti]` | `php artisan route:list --json` & grep `Auth::login` di `app/`. |
| Default konfigurasi cookie `http_only`, `encrypt`, `secure` | **Sebagian** `[Terbukti]` / `[Belum terbukti]` | [config/session.php:50,172,185,202](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/config/session.php#L50); `.env.example:41,46` berbeda (`120` & `lax`); nilai `.env` prod `[Belum terbukti]`. |
| Seeder akun admin dengan password literal berjalan di `production` | **Kurang (Kritis)** `[Terbukti]` | [RolesAndPermissionsSeeder.php:70-119](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/database/seeders/RolesAndPermissionsSeeder.php#L70-L119); `test_seeder_runs_in_production_and_creates_default_users_with_literal_password` PASS. |
| Kebijakan password lemah (8 karakter) & tidak terpusat | **Kurang (Tinggi)** `[Terbukti]` | [AppServiceProvider.php](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Providers/AppServiceProvider.php) tanpa `Password::defaults()`, [SettingsController.php:64,131](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Tenant/Admin/SettingsController.php#L64); `test_weak_8_char_passwords_are_currently_accepted_across_all_active_paths` PASS. |
| Sesi lain tidak dicabut saat ubah / reset password | **Kurang (Tinggi)** `[Terbukti]` | Tidak ada `AuthenticateSession` di [bootstrap/app.php:50-56](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/bootstrap/app.php#L50-L56) maupun `logoutOtherDevices`; `test_password_update_does_not_invalidate_other_sessions` PASS. |
| Throttle login hanya per `email|ip` (rentan *password spraying*), tanpa audit DB, pesan tidak seragam | **Kurang (Tinggi)** `[Terbukti]` | [LoginRequest.php:33,48-59,80,101](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Requests/Auth/LoginRequest.php#L33); `test_login_throttle_is_scoped_to_email_plus_ip_only_allowing_password_spraying` PASS. |
| Kebocoran akun pada lupa/reset password & tanpa throttle route | **Kurang (Sedang)** `[Terbukti]` | [PasswordResetLinkController.php:42-45](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Auth/PasswordResetLinkController.php#L42-L45), [NewPasswordController.php:67-70](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Controllers/Auth/NewPasswordController.php#L67-L70); `test_password_reset_leaks_user_existence` PASS. |
| Remember-me aktif & tidak ada *idle timeout* admin | **Kurang (Sedang)** `[Terbukti]` | [LoginRequest.php:46](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/app/Http/Requests/Auth/LoginRequest.php#L46), [Login.jsx:203-213](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/resources/js/Pages/Auth/Login.jsx#L203-L213); `test_login_remember_me_is_currently_enabled_and_sets_remember_cookie` PASS. |
| Pintu lama `GET /api/v1/csrf-token` terbuka publik & controller yatim | **Kurang (Rendah)** `[Terbukti]` | [routes/api.php:163-168](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/routes/api.php#L163-L168); `test_public_api_csrf_token_endpoint_is_accessible_without_auth_or_proxy_signature` PASS. |

---

## 7. Daftar Kekurangan Berurut Prioritas (Rencana Fase 2)

1. **[Kritis] Seeder Akun Default di Produksi (Poin 10)**:
   - Kunci pembuatan akun bawaan di `RolesAndPermissionsSeeder` hanya untuk `APP_ENV=local`/`testing` (menolak di `production` atau pakai guard eksplisit), dengan password dari `env` atau random acak yang ditampilkan sekali.
   - Tambah perintah Artisan `user:create-super-admin` (interaktif via `secret()`, tidak masuk riwayat shell, memakai `Password::defaults()`, dan tercatat di `activity('rbac')`).
2. **[Tinggi] Kebijakan Password Terpusat (`Password::defaults`) (Poin 7)**:
   - Konfigurasi `Password::defaults()` terpusat di `AppServiceProvider`: minimal 12 karakter, tanpa aturan kompleksitas wajib, tanpa rotasi berkala, serta `uncompromised()` dikendalikan env (`AUTH_PASSWORD_UNCOMPROMISED`, default `false` di `local`/`testing`, dapat diaktifkan `true` di produksi) dengan pesan validasi bahasa Indonesia yang jelas.
   - Terapkan `Password::defaults()` di **semua jalur**: `ProfileController::updatePassword`, `PasswordController::update`, `NewPasswordController::store`, `SettingsController::createUser`, `SettingsController::updateUser`, dan `user:create-super-admin`.
3. **[Tinggi] Throttle Login Multi-Dimensi, Audit DB, Pesan Seragam, Nonaktif Remember-Me & Idle Timeout Admin (Poin 8)**:
   - Throttle per kombinasi `email|ip` **dan** per `ip` global (nilai limit/decay dapat diatur env), lockout sementara, pesan gagal seragam (hapus `min:8` di `LoginRequest::rules()`), serta catat kegagalan/lockout ke Spatie `activity('auth')` tanpa menyimpan password.
   - Pastikan regenerasi sesi saat login & invalidasi + rotasi CSRF token saat logout.
   - Matikan *remember-me* untuk panel admin (abaikan `$this->boolean('remember')` di backend dan hapus checkbox di `Auth/Login.jsx`).
   - Tambahkan middleware *idle timeout* sesi admin (default 60 menit, dapat diatur env `ADMIN_IDLE_TIMEOUT_MINUTES`) yang me-logout & membatalkan sesi saat melebihi batas tidak aktif.
4. **[Tinggi] Invalidasi Sesi Lain saat Ganti/Reset Password & Anti-Enumerasi Reset Password (Poin 9)**:
   - Aktifkan `Illuminate\Session\Middleware\AuthenticateSession` pada grup `web` + panggil `Auth::logoutOtherDevices(...)` / hapus sesi aktif user lain & rotasi `remember_token` pada `ProfileController::updatePassword`, `PasswordController::update`, `NewPasswordController::store`, serta hapus sesi target saat `SettingsController::updateUser` mengubah password user lain.
   - Perpendek masa berlaku token reset password (`config/auth.php`: mis. 15–30 menit, dapat diatur env `AUTH_PASSWORD_RESET_EXPIRE`), tambahkan route-level `throttle:`, dan seragamkan respons `PasswordResetLinkController` & `NewPasswordController` agar tidak membocorkan keberadaan email.
5. **[Rendah–Sedang] Tutup Pintu Lama (Poin 11)**:
   - Hapus route `GET /api/v1/csrf-token` dari `routes/api.php` (sudah tidak terpakai pada `CIBATU-PROXY-V2`) dan hapus controller yatim `UserController` & `RegisteredUserController` yang tidak dirutekan (atau kunci akses `/clear-cache` & `/clear-optimization-cache` dengan permission `settings.manage`).
