# Changelog Harian — 2026-12-16 (Desain Arsitektur 2FA / TOTP)

Branch kerja: `docs/2fa-design` (dari `main` @ `975adf18ef4074f0eb88030f328f3bc98d85453c` / `v2.4.0`)

## [17:55] docs -- Penyusunan dokumen desain implementasi 2FA (TOTP) panel admin
- Ringkasan: Mengaudit baseline autentikasi pasca-`v2.4.0`, mengevaluasi kandidat pustaka TOTP (`pragmarx/google2fa-laravel`, `spomky-labs/otphp`, `laravel/fortify`) dan QR (`chillerlan/php-qrcode` vs `simplesoftwareio/simple-qrcode`), memetakan 9 titik bypass potensial (termasuk temuan `routes/auth.php:31-38` dan `routes/api.php:137`), serta menyusun rancangan teknis lengkap 2FA TOTP RFC 6238 di `docs/design/two-factor.md` tanpa mengubah kode aplikasi, dependensi, atau skema database.
- File: `docs/design/two-factor.md`, `docs/changelogs/2026-12-16_two_factor_design.md`
- Commit: 
- Test: Tidak ada perubahan kode aplikasi/PHP/JS; verifikasi berbasis inspeksi berkas, `composer show --latest`, `composer audit --no-interaction`, `php -v`, dan pencarian `git grep`.
- Dampak/risiko: Nol perubahan perilaku aplikasi; menunggu persetujuan 5 keputusan terbuka sebelum implementasi dimulai.
- Rollback: `git revert <commit>` atau hapus branch `docs/2fa-design`.
- Tindakan manual: Pemilik proyek meninjau `docs/design/two-factor.md` dan menjawab 5 keputusan terbuka di bagian akhir sebelum Fase Implementasi dimulai.


## [00:12] docs -- Pembaruan dokumen desain 2FA sesuai keputusan final 1–10
- Ringkasan: Memperbarui `docs/design/two-factor.md` sesuai 10 keputusan pemilik proyek: penegasan pustaka (`pragmarx/google2fa-laravel` v3.0.1 + `chillerlan/php-qrcode`), `TWO_FACTOR_ENFORCED=false` default + `TWO_FACTOR_GRACE_DAYS=7`, step-up dua tingkat (`step.up:totp` dan `step.up:strict` password+TOTP untuk backup/Super Admin/reset 2FA), penghapusan kill-switch `TWO_FACTOR_ENABLED`, field eksplisit pada `HandleInertiaRequests` + `User::$hidden`, penutupan bypass `routes/auth.php:31-38` dan pemindahan `routes/api.php:137` ke grup admin ber-permission, bukti terverifikasi `APP_PREVIOUS_KEYS` di Laravel 12.77.0, serta runbook operasional (minimal 2 Super Admin beda orang, cetak recovery code, 1 ponsel per akun).
- File: `docs/design/two-factor.md`, `docs/changelogs/2026-12-16_two_factor_design.md`
- Commit: 
- Test: Tidak ada perubahan kode aplikasi/PHP/JS; bukti `APP_PREVIOUS_KEYS` diverifikasi dari `config/app.php`, `EncryptionServiceProvider.php`, dan `Encrypter.php`.
- Dampak/risiko: Nol perubahan perilaku aplikasi.
- Rollback: `git revert <commit>`
- Tindakan manual: Pastikan `chore/deps-composer-3` (`v2.4.1`) dan `docs/2fa-design` sudah di-merge ke `main` sebelum memulai `feat/two-factor`, serta siapkan lingkungan Docker untuk verifikasi akhir `Dockerfile.prod`.