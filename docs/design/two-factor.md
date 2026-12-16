# Dokumen Desain Implementasi 2FA (TOTP) Panel Admin

- **Status**: Draft Desain (Menunggu Persetujuan Pemilik Proyek — *belum ada perubahan kode, dependensi, maupun database*)
- **Branch Desain**: `docs/2fa-design` (berbasis `main` @ `975adf18ef4074f0eb88030f328f3bc98d85453c` / `v2.4.0`)
- **Lingkup**: Autentikasi Dua Faktor berbasis **TOTP (RFC 6238)** untuk seluruh pengguna panel admin Laravel 12 + Inertia React 19 (tidak berlaku bagi API publik portal warga).
- **Standar Bukti**: `[Terbukti]` = diverifikasi langsung dari berkas/perintah pada repo ini; `[Belum terbukti]` = bergantung pada runtime produksi atau uji manual; `[Asumsi]` = keputusan desain/inferensi yang diusulkan.

---

## 1. Kondisi Saat Ini & Pembaruan Baseline (`v2.4.0`)

Dokumen baseline sebelumnya ([docs/auth-baseline.md](../auth-baseline.md)) mengukur kondisi pada `v2.3.1`. Setelah Batch 5 (**`v2.4.0`**) di-merge ke `main` (`975adf1`), kondisi nyata alur autentikasi saat ini adalah sebagai berikut:

| Komponen | Kondisi Aktual (`main` @ `975adf1` / `v2.4.0`) | Bukti (`file:baris`) |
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

## 2. Evaluasi Pustaka TOTP & QR (Tanpa Instalasi)

Lingkungan server/lokal saat ini: **PHP `8.4.27`** (`php -v`), **Laravel Framework `^12.77.0`** (`composer.json:19`). `[Terbukti]`

### 2.1 Audit Dependensi Saat Ini (`composer audit`)
Pada `2026-12-16`, `composer audit` melaporkan **32 advisory baru** (dipublikasikan `2026-12-16T08:12:16+00:00`) yang memengaruhi 8 paket `symfony/*` (`dom-crawler`, `error-handler`, `html-sanitizer`, `http-foundation`, `http-kernel`, `mailer`, `mime`, `routing`), namun **0 advisory** pada seluruh paket TOTP/QR yang terpasang (`pragmarx/google2fa-laravel`, `pragmarx/google2fa`, `pragmarx/google2fa-qrcode`, `chillerlan/php-qrcode`, `simplesoftwareio/simple-qrcode`) `[Terbukti]`. *(Catatan: patch advisory `symfony/*` tersebut sebaiknya ditangani di batch patch dependensi terpisah sebelum rilis produksi).*

### 2.2 Perbandingan Kandidat Pustaka TOTP

| Kandidat | Status di Repo | Versi Terpasang / Terbaru & Rilis | Kompatibilitas PHP 8.4 & Laravel 12 | Status Rawat & Audit | Rekomendasi |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **`pragmarx/google2fa-laravel`** (+ `pragmarx/google2fa`) | **Sudah terpasang** di `composer.json:25` (belum dipakai) `[Terbukti]` | Terpasang `v3.0.1` (rilis `2026-03-17`, terbaru); inti `google2fa` terpasang `v8.0.3` (`2024-09-05`), terbaru `v9.1.0` (`2026-08-15`) `[Terbukti]` | `laravel/framework ^6..^13` (mendukung Laravel 12) & PHP `>=7.0` / `^8.0` (berjalan di PHP 8.4) `[Terbukti]` | Dirawat aktif (rilis 2026), **0 advisory** di `composer audit`. Menyediakan `verifyKeyNewer()` untuk anti-replay timestep `[Terbukti]` | **DIPILIH** *(opsional hapus/lepas `pragmarx/google2fa-qrcode` bila memakai `chillerlan/php-qrcode` langsung; tetap pakai `google2fa` / `google2fa-laravel`)*. |
| **`spomky-labs/otphp`** | Belum terpasang `[Terbukti]` | Terbaru cabang `11.x` (`11.4.3` rilis `2026-05-31`, hingga `11.5.x`/`11.6.x`) `[Terbukti]` | PHP 8.4 didukung di CI (memakai `psr/clock`), independen dari versi Laravel `[Terbukti]` | Dirawat aktif `[Terbukti]`, tidak menambah advisory dari repo saat ini *(belum diaudit pasca-instal)* | Alternatif bersih jika ingin lepas dari `pragmarx/*`; namun menambah paket baru padahal `google2fa-laravel` `v3.0.1` sudah terpasang dan siap pakai. |
| **`laravel/fortify`** | Belum terpasang `[Terbukti]` | Seri `v1.x` (`^1.21+`) `[Terbukti]` | Mendukung Laravel 12 (rilis Feb 2025+) `[Terbukti]` | Dirawat resmi Laravel `[Terbukti]` | **DITOLAK** — Fortify mengambil alih controller/route login, reset password, dan confirm password. Repo ini sudah memiliki `LoginRequest` kustom (dual throttle, HMAC audit, reCAPTCHA v3, nonaktif remember-me) & `NewPasswordController` kustom sehingga rawan bentrok dan duplikasi. |

