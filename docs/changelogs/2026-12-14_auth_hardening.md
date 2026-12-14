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
