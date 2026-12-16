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
