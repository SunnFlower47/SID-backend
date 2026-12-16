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
