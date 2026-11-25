# Changelog: 2026-11-25 -- Batch Pembaruan Dependensi Composer (Branch chore/deps-composer)

> **Catatan Calon Bersih-Bersih `composer.json` (Untuk Batch Pemeliharaan Berikutnya, Tidak Diubah Sekarang):**
> 1. **Redundansi Pustaka QR Code**: `chillerlan/php-qrcode` (`^6.0`) dan `simplesoftwareio/simple-qrcode` (`^4.2`) sama-sama terpasang di `require`; cukup pertahankan satu pustaka yang aktif digunakan.
> 2. **Pustaka 2FA Tidak Terpakai**: `pragmarx/google2fa-laravel` (`^3.0`) terpasang di `require`, namun fitur 2FA TOTP tidak aktif digunakan.
> 3. **Penempatan Dev-Dependencies di `require`**: `laravel/breeze` (`^2.3`) dan `symfony/dom-crawler` (`^7.3`) saat ini berada di blok `require` (produksi), padahal lebih tepat dipindah ke `require-dev` (atau dihapus bila scaffolding Breeze tidak lagi dibutuhkan).

---

## [21:05] chore(deps) -- Langkah 1: Upgrade laravel/framework ke v12.74.0 (^12.71.0) beserta dependensinya
- Ringkasan: Menaikkan batas minimum `laravel/framework` di `composer.json` dari `^12.0` menjadi `^12.71.0` dan memperbarui `laravel/framework` (v12.57.0 -> v12.74.0) beserta dependensi langsungnya (`-w`). Pembaruan ini sekaligus menutup 7 advisory pada `laravel/framework`, 12 advisory `league/commonmark`, 1 advisory `league/flysystem`, 4 advisory `guzzlehttp/psr7`, dan 8 advisory `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mime`, serta `symfony/routing`. Memeriksa `bootstrap/app.php`, middleware, dan `config/` — tidak ada perubahan breaking.
- File:
  - composer.json
  - composer.lock
  - docs/changelogs/2026-11-25_composer_deps_upgrade.md
- Commit: 
- Test: `php artisan about` (Laravel 12.74.0), `php artisan test` (139 passed, 3 skipped pada SeaweedFsIntegrationTest karena container SeaweedFS offline), `./vendor/bin/pint --dirty --test` (passed), `./vendor/bin/pint --test` (fail hanya pada file legacy pra-existing), `composer audit` (tersisa 27 advisories pada 6 paket: dompdf/dompdf 6, guzzlehttp/guzzle 9, maatwebsite/excel 1, phpoffice/phpspreadsheet 8, symfony/filesystem 1, symfony/yaml 2).
- Dampak/risiko: Rendah (minor/patch upgrade pada jalur Laravel 12.x).
- Rollback: `git revert <commit_hash> && composer install`
- Tindakan manual: Jalankan `composer install --no-dev --optimize-autoloader` saat deploy ke server.
