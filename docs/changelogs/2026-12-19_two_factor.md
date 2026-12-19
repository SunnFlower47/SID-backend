# Changelog Harian -- 2026-12-19 (Implementasi 2FA TOTP & Verifikasi Docker Produksi)

Branch: `feat/two-factor` (base `main` @ `7e088304b1914f77d80f46d13e02af2f9106ab98`, `VERSION` `2.4.1`).

## [20:00] chore -- Tambah skrip verify-docker-prod.sh dan panduan VM
- Ringkasan: Menambahkan `scripts/verify-docker-prod.sh` untuk membangun `Dockerfile.prod` dan memverifikasi `/up` serta `/login` mengembalikan HTTP `200` tanpa override FrankenPHP/Caddy, menggunakan `APP_KEY` acak sementara dan SQLite sementara tanpa membaca/menulis `.env`. Menambahkan panduan eksekusi via `git archive` di VM Docker.
- File: `scripts/verify-docker-prod.sh`, `docs/runbooks/verify-docker-prod.md`
- Commit:
- Test: Belum dijalankan di host Windows (Docker tidak terpasang). Disiapkan untuk dijalankan pemilik proyek di VM `192.168.1.74` (`[Belum terbukti]`).
- Dampak/risiko: Tidak memengaruhi runtime aplikasi produksi maupun berkas `.env`.
- Rollback: `git revert <hash_commit>` atau hapus kedua berkas baru.
- Tindakan manual: Jalankan panduan di `docs/runbooks/verify-docker-prod.md` pada VM Docker dan verifikasi output `[PASS]`.

## [20:05] feat -- Tambah skema 2FA, User hidden/casts, allowlist Inertia, dan config
- Ringkasan: Menambahkan 5 kolom nullable 2FA di tabel `users`, menyembunyikan `two_factor_secret`, `two_factor_recovery_codes`, dan `two_factor_last_used_timestep` di `User::$hidden` (tidak fillable) dengan cast `encrypted`, membatasi shared props `auth.user` di `HandleInertiaRequests` ke daftar field eksplisit (`id`, `name`, `email`, `roles`, `two_factor_enabled`, `two_factor_enforced`, `two_factor_grace_until`), serta menambahkan konfigurasi `auth.two_factor` tanpa kill-switch `TWO_FACTOR_ENABLED`. Membuktikan `APP_PREVIOUS_KEYS` bekerja pada atribut terenkripsi Laravel `v12.77.0`.
- File: `database/migrations/2026_12_19_000001_add_two_factor_columns_to_users_table.php`, `app/Models/User.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `config/auth.php`, `.env.example`, `tests/Feature/Auth/TwoFactorSchemaAndEncryptionTest.php`
- Commit:
- Test: PASS `Tests\Feature\Auth\TwoFactorSchemaAndEncryptionTest` (5 passed, 64 assertions); Pint passed.
- Dampak/risiko: Kolom baru nullable sehingga aman bagi data lama. `auth.user` tidak lagi membawa atribut model di luar allowlist (frontend terverifikasi hanya memakai `id`, `name`, `email`).
- Rollback: `git revert <hash_commit>` diikuti `php artisan migrate:rollback --step=1`.
- Tindakan manual: Jalankan `php artisan migrate` dan salin opsi `TWO_FACTOR_*` dari `.env.example` ke `.env` produksi saat rollout dimulai.

## [20:10] feat -- Implementasi TwoFactorService (TOTP atomik, recovery code, QR SVG luring)
- Ringkasan: Menambahkan `TwoFactorService` memakai `pragmarx/google2fa` (`v8.0.3`, window ±1, konversi counter 30s dan `oldCounter = $lastUsedTimestep ?? 0` agar selalu mengembalikan timestep integer), update bersyarat atomik dalam `DB::transaction()` untuk mencegah replay/race, konsumsi recovery code atomik memakai `lockForUpdate()` (8 kode format `XXXXX-XXXXX` di-hash), serta QR `otpauth://` SVG data-URI luring memakai `chillerlan/php-qrcode` `QRMarkupSVG`.
- File: `app/Services/Auth/TwoFactorService.php`, `tests/Unit/TwoFactorServiceTest.php`
- Commit:
- Test: PASS `Tests\Unit\TwoFactorServiceTest` (5 passed, 44 assertions); Pint passed.
- Dampak/risiko: Menambah service baru tanpa mengubah alur login aktif sampai middleware dipasang di commit berikutnya.
- Rollback: `git revert <hash_commit>`.
- Tindakan manual: Tidak ada.

