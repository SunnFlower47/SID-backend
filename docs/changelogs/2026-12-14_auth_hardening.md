# Changelog Harian — 2026-12-14 (Batch 5 Fase 1: Baseline Autentikasi)

Branch kerja: `chore/auth-hardening` (dari `main` @ `2507c8b` / `v2.3.1`)

## [15:25] docs & test -- Pengukuran baseline autentikasi Fase 1 (tanpa perubahan perilaku)
- Ringkasan: Mengukur seluruh kontrol autentikasi pra-2FA (alur login, throttle, regenerasi/invalidasi sesi, remember-me, masa & cookie sesi, `Password::defaults()`, seluruh jalur password, reset password, seeder di produksi, dan endpoint API CSRF/controller yatim), menuangkan hasil ke `docs/auth-baseline.md`, dan menambahkan test karakterisasi `AuthBaselineCharacterizationTest` tanpa mengubah perilaku aplikasi.
- File: `docs/auth-baseline.md`, `tests/Feature/Auth/AuthBaselineCharacterizationTest.php`, `docs/changelogs/2026-12-14_auth_hardening.md`
- Commit: (commit Fase 1)
- Test: `php artisan test tests/Feature/Auth/AuthBaselineCharacterizationTest.php` (`9 passed, 60 assertions`), `php artisan test` penuh, `php vendor/bin/pint --test`
- Dampak/risiko: Nol perubahan perilaku produksi; hanya dokumentasi baseline dan pengujian karakterisasi.
- Rollback: `git revert <commit>`
- Tindakan manual: Tinjau dan setujui rencana Fase 2 sebelum implementasi dimulai.


## [15:45] security -- Kebijakan kata sandi terpusat 12 karakter & verifier HIBP tangguh
- Ringkasan: Menetapkan `Password::defaults()` minimal 12 karakter tanpa kompleksitas wajib; mengaktifkan pemeriksaan `uncompromised()` via `AUTH_PASSWORD_UNCOMPROMISED` (default mati di local/testing, aktif di produksi) menggunakan `ResilientNotPwnedVerifier` yang melewati pemeriksaan dan mencatat peringatan aman tanpa data sensitif bila HIBP tidak terjangkau/error; menerapkan kebijakan ini di seluruh jalur pembuatan/pembaruan/reset password termasuk `SettingsController`.
- File: `app/Services/Auth/ResilientNotPwnedVerifier.php`, `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/Tenant/Admin/SettingsController.php`, `config/auth.php`, `lang/id/validation.php`, `.env.example`, `tests/Feature/Auth/PasswordPolicyTest.php`, `tests/Feature/Auth/PasswordResetTest.php`, `tests/Feature/Auth/AuthBaselineCharacterizationTest.php`
- Commit: 
- Test: PASS `tests/Feature/Auth/` & `SettingsPrivilegeEscalationTest` (35 passed, 163 assertions), `php vendor/bin/pint --test` passed
- Dampak/risiko: Kata sandi baru (<12 karakter) ditolak di seluruh jalur pembuatan/ubah/reset kata sandi; pengguna lama dengan kata sandi lama masih dapat login hingga memperbarui kata sandi.
- Rollback: `git revert <commit>`
- Tindakan manual: Opsional set `AUTH_PASSWORD_UNCOMPROMISED=true` di `.env` produksi (default otomatis aktif di `APP_ENV=production`).