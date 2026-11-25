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

## [21:08] chore(deps) -- Langkah 2: Upgrade dompdf/dompdf (v3.1.5 -> v3.1.6) & Feature Test PDF QR
- Ringkasan: Memperbarui `dompdf/dompdf` dari `v3.1.5` ke `v3.1.6` untuk menutup seluruh 6 advisory keamanan DomPDF (SVG data-URI LFI, bitmap DoS, font-face oracle, chroot bypass). Menambahkan constraint eksplisit `"dompdf/dompdf": "^3.1.6"` pada `composer.json` agar tidak dapat turun versi. Menambahkan `PdfGenerationTest` yang memverifikasi pembuatan PDF surat dummy dengan QR code (`SuratPengajuanService` + DomPDF) menghasilkan berkas PDF valid (`%PDF-`, `%%EOF`) yang tidak kosong.
- File:
  - composer.json
  - composer.lock
  - tests/Feature/PdfGenerationTest.php
  - docs/changelogs/2026-11-25_composer_deps_upgrade.md
- Commit: 
- Test: `php artisan test` (140 passed, 3 skipped pada SeaweedFsIntegrationTest karena container SeaweedFS offline; 536 assertions), `./vendor/bin/pint --dirty --test` (passed), `composer audit` (tersisa 21 advisories pada 5 paket: guzzlehttp/guzzle 9, maatwebsite/excel 1, phpoffice/phpspreadsheet 8, symfony/filesystem 1, symfony/yaml 2).
- Dampak/risiko: Rendah. Seluruh 6 advisory `dompdf/dompdf` kini tertutup.
- Rollback: `git revert <commit_hash> && composer install`
- Tindakan manual: Jalankan `composer install --no-dev --optimize-autoloader` di produksi.

## [21:10] chore(deps) -- Langkah 3: Upgrade guzzlehttp/guzzle (7.10.0 -> 7.17.0), symfony/filesystem (v8.1.0 -> v8.1.12), & symfony/yaml (v8.1.0 -> v8.1.12)
- Ringkasan: Menaikkan batas minimum `guzzlehttp/guzzle` di `composer.json` dari `^7.10` menjadi `^7.15.2` dan memperbarui `guzzlehttp/guzzle` (`7.10.0 -> 7.17.0`), `symfony/filesystem` (`v8.1.0 -> v8.1.12`), serta `symfony/yaml` (`v8.1.0 -> v8.1.12`) tanpa lompatan versi mayor. Seluruh 9 advisory Guzzle, 1 advisory `symfony/filesystem`, dan 2 advisory `symfony/yaml` kini tertutup (bersamaan dengan `guzzlehttp/psr7`, `league/commonmark`, `league/flysystem`, dan paket `symfony/*` lain yang telah diperbarui pada Langkah 1).
- File:
  - composer.json
  - composer.lock
  - docs/changelogs/2026-11-25_composer_deps_upgrade.md
- Commit: 
- Test: `php artisan test` (140 passed, 3 skipped pada SeaweedFsIntegrationTest karena container SeaweedFS offline; 536 assertions), `./vendor/bin/pint --dirty --test` (passed), `composer audit` (tersisa 9 advisories pada 2 paket: maatwebsite/excel 1, phpoffice/phpspreadsheet 8).
- Dampak/risiko: Rendah (minor/patch upgrade tanpa perubahan mayor Guzzle 8).
- Rollback: `git revert <commit_hash> && composer install`
- Tindakan manual: Jalankan `composer install --no-dev --optimize-autoloader` di produksi.

## [21:13] chore(deps) -- Langkah 4: Upgrade maatwebsite/excel (3.1.68 -> 3.1.70) & phpoffice/phpspreadsheet (1.30.4 -> 1.30.9) pada jalur 3.1/1.x
- Ringkasan: Memperbarui `maatwebsite/excel` (`3.1.68 -> 3.1.70`) dan `phpoffice/phpspreadsheet` (`1.30.4 -> 1.30.9`) pada jalur minor/patch tanpa lompatan versi mayor ke Excel 4 / PhpSpreadsheet 2+. Menaikkan batas minimum di `composer.json` (`"maatwebsite/excel": "^3.1.70"` dan `"phpoffice/phpspreadsheet": "^1.30.9"`). Pembaruan ini menutup 1 advisory high pada `maatwebsite/excel` dan 8 advisory pada `phpoffice/phpspreadsheet` sehingga `composer audit` menjadi bersih (0 advisory tersisa). Menambahkan `ExcelImportExportTest` untuk menguji ekspor Penduduk, Kartu Keluarga, Bantuan Sosial, serta impor Bantuan Sosial dan Penduduk dari berkas `.xlsx` dummy buatan sendiri.
- File:
  - composer.json
  - composer.lock
  - tests/Feature/ExcelImportExportTest.php
  - docs/changelogs/2026-11-25_composer_deps_upgrade.md
