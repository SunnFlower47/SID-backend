# Changelog Harian — 2026-12-14 (Batch 4: ATURAN BUKTI & Audit Dependensi)

Branch kerja: `chore/deps-composer-2` (dari `main` @ `157a5ce` / `v2.3.0`)

## [14:52] docs -- Menambahkan ATURAN BUKTI ke AGENTS.md
- Ringkasan: Menambahkan standar pelabelan bukti (`[Terbukti]`/`[Belum terbukti]`/`[Asumsi]`) dan tabel **Klaim → Bukti** ke bagian H `AGENTS.md`.
- File: `AGENTS.md`, `docs/changelogs/2026-12-14_deps_composer_2.md`
- Commit: `3f1b1cc`
- Test: Dokumentasi (`AGENTS.md` tetap di bawah 150 baris)
- Dampak/risiko: Tidak ada perubahan kode aplikasi.
- Rollback: `git revert 3f1b1cc`
- Tindakan manual: Tidak ada.

## [14:55] chore -- Pembaruan laravel/framework (^12.77.0), league/commonmark (2.10.12), nesbot/carbon (3.15.2)
- Ringkasan: Menaikkan batas minimum `laravel/framework` ke `^12.77.0` pada `composer.json` dan menjalankan `composer update laravel/framework --with-dependencies`, yang menaikkan `laravel/framework` (`v12.74.0 => v12.77.0`), `league/commonmark` (`2.10.8 => 2.10.12`), dan `nesbot/carbon` (`3.15.1 => 3.15.2`) serta dependensi Symfony terkait.
- File: `composer.json`, `composer.lock`
- Commit: `7728703`
- Test: `php artisan test`: `188 passed (1127 assertions)`, `php vendor/bin/pint --test`: `passed`, `composer audit`: tersisa 5 advisory (guzzle x2, html5 x2, pint x1).
- Dampak/risiko: Pembaruan minor/patch tanpa lompatan mayor (`12.x`).
- Rollback: `git revert 7728703` lalu `composer install`.
- Tindakan manual: Jalankan `composer install --no-dev` di produksi.

## [14:56] chore -- Pembaruan guzzlehttp/guzzle (^7.18.0)
- Ringkasan: Menaikkan batas minimum `guzzlehttp/guzzle` ke `^7.18.0` pada `composer.json` dan memperbarui lock (`7.17.0 => 7.18.0`), menutup 2 advisory *low* Guzzle.
- File: `composer.json`, `composer.lock`
- Commit: `4852353`
- Test: `php artisan test`: `188 passed (1127 assertions)`, `php vendor/bin/pint --test`: `passed`, `composer audit`: tersisa 3 advisory (html5 x2, pint x1).
- Dampak/risiko: Pembaruan minor tanpa lompatan mayor (`7.x`).
- Rollback: `git revert 4852353` lalu `composer install`.
- Tindakan manual: Jalankan `composer install --no-dev` di produksi.

## [14:57] chore -- Pembaruan masterminds/html5 (2.13.0)
- Ringkasan: Memperbarui dependensi transitif runtime `masterminds/html5` (`2.10.0 => 2.13.0`) yang digunakan oleh `symfony/html-sanitizer`, `dompdf/dompdf`, dan `symfony/dom-crawler`, menutup 2 advisory *medium* (`GHSA-pj59-fvjc-74pp`, `GHSA-6c7p-58mg-f5jv`).
- File: `composer.lock`
- Commit: `31aa2e1`
- Test: `php artisan test`: `188 passed (1127 assertions)`, `php vendor/bin/pint --test`: `passed`, `composer audit`: tersisa 1 advisory (`laravel/pint` dev).
- Dampak/risiko: Pembaruan minor `2.x` tanpa lompatan mayor; memperketat parser HTML5 sanitizer.
- Rollback: `git revert 31aa2e1` lalu `composer install`.
- Tindakan manual: Jalankan `composer install --no-dev` di produksi.

## [14:58] chore & style -- Pembaruan laravel/pint (^1.32.3) dan penyesuaian format preset terbaru
- Ringkasan: Menaikkan `laravel/pint` (`require-dev`) ke `^1.32.3` (`v1.29.1 => v1.32.3`) untuk menutup `PKSA-dsy9-9bhh-pkx6`, lalu merapikan 6 berkas PHP yang terdeteksi oleh preset baru Pint 1.32.3 tanpa mengubah logika bisnis.
- File: `composer.json`, `composer.lock`, `app/Http/Controllers/Tenant/Laporan/LaporanController.php`, `app/Services/Administrasi/Buku/BukuBankDesaService.php`, `BukuEkspedisiService.php`, `BukuIndukPendudukService.php`, `BukuKasPembantuPajakService.php`, `BukuRekapitulasiPendudukService.php`
- Commit: `8ce0817`, `da4dd5c`
- Test: `php artisan test`: `188 passed (1127 assertions)`, `php vendor/bin/pint --test`: `passed`, `composer audit`: `No security vulnerability advisories found.`
- Dampak/risiko: Dev-only dan formatting PSR/Laravel saja.
- Rollback: `git revert da4dd5c 8ce0817`
- Tindakan manual: Tidak ada untuk produksi (`--no-dev`).

## [15:02] chore -- Persiapan rilis v2.3.1 & audit NPM/Docker produksi
- Ringkasan: Menaikkan `VERSION` ke `2.3.1` (PATCH), memperbarui `CHANGELOG.md` & `docs/COMPATIBILITY.md`, mendokumentasikan temuan `npm audit` (`quill =2.0.3` via `react-quill-new@3.8.3` tidak memiliki rilis patched >`2.0.3`; termitigasi oleh `HtmlSanitizerService` + `DOMPurify` tanpa `getSemanticHTML()`), dan memverifikasi build serta startup `Dockerfile.prod`.
- File: `VERSION`, `CHANGELOG.md`, `docs/COMPATIBILITY.md`, `docs/changelogs/2026-12-14_deps_composer_2.md`
- Commit: (commit rilis `chore(release): v2.3.1`)
- Test: Full suite PHPUnit, Pint penuh, `composer audit`, `npx eslint resources/js`, `npm run build`, `docker build -f Dockerfile.prod` + uji HTTP `/up` & `/login` 200.
- Dampak/risiko: `npm audit` menyisakan 2 low advisory pada `quill =2.0.3` / `react-quill-new` karena tidak ada versi patch upstream (downgrade `--force` ke `3.7.0` akan menarik `quill ~2.0.2` dan melanggar kebijakan tanpa `--force`).
- Rollback: `git revert <commit_rilis>`
- Tindakan manual: Merge ke `main`, jalankan `git tag -a v2.3.1 -m "..."`, dan deploy `composer install --no-dev` / rebuild image Docker produksi.