**Pilihan TOTP**: Gunakan **`pragmarx/google2fa-laravel` (`v3.0.1`) / `PragmaRX\Google2FA\Google2FA`** yang sudah ada di `composer.json` `[Terbukti]`. Jika diinginkan pada fase implementasi, `pragmarx/google2fa` bisa di-bump minor/mayor ke `v9.1.0` bila `google2fa-laravel` mendukungnya, atau tetap memakai `v8.0.3` yang sudah teruji dengan `verifyKeyNewer($secret, $key, $oldTimestamp, $window)` di [Google2FA.php:500-516](../../vendor/pragmarx/google2fa/src/Google2FA.php#L500-L516).

### 2.3 Evaluasi Pustaka QR Terpasang

| Pustaka | Versi & Rilis | Pemakaian Saat Ini | Output & Keamanan | Keputusan |
| :--- | :--- | :--- | :--- | :--- |
| **`chillerlan/php-qrcode`** | `6.0.1` (rilis `2026-03-18`, terbaru, PHP `^8.2`) `[Terbukti]` | [SuratPengajuanService.php:15-160](../../app/Services/Pelayanan/SuratPengajuanService.php#L15-L160) `[Terbukti]` | Mendukung `QRMarkupSVG` (`data:image/svg+xml;base64,...` atau SVG lokal) sepenuhnya offline tanpa request pihak ketiga `[Terbukti]` | **DIPILIH** untuk render QR `otpauth://` sisi server sebagai data-URI `image/svg+xml` base64 di tag `<img>`. |
| **`simplesoftwareio/simple-qrcode`** | `4.2.0` (rilis `2021-02-08`) `[Terbukti]` | [BsreService.php:152](../../app/Services/BsreService.php#L152) `[Terbukti]` | `composer show` menandai **ABANDONED (`no longer maintained`)** `[Terbukti]` | **DITOLAK** untuk fitur baru (dan menjadi kandidat migrasi ke `chillerlan/php-qrcode` pada backlog kebersihan berikutnya). |

**Alasan Data-URI SVG Server-Side**: URI `otpauth://totp/...` berisi secret mentah akun. Membuat QR di server memakai `chillerlan\QRCode\QRCode` dengan `QRMarkupSVG` (menghasilkan `data:image/svg+xml;base64,...`) memastikan secret **tidak pernah** dikirim ke layanan eksternal, kompatibel dengan CSP `img-src 'self' data:` ([CspNonceMiddleware.php:56](../../app/Http/Middleware/CspNonceMiddleware.php#L56)), dan aman dirender di React via `<img src={qrDataUri} />` tanpa `dangerouslySetInnerHTML` (lolos aturan ESLint `react/no-danger`).

---

## 3. Audit Titik Bypass 2FA Potensial `[Terbukti]`

Setiap jalur berikut telah diperiksa pada repositori saat ini dan wajib ditutup/dikunci pada rancangan 2FA:

| Titik Potensial Bypass | Kondisi Sekarang | Bukti (`file:baris`) | Mitigasi Rancangan 2FA |
| :--- | :--- | :--- | :--- |
| **1. Route `auth` di `routes/auth.php` di luar grup `routes/web.php`** | `confirm-password` dan `PUT /password` berada dalam `Route::middleware('auth')` terpisah di `routes/auth.php`. Jika middleware 2FA hanya dipasang di `routes/web.php:37`, penyerang dengan password curian bisa mengganti password tanpa melewati 2FA! | [routes/auth.php:31-38](../../routes/auth.php#L31-L38) | Pasang middleware `two_factor.verified` pada grup `auth` di `routes/auth.php` (atau secara global pada grup `web` untuk user terautentikasi dengan allowlist rute khusus). |
| **2. Route API ber-`auth` di `routes/api.php`** | `GET /api/v1/contact-messages/notifications` memakai `['throttle:100,1', 'auth']` di luar `routes/web.php`. | [routes/api.php:137](../../routes/api.php#L137) | Wajibkan `two_factor.verified` (atau pindahkan ke endpoint web admin terproteksi) agar sesi pra-2FA tidak bisa membaca notifikasi pesan kontak. |
| **3. Sesi `LoginRequest` sudah login penuh (`auth()`) sebelum challenge** | `Auth::attempt()` langsung mengisi session guard `web`. Semua rute yang hanya mengecek `auth` (`/dashboard`, `/profile`, `/notifications/*`, modul `routes/tenant/*.php`) otomatis terbuka bila middleware 2FA terlupa pada satu grup rute. | [LoginRequest.php:47](../../app/Http/Requests/Auth/LoginRequest.php#L47), [routes/web.php:37-75](../../routes/web.php#L37-L75) | **Fail-closed**: Pasang middleware `EnsureTwoFactorAuthenticated` di grup `web` (tepat setelah `EnforceAdminSessionLifetime` dan sebelum `HandleInertiaRequests`) + whitelist eksplisit berdasarkan nama route (`['two-factor.*', 'logout', 'clear-session-message']`). `HandleInertiaRequests` juga menahan prop admin sensitif bila 2FA belum terverifikasi. |
| **4. Alur Reset Password** | `NewPasswordController::store()` tidak melakukan auto-login setelah reset (mengarahkan ke `login`), namun penyerang yang menguasai email tetap akan mencoba login dengan password baru. | [NewPasswordController.php:63-64](../../app/Http/Controllers/Auth/NewPasswordController.php#L63-L64) | Reset password **TIDAK boleh** menghapus atau menonaktifkan kolom `two_factor_*`; setelah reset, user tetap harus melewati challenge TOTP saat login. |
| **5. Remember-Me Cookie** | Sudah dimatikan (`Auth::attempt(..., false)` dan UI dihapus). | [LoginRequest.php:47](../../app/Http/Requests/Auth/LoginRequest.php#L47) | Tetap nonaktif; tidak ada fitur *"Ingat perangkat 30 hari"* pada tahap 1, dan middleware 2FA tetap memeriksa `session('auth.two_factor_verified')` walaupun cookie recaller disuntikkan. |
| **6. Impersonasi / Sesi Bersama** | Tidak ada fitur impersonasi maupun route login tanpa password di aplikasi. | `git grep Auth::login` di `app/` & `routes/` (`0` hasil impersonasi) | Dilarang menambah impersonasi tanpa pencabutan/re-verifikasi `two_factor_verified`; simpan `two_factor_verified_user_id` di session dan pastikan cocok dengan `$request->user()->id`. |
| **7. Perintah CLI & Seeder Pembuat User** | `user:create-super-admin` dan `RolesAndPermissionsSeeder` (`local`/`testing`) membuat user dengan `two_factor_confirmed_at = NULL`. | [CreateSuperAdminCommand.php](../../app/Console/Commands/CreateSuperAdminCommand.php), [RolesAndPermissionsSeeder.php](../../database/seeders/RolesAndPermissionsSeeder.php) | Akun baru tanpa 2FA tetap diarahkan ke halaman enrollment `/two-factor/setup` saat login pertama ketika `TWO_FACTOR_ENFORCED=true` (dikelola oleh kebijakan masa tenggang). |
| **8. API Publik & Proxy Signature V2** | `/api/v1/*`, `/api/proxy/v1/*`, `/verifikasi/surat/{token}`, `/peraturan-desa/{id}/download` bersifat publik atau `proxy.signature.v2` (tidak membuka sesi admin). | [routes/api.php](../../routes/api.php), [routes/web.php:16-23](../../routes/web.php#L16-L23) | Tidak membuka akses panel admin dan tidak terpengaruh sesi 2FA. |
| **9. Serialisasi Secret via Inertia Shared Props** | `HandleInertiaRequests` mem-pass `$request->user()` langsung ke browser pada setiap respons Inertia. | [HandleInertiaRequests.php:40-42](../../app/Http/Middleware/HandleInertiaRequests.php#L40-L42) | Kolom `two_factor_secret`, `two_factor_recovery_codes`, dan `two_factor_last_used_timestep` **wajib** masuk `User::$hidden` dan **tidak boleh** ada di `$fillable`, serta endpoint `SettingsController::index()` hanya mengirim boolean `two_factor_enabled`. |

---

## 4. Evaluasi & Koreksi Rancangan 2FA

### 4.1 Spesifikasi Kriptografi TOTP & Anti-Replay
- **Algoritma**: RFC 6238 TOTP — **HMAC-SHA-1**, **6 digit**, periode **30 detik**, toleransi waktu **±1 langkah** (`window = 1`, total 90 detik) demi kompatibilitas penuh dengan Google Authenticator, Microsoft Authenticator, Authy, Aegis, dan FreeOTP.
- **Perlindungan Replay Attack (Koreksi Race Condition)**:
  - Simpan `two_factor_last_used_timestep` (`unsignedBigInteger`, nullable) pada tabel `users`.
  - Verifikasi memakai `Google2FA::verifyKeyNewer($plainSecret, $code, $user->two_factor_last_used_timestep, 1)`.
  - **Koreksi penting**: Pembaruan `two_factor_last_used_timestep` **wajib atomik** di dalam transaksi database (`DB::transaction` dengan conditional update `User::where('id', $user->id)->where(fn ($q) => $q->whereNull('two_factor_last_used_timestep')->orWhere('two_factor_last_used_timestep', '<', $matchedTimestep))->update(['two_factor_last_used_timestep' => $matchedTimestep])` — jika affected rows = `0`, tolak!). Ini menutup celah *race condition* jika dua request dikirim paralel dengan kode 6-digit yang sama pada milidetik yang sama.
  - **Ketergantungan Jam Server**: Server VM/Docker **wajib** tersinkronisasi NTP (`chrony`/`systemd-timesyncd`). Pergeseran jam >30–60 detik akan menolak kode yang sah.

### 4.2 Penyimpanan Secret & Manajemen `APP_KEY`
- **Kolom Terenkripsi**: `two_factor_secret` disimpan terenkripsi dengan `Crypt::encryptString()` / Eloquent cast `'encrypted'` (AES-256-CBC + HMAC-SHA256 menggunakan `APP_KEY` di [config/app.php:110-112](../../config/app.php#L110-L112)).
- **Status Aktif Ganda (*Two-Stage Enrollment*)**:
  - Saat user mengklik "Aktifkan 2FA", secret sementara di-generate dan disimpan dengan `two_factor_confirmed_at = NULL`.
  - Challenge saat login **hanya** dipicu jika `two_factor_secret !== null && two_factor_confirmed_at !== null`. User yang membatalkan setup sebelum konfirmasi tidak akan terkunci.
- **Ketergantungan & Prosedur Perlindungan `APP_KEY`**:
  - **Risiko**: Mengubah atau merotasi `APP_KEY` di `.env` produksi tanpa menyertakan kunci lama di `APP_PREVIOUS_KEYS` ([config/app.php:114-118](../../config/app.php#L114-L118)) akan membuat seluruh `two_factor_secret` di database **gagal didekripsi (`DecryptException`)** dan mengunci semua akun 2FA.
  - **Prosedur Wajib**:
    1. Backup `APP_KEY` produksi terpisah di password manager / secret vault terenkripsi milik pengelola desa sebelum mengaktifkan 2FA.
    2. Jika harus merotasi `APP_KEY`, wajib memindahkan kunci lama ke `APP_PREVIOUS_KEYS=<kunci-lama>` lalu menjalankan perintah migrasi re-enkripsi secret sebelum kunci lama dihapus.
    3. Pastikan backup database terenkripsi (`BACKUP_ARCHIVE_PASSWORD`) tidak menyimpan `.env` (sudah dikecualikan di `v2.2.1`), sehingga `APP_KEY` tidak ikut bocor bersama dump SQL.

### 4.3 Recovery Codes (8 Kode Sekali Pakai)
- **Format**: **8 buah** kode masing-masing 10 karakter alfanumerik aman (huruf kapital non-ambigu tanpa `0/O/1/I`, format `XXXXX-XXXXX`, ~50 bit entropi per kode, dibangkitkan dengan `random_int()`).
- **Penyimpanan & Konsumsi**:
  - Ditampilkan **hanya satu kali** di layar setelah konfirmasi aktivasi awal atau regenerasi (disertai opsi unduh berkas `.txt` lokal).
  - Disimpan di `two_factor_recovery_codes` dalam bentuk **JSON array berisi hash** (`Hash::make($normalizedCodeWithoutDash)`).
  - Saat dipakai di challenge: lakukan perbandingan konstan atas hash dalam transaksi DB (`lockForUpdate()` pada row `users`), hapus tepat 1 hash yang cocok, simpan, lalu tandai `two_factor_verified` dan catat audit `two_factor_recovery_used`.
  - **Regenerasi**: Membuat 8 kode baru yang menggantikan seluruh kode lama; mewajibkan verifikasi ulang **step-up (password saat ini + 1 kode TOTP aktif)**.

### 4.4 Alur Login, Challenge, Middleware Fail-Closed, & Throttle
```text
POST /login (email + password + reCAPTCHA)
  │
  ├─► Kredensial valid ─► regenerate() session + set auth.authenticated_at
  │
  ├─► User punya 2FA aktif (two_factor_confirmed_at != null)?
  │     ├─► YA ─► set auth.two_factor_verified = false
  │     │         redirect -> GET /two-factor/challenge
  │     │           └─► POST /two-factor/challenge (TOTP atau Recovery Code)
  │     │                 └─► Validasi sukses ─► session()->regenerate()
  │     │                     set auth.two_factor_verified = true + verified_user_id + verified_at
  │     │                     redirect -> intended (/dashboard)
  │     └─► TIDAK ─► Cek kebijakan rollout (TWO_FACTOR_ENFORCED & grace deadline):
  │           ├─► Terlewati grace / enforced ketat ─► redirect wajib -> GET /two-factor/setup
  │           ├─► Masih dalam grace period ─► redirect -> GET /two-factor/setup (dengan opsi "Ingatkan nanti" sampai deadline)
  │           └─► Belum enforced ─► set auth.two_factor_passed_as_optional = true -> /dashboard (opsi aktifkan di Profil)
```
- **Middleware `EnsureTwoFactorAuthenticated`**:
  - Dipasang di grup `web` (setelah `AuthenticateSession` & `EnforceAdminSessionLifetime`, sebelum `HandleInertiaRequests`) **serta** pada rute `auth` non-web (`routes/api.php:137`).
  - Apabila `Auth::check()` bernilai `true` namun status 2FA sesi belum terpenuhi (termasuk bila `session('auth.two_factor_verified_user_id') !== $request->user()->id`):
    - Jika route bernama dalam allowlist (`two-factor.*`, `logout`, `clear-session-message`), izinkan.
    - Request JSON/XHR → kembalikan HTTP `403` / `423` (`Two-factor authentication required`).
    - Request web biasa → redirect ke `two-factor.challenge` (bila sudah aktif 2FA) atau `two-factor.setup` (bila wajib aktivasi karena grace habis).
- **Throttle & Lockout Challenge 2FA**:
  - Kunci per `user_id|IP`: default **`AUTH_2FA_MAX_ATTEMPTS=5`** per **`AUTH_2FA_DECAY_SECONDS=60`**.
  - Kunci per `IP` global: default **`AUTH_2FA_IP_MAX_ATTEMPTS=30`** per `60` detik.
  - Lockout mengembalikan pesan throttling standar (`trans('auth.throttle')`) dan menulis audit log `activity('auth')` (`event = two_factor_locked`) **tanpa** mencatat nilai kode TOTP atau recovery code.
- **Kompatibilitas dengan `AuthenticateSession` & `EnforceAdminSessionLifetime`**:
  - Flag `auth.two_factor_verified` hidup di **session aktif saja**.
  - Saat `AuthenticateSession` memutus sesi karena password diganti atau reset, seluruh data session ikut hilang → perangkat lain wajib login password + 2FA lagi.
  - Saat `EnforceAdminSessionLifetime` (`720` menit) atau idle timeout (`60` menit) memutus sesi, session di-invalidate → wajib login password + 2FA lagi pada sesi berikutnya.

### 4.5 Step-Up Authentication untuk Aksi Kritis (*Elevated Privileges*)
- **Koreksi terhadap `ConfirmablePasswordController` yang ada sekarang**:
  - Saat ini [ConfirmablePasswordController.php](../../app/Http/Controllers/Auth/ConfirmablePasswordController.php) hanya meminta password dan menyimpan `auth.password_confirmed_at` selama `1800` detik (30 menit), tanpa TOTP dan tidak terpasang di route backup/RBAC/audit/surat.
- **Usulan Mekanisme Step-Up Baru (`EnsureRecentStepUpMiddleware` / alias `step.up`)**:
  - Durasi validitas pendek: **`AUTH_STEP_UP_TIMEOUT=300` detik (5 menit)** disimpan pada `auth.step_up_confirmed_at`.
  - Endpoint konfirmasi: `GET/POST /confirm-step-up` (atau modal Inertia terintegrasi yang menembak `POST /confirm-step-up`).
  - **Metode verifikasi**:
    - Bila akun **sudah aktif 2FA**: wajib mengisi **kode TOTP saat ini** (atau password + kode TOTP jika disyaratkan pada aksi Super Admin; minimal TOTP untuk membuktikan kepemilikan faktor kedua pada detik eksekusi).
    - Bila akun **belum aktif 2FA** (masih dalam masa tenggang rollout): wajib mengisi **`current_password`**.
  - **Daftar Aksi Wajib `step.up`**:
    1. **Backup Download, Delete, & Restore** (`backup.download`, `backup.delete`, `backup.restore`) pada [routes/tenant/admin.php:110-112](../../routes/tenant/admin.php#L110-L112).
    2. **Mutasi Role/Permission & Manajemen Akun Super Admin** (`settings.roles.create/update/delete`, `settings.users.create/update/delete` di [routes/tenant/admin.php:22-27](../../routes/tenant/admin.php#L22-L27)). *(Pertimbangkan membatasi `step.up` di `users.*` untuk mutasi hak akses/Super Admin atau seluruh mutasi user agar admin tidak terganggu saat edit minor).*
    3. **Penghapusan / Pembersihan Log Audit** (`audit-log.clear` pada [routes/tenant/admin.php:101](../../routes/tenant/admin.php#L101)).
    4. **Penghapusan Pengajuan Surat** (`admin.surat-pengajuan.destroy` dan `destroy-legacy` pada [routes/tenant/pelayanan.php:38,60](../../routes/tenant/pelayanan.php#L38)).
    5. **Reset 2FA Pengguna Lain** (`settings.users.reset-2fa`) serta **Disable / Regenerasi Recovery Code** pada profil sendiri.

### 4.6 Rollout Bertahap, Masa Tenggang (*Grace Period*), & Prosedur Pemulihan Anti-Lockout
- **Konfigurasi Env (`config/auth.php` & `.env.example`)**:
  - `TWO_FACTOR_ENABLED=true` (fitur 2FA muncul di profil; bisa dimatikan darurat bila ada gangguan sistem).
  - `TWO_FACTOR_ENFORCED=false` (tahap awal opt-in → ubah ke `true` saat rollout wajib).
  - `TWO_FACTOR_GRACE_DAYS=7` (atau `TWO_FACTOR_GRACE_UNTIL` tanggal cutoff ISO, mis. `2026-12-31`).
- **Mekanisme Tanpa Lockout Mendadak**:
  - Saat `TWO_FACTOR_ENFORCED=true`, user lama yang belum memiliki `two_factor_confirmed_at` otomatis diberi jendela tenggang (`grace_until = COALESCE(two_factor_grace_until, enforcement_start + grace_days)`).
  - Pada login berikutnya, user langsung diarahkan ke `/two-factor/setup` dengan panduan QR + tombol lewati sementara (jika masa tenggang masih tersisa); begitu masa tenggang habis, tombol lewati hilang dan user wajib menyelesaikan setup 2FA terlebih dahulu sebelum mengakses panel (tidak terkunci, karena enrollment tetap terbuka setelah verifikasi password).
- **Pemulihan oleh Super Admin**:
  - Endpoint `POST /settings/users/{user}/reset-2fa` hanya untuk **Super Admin** (`Gate::authorize('users.edit')` + `$roleHierarchy->isSuperAdmin($actor)` + `step.up`), dilarang mereset diri sendiri lewat jalur ini (pakai profil/recovery code), wajib mengisi alasan singkat, menghapus `two_factor_*` target, memutus semua sesi target (`revokeAllSessionsForUser`), dan mencatat `activity('rbac')` + `activity('auth')`.
- **Perintah Darurat CLI (`php artisan user:reset-2fa {email}`)**:
  - Interaktif wajib (`$this->input->isInteractive()`, tolak `--no-interaction`), mencari user, menampilkan nama/role, meminta konfirmasi (`$this->confirm(...)`), membersihkan seluruh kolom `two_factor_*`, memanggil `SessionRevocationService::revokeAllSessionsForUser($user)`, dan mencatat `activity('rbac')`.
- **SOP Tertulis Bila Satu-Satunya Super Admin Kehilangan Perangkat & Recovery Code**:
  1. Verifikasi identitas pemegang akun secara luring (Kepala Desa / Sekretaris Desa) dan buat catatan insiden.
  2. Administrator infrastruktur SSH ke server/container produksi dan jalankan:
     `php artisan user:reset-2fa <email-super-admin>` (konfirmasi interaktif).
  3. Pemegang akun login kembali dengan password + enrollment ulang 2FA baru (dan menyimpan 8 recovery code baru secara luring).
  4. *(Jika sekaligus lupa password + email reset tidak dapat diakses)*: jalankan `php artisan user:create-super-admin "<Nama>" "<email-cadangan>"`, gunakan akun baru untuk pemulihan/reset akun lama via CLI/UI, lalu nonaktifkan/hapus akun cadangan setelah selesai.

### 4.7 Event Audit Log
Semua dicatat ke `activity('auth')` / `activity('rbac')` dengan `causer_id`, `target_user_id`, `ip`, `occurred_at`, **tanpa menyimpan secret TOTP, kode 6 digit, recovery code mentah, maupun password**:
- `two_factor_setup_started` (`auth`)
- `two_factor_enabled` (`auth`)
- `two_factor_disabled` (`auth`)
- `two_factor_recovery_regenerated` (`auth`)
- `two_factor_failed` (`auth`)
- `two_factor_locked` (`auth`)
- `two_factor_recovery_used` (`auth`)
- `two_factor_step_up_confirmed` (`auth`)
- `two_factor_reset_by_admin` (`rbac` & `auth`)
- `two_factor_reset_cli` (`rbac`)

### 4.8 Desain UI Inertia React & Kepatuhan CSP
1. **`Auth/TwoFactorChallenge.jsx`**: Input 6-digit OTP (`inputMode="numeric"`, `autoComplete="one-time-code"`), toggle ke input Recovery Code (`XXXXX-XXXXX`), tombol Logout agar user bisa keluar jika salah akun, dan pesan error seragam (`"Kode autentikasi tidak valid."`).
2. **`Auth/TwoFactorSetup.jsx`**: Halaman onboarding saat login (atau komponen bersama yang dipakai di Settings Tab Profil) menampilkan:
   - QR Code via `<img src={qrDataUri} />` (SVG data-URI dari `chillerlan/php-qrcode`).
   - Tombol tampil/salin secret Base32 manual untuk aplikasi yang tidak bisa scan QR.
   - Input konfirmasi 6-digit TOTP pertama untuk mengaktifkan 2FA.
   - Tampilan **satu kali** daftar 8 Recovery Code dengan tombol salin & unduh `.txt`.
3. **`Auth/ConfirmStepUp.jsx`**: Menggantikan/melengkapi `ConfirmPassword.jsx` dengan opsi input kode TOTP (bila 2FA aktif) atau password (bila belum aktif).
4. **Tab Profil & Manajemen User di [Settings/Index.jsx](../../resources/js/Pages/Tenant/Settings/Index.jsx)**:
   - Kartu status 2FA pribadi (Aktifkan / Nonaktifkan / Lihat atau Regenerasi Recovery Code dengan dialog step-up).
   - Pada daftar pengguna (khusus `Super Admin`), badge status `2FA Aktif` / `Belum Aktif` + tombol aksi `Reset 2FA`.
5. **Kepatuhan CSP Nonce-Only**: Seluruh komponen React murni menggunakan handler JSX/Vite bundle ber-nonce dari `app.blade.php`, tidak memakai inline `<script>`, tidak memakai `eval`, dan merender QR lewat `<img src="data:image/svg+xml;base64,..." />` yang diizinkan oleh `img-src 'self' data:` tanpa `dangerouslySetInnerHTML`.

---

## 5. Skema Database yang Diusulkan (1 Migrasi Tambahan pada `users`)

Tabel `users` ([0001_01_01_000000_create_users_table.php:14-22](../../database/migrations/0001_01_01_000000_create_users_table.php#L14-L22)) akan ditambah kolom nullable berikut (tanpa mengubah atau merusak kolom eksisting):

| Kolom | Tipe (`Blueprint`) | Nullable / Default | Fungsi & Catatan Keamanan |
| :--- | :--- | :--- | :--- |
| `two_factor_secret` | `text` | `nullable` (`null`) | Menyimpan secret Base32 **terenkripsi** (`Crypt::encryptString` / `'encrypted'`). Masuk `$hidden`. |
| `two_factor_recovery_codes` | `text` | `nullable` (`null`) | Menyimpan JSON array berisi hash `bcrypt`/`Hash::make` dari 8 recovery code. Masuk `$hidden`. |
| `two_factor_confirmed_at` | `timestamp` | `nullable` (`null`) | Penanda 2FA benar-benar aktif setelah kode TOTP pertama berhasil dikonfirmasi. |
| `two_factor_last_used_timestep` | `unsignedBigInteger` | `nullable` (`null`) | Timestep (`floor(time / 30)`) terakhir yang lolos untuk mencegah replay kode dalam window 90 detik. Masuk `$hidden`. |
| `two_factor_grace_until` | `timestamp` | `nullable` (`null`) | Batas akhir masa tenggang per user bila `TWO_FACTOR_ENFORCED=true`. |

*(Rollback migrasi: `dropColumn` ke-5 kolom di atas dalam method `down()`.)*

---

## 6. Daftar Route & Middleware Rancangan

| Method | URI | Name | Middleware | Controller / Aksi |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/two-factor/challenge` | `two-factor.challenge` | `web, auth` | `TwoFactorChallengeController@create` |
| `POST` | `/two-factor/challenge` | `two-factor.verify` | `web, auth` *(rate limiter di FormRequest/controller)* | `TwoFactorChallengeController@store` |
| `GET` | `/two-factor/setup` | `two-factor.setup` | `web, auth` | `TwoFactorSetupController@show` |
| `POST` | `/two-factor/enable` | `two-factor.enable` | `web, auth` | `TwoFactorSetupController@store` *(buat secret & QR sementara)* |
| `POST` | `/two-factor/confirm` | `two-factor.confirm` | `web, auth` | `TwoFactorSetupController@confirm` *(validasi kode + generate recovery codes)* |
| `POST` | `/two-factor/skip-grace` | `two-factor.skip-grace` | `web, auth` | `TwoFactorSetupController@skipGrace` *(hanya jika dalam grace period)* |
| `DELETE` | `/two-factor` | `two-factor.disable` | `web, auth, two_factor.verified, step.up` | `TwoFactorSetupController@destroy` |
| `POST` | `/two-factor/recovery-codes` | `two-factor.recovery-codes.regenerate` | `web, auth, two_factor.verified, step.up` | `TwoFactorRecoveryCodeController@store` |
| `GET` | `/confirm-step-up` | `step-up.show` | `web, auth, two_factor.verified` | `StepUpConfirmationController@show` |
| `POST` | `/confirm-step-up` | `step-up.confirm` | `web, auth, two_factor.verified, throttle:10,1` | `StepUpConfirmationController@store` |
| `POST` | `/settings/users/{user}/reset-2fa` | `settings.users.reset-2fa` | `web, auth, two_factor.verified, step.up` *(Gate `users.edit` + Super Admin only)* | `SettingsController@resetUserTwoFactor` |
| `GET` | `/api/v1/contact-messages/notifications` | — | `api, throttle:100,1, auth, two_factor.verified` | Tambah `two_factor.verified` agar sesi pra-2FA ditolak `403` |
| *Aksi sensitif* | `backup.download/restore/delete`, `settings.roles.*`, `settings.users.*` (Super Admin/role), `audit-log.clear`, `surat-pengajuan.destroy*` | *(tetap)* | `+ step.up` | Tambah middleware `step.up` |

---

## 7. Urutan Commit Implementasi yang Diusulkan (Kecil & Teruji)

1. **`feat(2fa): add users two-factor columns migration, User casts/hidden, and config`**
   - Migrasi tambah 5 kolom `two_factor_*`, update `User::$hidden` (pastikan tidak bocor di Inertia), tambah section `two_factor` di `config/auth.php` & `.env.example`, plus test kebocoran serialisasi.
2. **`feat(2fa): implement TwoFactorService (TOTP RFC 6238, anti-replay, QR SVG, recovery codes)`**
   - `TwoFactorService` memakai `Google2FA` + `chillerlan/php-qrcode` `QRMarkupSVG`, pembaruan atomik `two_factor_last_used_timestep`, enkripsi secret, serta hash/konsumsi atomik 8 recovery codes + Unit/Feature test lengkap.
3. **`feat(2fa): enforce TwoFactorChallenge flow, middleware fail-closed, throttle & audit log`**
   - Update `AuthenticatedSessionController::store` & `HandleInertiaRequests`, tambah `EnsureTwoFactorAuthenticated` (`web` + `routes/api.php:137` + `routes/auth.php`), `TwoFactorChallengeController`, throttle ganda (`user_id|IP` + `IP`) & `activity('auth')`, serta test challenge/replay/bypass/AuthenticateSession/session lifetime.
4. **`feat(2fa): add TwoFactorSetup enrollment, rollout grace period, & profile management`**
   - `TwoFactorSetupController` & `TwoFactorRecoveryCodeController` (`TWO_FACTOR_ENFORCED`, `TWO_FACTOR_GRACE_DAYS`), manajemen 2FA di Profil, + feature test alur aktivasi/konfirmasi/grace/regenerasi/deaktivasi.
5. **`feat(2fa): add Step-Up authentication middleware for critical admin actions`**
   - `EnsureRecentStepUpMiddleware` (`AUTH_STEP_UP_TIMEOUT=300`), `StepUpConfirmationController`, pasang `step.up` pada backup download/restore/delete, mutasi role & akun Super Admin, `audit-log.clear`, hapus surat, & reset 2FA, + feature test.
6. **`feat(2fa): add Super Admin user reset-2fa action and emergency user:reset-2fa CLI`**
   - `SettingsController@resetUserTwoFactor` (hanya Super Admin, dilarang self-reset, step-up, `revokeAllSessionsForUser`, audit) + `ResetUserTwoFactorCommand` (`user:reset-2fa`) interaktif + feature test.
7. **`feat(2fa-ui): add Inertia React views for challenge, setup, step-up, and profile 2FA`**
   - `Auth/TwoFactorChallenge.jsx`, `Auth/TwoFactorSetup.jsx`, `Auth/ConfirmStepUp.jsx`, update `Tenant/Settings/Index.jsx`, verifikasi ESLint, `npm run build`, dan CSP nonce-only.
8. **`chore(release): v2.5.0` (atau `v2.4.1`/`v2.5.0` MINOR)**
   - Update `VERSION`, `CHANGELOG.md`, `docs/COMPATIBILITY.md`, dan SOP darurat 2FA, diikuti gate penuh (`php artisan test`, `pint --test`, `npm run build`).

---

## 8. Daftar Pengujian Wajib (Rencana Test Suite)

1. `TwoFactorServiceTest`: generate secret terenkripsi, QR data-URI SVG valid offline tanpa HTTP eksternal, TOTP valid pada window `-1, 0, +1`, tolak window `±2` / kode salah, replay kode yang sama ditolak (`verifyKeyNewer` + simulasi atomik), recovery code 8 buah disimpan sebagai hash dan hangus setelah 1x pakai.
2. `TwoFactorSerializationTest`: JSON props Inertia `/dashboard` dan `/settings` tidak pernah memuat `two_factor_secret`, `two_factor_recovery_codes`, maupun `two_factor_last_used_timestep`.
3. `TwoFactorChallengeTest`: login user 2FA aktif mengarah ke `/two-factor/challenge` (bukan `/dashboard`); seluruh route admin, `routes/auth.php` (`PUT /password`, `confirm-password`), dan `GET /api/v1/contact-messages/notifications` menolak sesi pra-2FA; challenge sukses me-regenerate session ID & mengizinkan akses; throttle/lockout `user_id|IP` & per-IP tercatat ke `activity('auth')` tanpa kode OTP; kompatibel dengan `AuthenticateSession`, idle `60m`, dan `ADMIN_SESSION_ABSOLUTE_MINUTES`.
4. `TwoFactorBypassTest`: reset password tidak menghapus/melewati 2FA saat login berikutnya; `remember` tetap mati; role `Viewer`/`Staf Desa`/`Kepala Desa` bisa mengakses setup/kelola 2FA di profil sendiri.
5. `TwoFactorSetupAndRolloutTest`: secret sebelum konfirmasi tidak memicu challenge; konfirmasi TOTP mengaktifkan 2FA dan menampilkan recovery codes sekali; rollout `TWO_FACTOR_ENFORCED=true` menghormati `TWO_FACTOR_GRACE_DAYS` dan memaksa setup setelah habis tanpa mengunci akun; regenerasi & deaktivasi butuh step-up.
6. `TwoFactorStepUpTest`: rute `backup.download`, `backup.restore`, `backup.delete`, `settings.roles.*`, mutasi user Super Admin, `audit-log.clear`, `admin.surat-pengajuan.destroy*`, dan `reset-2fa` menolak request tanpa `step.up` baru (`<= 300s`) dan lolos setelah konfirmasi TOTP (atau password selama grace).
7. `TwoFactorRecoveryCommandAndAdminResetTest`: hanya `Super Admin` boleh `reset-2fa` user lain (Admin Desa -> `403`, self-reset via admin -> `403`), seluruh sesi target dicabut (`sessions` DB terhapus + `AuthenticateSession`); `php artisan user:reset-2fa` menolak `--no-interaction`, berhasil interaktif, mencabut sesi target, dan menulis `activity('rbac')`.

---

## 9. Risiko Utama, Mitigasi, & Rencana Rollback

| Risiko | Dampak | Mitigasi |
| :--- | :--- | :--- |
| **Terkunci Massal (*Total Admin Lockout*)** | Seluruh admin tidak bisa masuk jika waktu server melenceng, `APP_KEY` terotasi, atau semua Super Admin kehilangan HP. | (1) Rollout bertahap (`TWO_FACTOR_ENFORCED=false` dulu, lalu `true` dengan grace period); (2) Wajibkan `chrony`/NTP pada VM; (3) Simpan cadangan `APP_KEY` terpisah & gunakan `APP_PREVIOUS_KEYS` bila rotasi; (4) Siapkan `php artisan user:reset-2fa` sebagai jalur pemulihan darurat luring. |
| **Bypass via Route Baru / `routes/api.php`** | Route admin baru yang hanya memakai `'auth'` terbuka sebelum challenge selesai. | Terapkan `EnsureTwoFactorAuthenticated` secara default di grup `web` (fail-closed whitelist) dan pasang pada endpoint ber-sesi di `routes/api.php`. |
| **Kebocoran Secret via Inertia/Log** | Secret TOTP tampil di browser JS state atau log exception. | Masukkan ke `User::$hidden`, gunakan `#[\SensitiveParameter]` pada method verifikasi, dan dilarang menulis OTP/recovery code ke `activity()` maupun `Log::*`. |
| **Rollback Aman** | Jika implementasi menyebabkan kendala operasional di produksi. | Set `TWO_FACTOR_ENABLED=false` & `TWO_FACTOR_ENFORCED=false` di `.env` (bypass darurat terkontrol tanpa migrasi turun) → atau `git revert` range commit fitur 2FA; kolom `users.two_factor_*` bersifat nullable sehingga aman walau rollback kode mendadak (atau jalankan `php artisan migrate:rollback --step=1` bila tidak memakai lagi). |

---

## 10. Keputusan Terbuka yang Memerlukan Konfirmasi Anda Sebelum Implementasi

1. **Strategi Paket TOTP**: Tetap memakai `pragmarx/google2fa-laravel` `v3.0.1` + `pragmarx/google2fa` `v8.0.3` yang sudah ada di `composer.json` *(direkomendasikan)*, atau sekaligus memperbarui `pragmarx/google2fa` ke `v9.1.0` / bermigrasi ke `spomky-labs/otphp`? *(Sekalian konfirmasi apakah ingin membereskan 32 advisory `symfony/*` terbaru pada commit dependensi terpisah sebelum/bersamaan batch 2FA).*
2. **Kebijakan Rollout & Grace Period**: Apakah tahap awal dirilis dengan `TWO_FACTOR_ENFORCED=false` (opt-in untuk Super Admin & Kepala Desa dulu), atau langsung `TWO_FACTOR_ENFORCED=true` dengan masa tenggang mis. **`7` hari** (`TWO_FACTOR_GRACE_DAYS=7`)?
3. **Cakupan Step-Up (`5 menit`) pada Manajemen User**: Apakah `step.up` diberlakukan pada **semua** aksi `settings.users.create/update/delete` & `settings.roles.*`, atau khusus saat mengubah role/permission dan menyentuh akun `Super Admin` / `Admin Desa` (agar edit nama/email operator biasa tetap cepat)?
4. **Metode Verifikasi di Halaman Step-Up**: Bila user sudah aktif 2FA, apakah saat `step.up` cukup memasukkan **kode TOTP 6 digit saja**, atau harus **password saat ini + kode TOTP**?
5. **Kelanjutan `TWO_FACTOR_ENABLED=false` (Kill-Switch)**: Apakah boleh menyediakan kill-switch env `TWO_FACTOR_ENABLED=false` di produksi untuk rollback cepat tanpa deploy ulang, atau justru dilarang agar tidak melemahkan kebijakan jika `.env` berubah?