- Commit: d68f274
- Test: `php artisan test` (144 passed, 3 skipped pada SeaweedFsIntegrationTest karena container SeaweedFS offline; 555 assertions), `./vendor/bin/pint --dirty --test` (passed), `composer audit` (No security vulnerability advisories found - 0 tersisa).
- Dampak/risiko: Rendah. Tidak ada perubahan API atau breaking change karena tetap di jalur 3.1/1.x.
- Rollback: `git revert d68f274 && composer install`
- Tindakan manual: Jalankan `composer install --no-dev --optimize-autoloader` di produksi.

## [21:16] chore(deps) -- Langkah 5: Hapus Laravel Sanctum (v4.3.1 -> removed)
- Ringkasan: Menghapus paket `laravel/sanctum` melalui `composer remove laravel/sanctum` setelah disetujui pemilik proyek. Menghapus trait `HasApiTokens` dari `app/Models/User.php`, menghapus rute `sanctum/csrf-cookie` dari `config/cors.php`, serta menambahkan migrasi baru `2026_11_25_211500_drop_personal_access_tokens_table.php` untuk menghapus tabel `personal_access_tokens` pada `up()` dan membuat ulang tabel yang identik pada `down()` (tanpa mengubah migrasi lama). Memverifikasi 0 referensi aktif tersisa melalui grep ke `app/`, `bootstrap/`, `config/`, `routes/`, `tests/`, dan `resources/`.
- File:
  - composer.json
  - composer.lock
  - app/Models/User.php
  - config/cors.php
  - database/migrations/2026_11_25_211500_drop_personal_access_tokens_table.php
  - docs/changelogs/2026-11-25_composer_deps_upgrade.md
- Commit: 2c2d965
- Test: `php artisan test` (144 passed, 3 skipped pada SeaweedFsIntegrationTest; 555 assertions), `./vendor/bin/pint --dirty --test` (passed), `composer audit` (No security vulnerability advisories found - 0 tersisa).
- Dampak/risiko: Rendah. Aplikasi web internal menggunakan sesi `web` dan API menggunakan Proxy V2 HMAC; tidak ada endpoint atau guard `auth:sanctum` yang digunakan.
- Rollback: `php artisan migrate:rollback --step=1 && git revert 2c2d965 && composer install`
- Tindakan manual: Jalankan `composer install --no-dev --optimize-autoloader && php artisan migrate` di produksi.

## [21:25] chore(deps) -- Langkah 6: Audit Akhir, `npm run build`, dan Verifikasi Container `Dockerfile.prod`
- Ringkasan: Menjalankan audit akhir `composer audit` (0 advisory tersisa), `composer outdated --direct` (hanya pembaruan rutin non-advisory dan jalur mayor terisolasi), `npm run build` (5299 modul sukses), serta membangun image produksi `docker build -f Dockerfile.prod -t desa-cibatu-prod .` dan menguji jalannya container hingga halaman `/up` (HTTP 200) dan `/login` (HTTP 200 OK, komponen Inertia `Auth/Login`) terbuka. Mencatat temuan operasional bahwa `Dockerfile.prod` masih menyetel `FRANKENPHP_CONFIG="worker ./public/index.php"` padahal `public/index.php` belum memakai worker loop/Octane (container sukses berjalan saat `FRANKENPHP_CONFIG=" "` dioverride pada runtime).
- File:
  - docs/changelogs/2026-11-25_composer_deps_upgrade.md
- Commit: 
- Test: `composer audit` (0 advisories), `npm run build` (sukses), `docker build -f Dockerfile.prod -t desa-cibatu-prod .` (sukses), `GET /up` (HTTP 200), `GET /login` (HTTP 200 OK, Inertia `Auth/Login`).
- Dampak/risiko: Tidak ada perubahan kode aplikasi. Waspadai konfigurasi `FRANKENPHP_CONFIG` saat deploy container produksi.
- Rollback: Tidak ada perubahan kode; cukup hapus image `docker rmi desa-cibatu-prod`.
- Tindakan manual: Evaluasi penghapusan atau penyesuaian `ENV FRANKENPHP_CONFIG` di `Dockerfile.prod` (atau integrasi Laravel Octane) sebelum deploy produksi via Docker.





