# Changelog Harian — 2026-12-13 (XSS, SSRF, CSP & TLS Hardening)

Branch kerja: `chore/xss-ssrf-hardening` (dari `main` @ `025961a` / `v2.2.1`)

## [09:00] chore -- Penambahan dependensi sanitasi HTML dan ESLint React
- Ringkasan: Menambahkan `symfony/html-sanitizer` (`^7.4.24`) di backend serta `dompurify` (`^3.5.1`), `eslint` (`^9`), dan `eslint-plugin-react` (`^7.37.5`) di devDependencies Laravel.
- File: `composer.json`, `composer.lock`, `package.json`, `package-lock.json`
- Commit: `8c9e055`
- Test: `php artisan test` + `npm run build`
- Dampak/risiko: Dependensi dev `eslint` membutuhkan `--legacy-peer-deps` karena konflik rentang peer `laravel-vite-plugin` vs `vite@8`.
- Rollback: `git revert 8c9e055`
- Tindakan manual: Jalankan `composer install` dan `npm ci` di server/CI bila perlu.

## [09:20] security -- Sanitasi HTML berita sisi server & korpus uji XSS
- Ringkasan: Menambahkan `HtmlSanitizerService` dengan allowlist tag & skema ketat (`http/https/mailto` + `rel="noopener noreferrer"` untuk link, `https://` atau path lokal aman untuk gambar), serta menerapkannya pada `BeritaController::store` dan `update` (konten + ringkasan polos). Membuat korpus lintas repo `docs/xss-test-corpus.json` (21 skenario).
- File: `app/Services/Security/HtmlSanitizerService.php`, `app/Http/Controllers/Tenant/Konten/BeritaController.php`, `docs/xss-test-corpus.json`, `tests/Feature/BeritaSanitizerCorpusTest.php`
- Commit: `328023d`
- Test: `PASS Tests\Feature\BeritaSanitizerCorpusTest` (2 passed, 114 assertions)
- Dampak/risiko: HTML berita di luar allowlist (mis. inline `style`, `svg`, `iframe`, `data:` URL) otomatis dibersihkan saat disimpan.
- Rollback: `git revert 328023d`
- Tindakan manual: Jalankan perintah migrasi base64 & sanitasi berita lama.

## [09:35] feat -- Perintah Artisan idempoten sanitasi konten berita lama
- Ringkasan: Menambahkan perintah `berita:sanitize-html` dengan mode default `--dry-run` dan opsi `--apply` yang mensanitasi `konten` serta `excerpt` menggunakan `getRawOriginal('excerpt')` tanpa mencetak isi/data pribadi.
- File: `app/Console/Commands/SanitizeLegacyBeritaHtmlCommand.php`, `tests/Feature/SanitizeLegacyBeritaCommandTest.php`
- Commit: `2ba71bb`
- Test: `PASS Tests\Feature\SanitizeLegacyBeritaCommandTest` (1 passed, 12 assertions); dry-run dev DB (`Total berita diperiksa: 3 | Baris berubah: 0`)
- Dampak/risiko: Mengubah data berita lama bila dijalankan dengan `--apply`.
- Rollback: `git revert 2ba71bb`
- Tindakan manual: Jalankan `php artisan berita:sanitize-html` (`--dry-run`) lalu `--apply` di produksi bila ada baris terdampak.

## [09:50] feat -- Endpoint unggah gambar Quill & migrasi gambar base64
- Ringkasan: Menambahkan endpoint `POST /berita/upload-image` (`BeritaController::uploadImage`, permission `berita.create`/`berita.edit`, `throttle:30,1`, validasi magic-byte PNG/JPG/WebP maks 2MB, nama acak UUID pada disk publik eksplisit via `BeritaImageService`), handler tombol image di `BeritaForm.jsx`, dan command `berita:migrate-base64-images` (`--dry-run` default).
- File: `app/Services/Konten/BeritaImageService.php`, `app/Http/Controllers/Tenant/Konten/BeritaController.php`, `routes/tenant/pelayanan.php`, `resources/js/Components/Berita/BeritaForm.jsx`, `app/Console/Commands/MigrateBeritaBase64ImagesCommand.php`, `tests/Feature/BeritaImageUploadAndMigrationTest.php`
- Commit: `0724127`
- Test: `PASS Tests\Feature\BeritaImageUploadAndMigrationTest` (2 passed, 18 assertions), `PASS StorageDiskExplicitTest` (1 passed)
- Dampak/risiko: Membutuhkan permission `berita.create` atau `berita.edit` untuk unggah gambar editor.
- Rollback: `git revert 0724127`
- Tindakan manual: Jalankan `php artisan berita:migrate-base64-images --apply` sebelum `php artisan berita:sanitize-html --apply` jika ada berita lama dengan gambar inline base64.

## [10:05] security -- Lapis kedua sanitasi DOMPurify, pengamanan DOM SweetAlert2 & ESLint react/no-danger
- Ringkasan: Membuat `SafeHtml.jsx` (`DOMPurify` ketat), `paginationLabel.js`, dan `swalHtml.js` (`HTMLElement` via `.textContent`); mengganti seluruh `dangerouslySetInnerHTML` di `Berita/Show.jsx`, `Berita/Index.jsx`, `Pagination.jsx`, dan 4 tabel paginasi; mengganti 30+ `Swal.fire({ html })` dinamis dengan DOM node aman; menegakkan rule `react/no-danger: error` di `eslint.config.js` dengan allowlist tunggal `SafeHtml.jsx`.
- File: `eslint.config.js`, `resources/js/Components/Shared/SafeHtml.jsx`, `resources/js/lib/paginationLabel.js`, `resources/js/lib/swalHtml.js`, 40+ halaman React Tenant
- Commit: `72d07e5`
- Test: `npx eslint resources/js` (0 errors, 1 pre-existing warning `react-hooks/exhaustive-deps`), `npm run build` sukses
- Dampak/risiko: Komponen baru yang memakai `dangerouslySetInnerHTML` akan ditolak oleh ESLint kecuali lewat `SafeHtml.jsx`.
- Rollback: `git revert 72d07e5`
- Tindakan manual: Jalankan `npm run build` pada deployment produksi.