## [20:16] feat -- Terapkan challenge 2FA, middleware fail-closed, dan tutup bypass
- Ringkasan: Menambahkan `EnsureTwoFactorAuthenticated` (`two_factor.verified`) secara fail-closed di grup `web` dan eksplisit pada `routes/auth.php:31-38` (`confirm-password`, `PUT /password`). Menambahkan `TwoFactorChallengeController` dengan throttle ganda (`user_id|IP` 5/60s dan `IP` 30/60s), pesan seragam, audit `activity('auth')` tanpa kode OTP/recovery, dan `session()->regenerate()` saat challenge sukses. Memperbarui `AuthenticatedSessionController::store()` untuk mereset flag 2FA/step-up saat login baru. Menghapus rute duplikat `GET /api/v1/contact-messages/notifications` di `routes/api.php` dan menyelaraskan `ContactMessageController` ke izin khusus `contact-messages.view` / `contact-messages.manage` / `contact-messages.delete` (sebelumnya `can:surat.view`).
- File: `app/Http/Middleware/EnsureTwoFactorAuthenticated.php`, `app/Http/Controllers/Auth/TwoFactorChallengeController.php`, `app/Http/Controllers/Auth/AuthenticatedSessionController.php`, `app/Http/Controllers/Tenant/Pelayanan/ContactMessageController.php`, `bootstrap/app.php`, `routes/auth.php`, `routes/api.php`, `tests/Feature/Auth/TwoFactorChallengeTest.php`
- Commit:
- Test: PASS `Tests\Feature\Auth\TwoFactorChallengeTest` (8 passed, 79 assertions); Pint passed.
- Dampak/risiko: **Perubahan perilaku izin**: `Staf Desa` tidak lagi dapat mengakses Pesan Kontak karena tidak memiliki `contact-messages.view` (sesuai matriks `config/permissions.php`). `Super Admin`, `Admin Desa`, `Kepala Desa`, dan `Viewer` tetap dapat membaca. Pengguna dengan 2FA aktif wajib melewati `/two-factor/challenge`.
- Rollback: `git revert <hash_commit>`.
- Tindakan manual: Pastikan apakah `Staf Desa` memang tidak memerlukan akses Pesan Kontak; jika diperlukan di masa depan, berikan `contact-messages.view` melalui migrasi RBAC.

## [20:20] feat -- Tambah alur setup enrollment 2FA, grace period rollout, dan recovery code
- Ringkasan: Menambahkan `TwoFactorSetupController` (`show`, `store`/enable, `confirm`, `skipGrace`, `destroy`) dan `TwoFactorRecoveryCodeController` (`store`/regenerate). Mendukung opt-in saat `TWO_FACTOR_ENFORCED=false`, masa tenggang 7 hari saat `true` untuk seluruh role termasuk `Kepala Desa` & `Viewer`, flash 8 recovery code sekali pakai, serta regenerasi/penonaktifan 2FA (step-up dipasang di commit berikutnya).
- File: `app/Http/Controllers/Auth/TwoFactorSetupController.php`, `app/Http/Controllers/Auth/TwoFactorRecoveryCodeController.php`, `routes/auth.php`, `tests/Feature/Auth/TwoFactorSetupAndRolloutTest.php`
- Commit:
- Test: PASS `Tests\Feature\Auth\TwoFactorSetupAndRolloutTest` (3 passed, 122 assertions); Pint passed.
- Dampak/risiko: Menambah endpoint setup/confirm/recovery 2FA. Saat `TWO_FACTOR_ENFORCED=false`, pengguna lama tetap dapat mengakses dashboard tanpa gangguan.
- Rollback: `git revert <hash_commit>`.
- Tindakan manual: Tidak ada.

