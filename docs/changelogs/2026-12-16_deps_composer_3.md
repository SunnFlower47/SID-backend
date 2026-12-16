# Changelog Harian — 2026-12-16 (Batch 4b Patch Advisory Symfony)

Branch kerja: `chore/deps-composer-3` (dari `main` @ `975adf18ef4074f0eb88030f328f3bc98d85453c` / `v2.4.0`)

## [23:45] fix(deps) -- Pembaruan `symfony/html-sanitizer` & `symfony/dom-crawler` ke `^7.4.27`
- Ringkasan: Membuka pin ketat `symfony/html-sanitizer` (`7.4.24` -> `^7.4.27`) dan menaikkan batas minimum `symfony/dom-crawler` (`^7.3` -> `^7.4.27`) tanpa lompatan mayor untuk menutup 7 advisory (1 `high`, 6 `low`) dari total 32 advisory awal (`composer audit` turun menjadi 25 advisory pada 6 paket `symfony/*`).
- File: `composer.json`, `composer.lock`, `docs/changelogs/2026-12-16_deps_composer_3.md`
- Commit: 
- Test: PASS `php artisan test` penuh & `php vendor/bin/pint --test`
- Dampak/risiko: Patch minor internal `symfony/html-sanitizer` (terutama pencegahan DoS unclosed formatting element pada PHP 8.4) dan `dom-crawler`.
- Rollback: `git revert <commit>` lalu `composer install`
- Tindakan manual: Jalankan `composer install --no-dev` setelah deployment.


## [23:47] fix(deps) -- Pembaruan 6 paket transitif `symfony/*` ke `v7.4.27`
- Ringkasan: Memperbarui `symfony/error-handler`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mailer`, `symfony/mime`, dan `symfony/routing` (`v7.4.26 => v7.4.27`) untuk menutup 25 advisory tersisa (`7 high`, `14 medium`, `4 low`) sehingga `composer audit` bersih (0 advisory).
- File: `composer.lock`, `docs/changelogs/2026-12-16_deps_composer_3.md`
- Commit: 
- Test: PASS `php artisan test` penuh, `php vendor/bin/pint --test`, `composer audit` (`No security vulnerability advisories found.`)
- Dampak/risiko: Patch minor 7.4.26 -> 7.4.27 pada komponen inti Symfony di bawah Laravel 12; nol breaking change.
- Rollback: `git revert <commit>` lalu `composer install`
- Tindakan manual: Jalankan `composer install --no-dev` setelah deployment.


## [23:52] chore(release) -- Rilis PATCH `v2.4.1`
- Ringkasan: Menaikkan `VERSION` ke `2.4.1`, menambahkan ringkasan rilis pada `CHANGELOG.md`, dan memperbarui `docs/COMPATIBILITY.md` untuk patch keamanan 32 advisory pada 8 paket `symfony/*` (`v7.4.27`).
- File: `VERSION`, `CHANGELOG.md`, `docs/COMPATIBILITY.md`, `docs/changelogs/2026-12-16_deps_composer_3.md`
- Commit: 
- Test: Diverifikasi pasca-commit dengan `php artisan test`, `php vendor/bin/pint --test`, `composer audit`, `npm audit`, `npm run build`, serta `docker build -f Dockerfile.prod .` dan uji `/up` + `/login` 200.
- Dampak/risiko: Patch dependensi runtime tanpa perubahan kontrak API/skema DB.
- Rollback: `git revert 975adf1..HEAD` lalu `composer install --no-dev`.
- Tindakan manual: Jalankan `composer install --no-dev` / rebuild image `Dockerfile.prod` di server, lalu `php artisan optimize:clear`.