## [10:15] security -- Perketatan CSP produksi bebas unsafe-inline/unsafe-eval
- Ringkasan: Memperketat `CspNonceMiddleware` agar di `APP_ENV=production` menghapus `'unsafe-inline'`, `'unsafe-eval'`, `script-src-attr 'unsafe-inline'`, host dev Vite (`5173–5175`), dan CDN tidak terpakai; menambahkan `script-src-attr 'none'`, `frame-ancestors 'self'`, serta `nonce` pada print template `tidak-mampu-anak.blade.php`.
- File: `app/Http/Middleware/CspNonceMiddleware.php`, `resources/views/surat/templates/tidak-mampu-anak.blade.php`, `tests/Feature/SecurityHeadersTest.php`
- Commit: `fa4f9b2`
- Test: `PASS Tests\Feature\SecurityHeadersTest` (3 passed, 36 assertions)
- Dampak/risiko: Inline script atau event attribute HTML tanpa nonce akan diblokir browser di produksi.
- Rollback: `git revert fa4f9b2`
- Tindakan manual: Pastikan aset `public/build` terbaru terpasang (`npm run build`) sebelum deploy.

## [10:25] security -- Mitigasi SSRF & path traversal di DesaInfoApiController::getGeoJson
- Ringkasan: Menghapus `Http::get($storedUrl)` dan `file_get_contents()` pada `getGeoJson()`; membatasi pembacaan GeoJSON hanya ke disk storage tepercaya dengan validasi `..`, karakter kontrol, skema `http`/`https` khusus otoritas storage terkonfigurasi (menolak IP privat/loopback/metadata di produksi), path `geojson/*.geojson`, `realpath` di dalam root disk lokal, batas ukuran 10 MB, dan validasi struktur GeoJSON.
- File: `app/Http/Controllers/Api/DesaInfoApiController.php`
- Commit: `fdd0c0f`
- Test: Tercakup di `SsrfAndTlsHardeningTest`
- Dampak/risiko: URL eksternal di luar storage desa tidak lagi di-fetch oleh backend.
- Rollback: `git revert fdd0c0f`
- Tindakan manual: Tidak ada.

## [10:30] security -- Verifikasi TLS terkontrol pada SyncPbbMapagbumiJob & pengujian SSRF/TLS
- Ringkasan: Menghapus `withoutVerifying()` permanen pada `SyncPbbMapagbumiJob`; menambahkan `services.mapagbumi` (`PBB_SYNC_VERIFY_TLS` default `true`, hanya izinkan `false` saat `APP_ENV=local`, serta dukungan `PBB_SYNC_CA_BUNDLE`), membersihkan NOP numerik + array query, serta merahasiakan NOP/URL dari pesan log error. Menambahkan suite `SsrfAndTlsHardeningTest`.
- File: `app/Jobs/SyncPbbMapagbumiJob.php`, `config/services.php`, `.env.example`, `tests/Feature/SsrfAndTlsHardeningTest.php`
- Commit: `4dac096`
- Test: `PASS Tests\Feature\SsrfAndTlsHardeningTest` (5 passed, 34 assertions), `php artisan test` penuh: `188 passed (1127 assertions)`, Pint passed
- Dampak/risiko: Sinkronisasi PBB Mapagbumi di produksi mewajibkan rantai sertifikat TLS valid atau penyediaan `PBB_SYNC_CA_BUNDLE` (karena server daerah saat ini mengembalikan `cURL error 60` tanpa intermediate/CA bundle).
- Rollback: `git revert 4dac096`
- Tindakan manual: Jika job sync PBB dijalankan di produksi, pasang CA bundle / intermediate certificate resmi server Mapagbumi dan atur `PBB_SYNC_CA_BUNDLE` di `.env` produksi.

## [10:40] chore -- Persiapan rilis v2.3.0
- Ringkasan: Menaikkan `VERSION` ke `2.3.0` (MINOR untuk endpoint baru unggah gambar berita dan perintah Artisan migrasi/sanitasi + hardening XSS/SSRF/CSP/TLS), memperbarui `CHANGELOG.md` dan `docs/COMPATIBILITY.md`.
- File: `VERSION`, `CHANGELOG.md`, `docs/COMPATIBILITY.md`, `docs/changelogs/2026-12-13_xss_ssrf_hardening.md`
- Commit: (commit rilis `chore(release): v2.3.0`)
- Test: Full suite `php artisan test`, `./vendor/bin/pint --test`, `npx eslint resources/js`, `npm run build`
- Dampak/risiko: Tidak ada breaking change protokol proxy (`CIBATU-PROXY-V2` tetap kompatibel).
- Rollback: `git revert <commit_rilis>`
- Tindakan manual: Jalankan migrasi berita lama (`--dry-run` lalu `--apply`), `npm run build`, dan `git tag -a v2.3.0` setelah merge ke `main`.