## [20:25] feat -- Terapkan step-up authentication dua tingkat (totp & strict)
- Ringkasan: Menambahkan `EnsureRecentStepUpMiddleware` (`step.up:totp` dan `step.up:strict`, jendela `AUTH_STEP_UP_TIMEOUT=300` detik) dan `StepUpConfirmationController`. Memasang `can:*` sebelum `step.up:*` agar pengguna tak berizin tetap menerima `403` langsung. Memasang `step.up:totp` pada mutasi role/user biasa, `audit-log.clear`, `admin.surat-pengajuan.destroy*`, serta `two-factor.disable`/`two-factor.recovery-codes.regenerate`; memasang `step.up:strict` pada `backup.download`/`backup.restore`/`backup.delete` serta dinamis di `SettingsController` untuk setiap mutasi akun `Super Admin`. Memperbaiki `TwoFactorService::verifyCodeAgainstSecret()` agar memakai `now()->timestamp` (selaras clock Laravel). Menyesuaikan setup sesi step-up di 3 file test yang sudah ada tanpa melonggarkan guard produksi.
- File: `app/Http/Middleware/EnsureRecentStepUpMiddleware.php`, `app/Http/Controllers/Auth/StepUpConfirmationController.php`, `app/Http/Controllers/Tenant/Admin/SettingsController.php`, `app/Services/Auth/TwoFactorService.php`, `bootstrap/app.php`, `routes/auth.php`, `routes/tenant/admin.php`, `routes/tenant/pelayanan.php`, `tests/Feature/Auth/TwoFactorStepUpTest.php`, `tests/Feature/Auth/TwoFactorSetupAndRolloutTest.php`, `tests/Feature/Auth/PasswordPolicyTest.php`, `tests/Feature/Auth/SessionRevocationAndResetTest.php`, `tests/Feature/SettingsPrivilegeEscalationTest.php`
- Commit:
- Test: PASS 22 tests (175 assertions) across `TwoFactorStepUpTest`, `PasswordPolicyTest`, `SessionRevocationAndResetTest`, `SettingsPrivilegeEscalationTest`; Pint passed.
- Dampak/risiko: Aksi sensitif kini mewajibkan konfirmasi ulang (TOTP segar atau Password+TOTP) setiap 5 menit.
- Rollback: `git revert <hash_commit>`.
- Tindakan manual: Tidak ada.

## [20:30] feat -- Tambah reset 2FA oleh Super Admin dan perintah darurat user:reset-2fa
- Ringkasan: Menambahkan endpoint `POST /settings/users/{user}/reset-2fa` khusus `Super Admin` (`can:users.edit` + `step.up:strict`, melarang self-reset, mencabut seluruh sesi target via `SessionRevocationService`, audit `rbac` & `auth`). Menyertakan boolean `two_factor_enabled` pada daftar user di `SettingsController::index()` tanpa pernah membocorkan secret. Menambahkan perintah Artisan interaktif `user:reset-2fa {email}` untuk pemulihan darurat di CLI server (menolak `--no-interaction`, butuh konfirmasi, audit `rbac`).
- File: `app/Console/Commands/ResetUserTwoFactorCommand.php`, `app/Http/Controllers/Tenant/Admin/SettingsController.php`, `routes/tenant/admin.php`, `tests/Feature/Auth/TwoFactorRecoveryCommandAndAdminResetTest.php`
- Commit:
- Test: PASS `Tests\Feature\Auth\TwoFactorRecoveryCommandAndAdminResetTest` (4 passed, 31 assertions); Pint passed.
- Dampak/risiko: Memberikan jalur pemulihan aman jika operator/admin kehilangan perangkat dan recovery code.
- Rollback: `git revert <hash_commit>`.
- Tindakan manual: Tidak ada.

## [20:35] feat -- Tambah UI Inertia React 2FA (challenge, setup, step-up, settings)
- Ringkasan: Menambahkan halaman `Auth/TwoFactorChallenge.jsx`, `Auth/TwoFactorSetup.jsx` (`<img src={qr_data_uri} />` SVG data-URI luring + kunci manual + tampilkan 8 recovery code sekali + unduh `.txt` + skip grace), dan `Auth/ConfirmStepUp.jsx` (mode `totp` & `strict`). Menambahkan kartu status/pengelolaan 2FA pada tab Profil dan kolom status + tombol `Reset 2FA` khusus `Super Admin` di tab Manajemen Pengguna `Tenant/Settings/Index.jsx`. Memulihkan verifikasi keberadaan komponen Inertia pada `TwoFactorSetupAndRolloutTest`. Seluruh UI bebas `dangerouslySetInnerHTML` dan kompatibel dengan CSP nonce-only.
- File: `resources/js/Pages/Auth/TwoFactorChallenge.jsx`, `resources/js/Pages/Auth/TwoFactorSetup.jsx`, `resources/js/Pages/Auth/ConfirmStepUp.jsx`, `resources/js/Pages/Tenant/Settings/Index.jsx`, `tests/Feature/Auth/TwoFactorSetupAndRolloutTest.php`
- Commit:
- Test: `npx eslint` exit 0; `npm run build` exit 0 (`built in 1.65s`); PASS `TwoFactorSetupAndRolloutTest` (3 passed, 122 assertions).
- Dampak/risiko: Hanya menambah halaman autentikasi 2FA baru dan kontrol 2FA di Pengaturan.
- Rollback: `git revert <hash_commit>` diikuti `npm run build`.
- Tindakan manual: Uji visual dan alur aktivasi dengan aplikasi autentikator nyata di browser (daftar cek manual pada laporan rilis).

## [20:38] chore -- Rilis v2.5.0 dan runbook operasional 2FA
- Ringkasan: Menaikkan `VERSION` ke `2.5.0` (MINOR), memperbarui `CHANGELOG.md`, `docs/COMPATIBILITY.md`, dan menambahkan runbook operasional wajib `docs/runbooks/two-factor.md` (SOP min 2 Super Admin beda orang, cetak recovery code, 1 ponsel/akun, backup & rotasi `APP_KEY`/`APP_PREVIOUS_KEYS`, pemulihan darurat `user:reset-2fa`, dan rollback `v2.4.1`).
- File: `VERSION`, `CHANGELOG.md`, `docs/COMPATIBILITY.md`, `docs/runbooks/two-factor.md`
- Commit:
- Test: Quality gate penuh dijalankan tepat setelah commit rilis ini (lihat laporan akhir).
- Dampak/risiko: Tidak mengubah logika runtime.
- Rollback: `git revert <hash_commit>`.
- Tindakan manual: Setelah merge ke `main`, pemilik proyek menjalankan `git tag -a v2.5.0 -m "..."` dan verifikasi Docker di VM `192.168.1.74` menggunakan `scripts/verify-docker-prod.sh`.

## [20:42] test -- Perbarui sesi terverifikasi 2FA di TwoFactorSchemaAndEncryptionTest
- Ringkasan: Menambahkan session `auth.two_factor_verified` pada `test_inertia_shared_auth_user_uses_explicit_allowlist_and_never_exposes_secrets` karena middleware fail-closed `EnsureTwoFactorAuthenticated` (ditambahkan pada commit `e111510`) mewajibkan sesi terverifikasi 2FA bagi pengguna yang sudah mengaktifkan 2FA.
- File: `tests/Feature/Auth/TwoFactorSchemaAndEncryptionTest.php`
- Commit:
- Test: Dijalankan bersama full suite tepat setelah commit ini.
- Dampak/risiko: Hanya perbaikan setup test; guard produksi tetap fail-closed.
- Rollback: `git revert <hash_commit>`.
- Tindakan manual: Tidak ada.
