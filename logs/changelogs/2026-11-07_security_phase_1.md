# Changelog — 2026-11-07 (Security Phase 1 & Agent Guidelines)

Dokumen ini mencatat seluruh perubahan pada branch `fix/security-phase-1`.

---

## [23:28] build — Menambahkan .dockerignore dan perbaikan build Dockerfile.prod
- Ringkasan: Membuat berkas `.dockerignore` untuk mengecualikan `.env*`, `.git`, `tests`, `scratch`, dan file sementara lainnya dari image Docker produksi. Memperbarui `Dockerfile.prod` agar menjalankan `composer install --no-dev` di dalam kontainer secara mandiri.
- File: `.dockerignore`, `Dockerfile.prod`, `.gitignore`
- Commit: `ebd5bc2`
- Test: Dockerfile build syntax check
- Dampak/risiko: Image Docker sekarang tidak menyertakan `.env` atau `.git`, aman dipush ke registry.
- Rollback: `git revert ebd5bc2`
- Tindakan manual: Pastikan pada build Docker produksi lokal, `.env` dipasang via environment runtime / secret manager.

---

## [23:31] test — Konfigurasi SQLite in-memory test runner & guard migrasi MySQL
- Ringkasan: Menambahkan driver guard `if (DB::getDriverName() === 'mysql')` pada statement `ALTER TABLE ... MODIFY COLUMN` di 3 migrasi agar kompatibel saat diuji dengan SQLite in-memory pada PHPUnit.
- File: `phpunit.xml`, `database/migrations/2026_04_27_185741_update_surat_pengajuans_for_flexibility.php`, `database/migrations/2026_06_03_162012_add_alasan_kurang_to_aset_mutasi_and_update_asal_usul_enum.php`, `database/migrations/2026_06_04_160841_alter_jenis_peraturan_in_peraturan_desas_table.php`, `database/migrations/2026_06_06_160836_simplify_asal_usul_enum_in_aset_inventaris.php`, `database/migrations/2026_06_11_194409_add_tte_to_penandatangan_enum.php`, `database/migrations/2026_05_18_032917_add_bidang_fields_to_apbdes_table.php`
- Commit: `806206a`
- Test: `php artisan test --filter=PendudukTest` (2 passed), `php artisan test --filter=KartuKeluargaTest` (3 passed)
- Dampak/risiko: Pengujian unit dan feature dapat berjalan cepat tanpa membutuhkan server MySQL eksternal.
- Rollback: `git revert 806206a`
- Tindakan manual: Tidak ada.

---

## [23:42] docs — Menetapkan standar aturan kerja AI agent (AGENTS.md)
- Ringkasan: Membuat berkas `AGENTS.md` di root repositori sebagai panduan operasional AI agent, mencakup alur kerja git, konvensi commit, perlindungan PII, larangan destruktif, standar kode, dan checklist Definition of Done.
- File: `AGENTS.md`, `logs/changelogs/2026-11-07_security_phase_1.md`
- Commit: `1cee226`
- Test: Line count verification (<150 baris: 94 baris)
- Dampak/risiko: Menjadi acuan kerja AI agent berikutnya agar tidak merusak codebase atau membocorkan data warga.
- Rollback: `git rm AGENTS.md`
- Tindakan manual: Tidak ada.

---

## [23:46] security — Pembagian RBAC granular untuk Surat, Backup, dan Audit Log
- Ringkasan: Menerapkan pemisahan hak akses granular. Mengunci penghapusan surat hanya untuk `surat.delete` (dicabut dari staf/viewer/admin biasa). Mengunci restore backup dan clear audit log hanya untuk `Super Admin` (`backup.restore`, `audit.manage`). Mengunci aksi create/download/delete backup ke permission `backup.*`. Menyediakan migrasi idempotent `2026_11_07_000001_seed_granular_rbac_permissions.php` dan seeder.
- File: `database/migrations/2026_11_07_000001_seed_granular_rbac_permissions.php`, `config/permissions.php`, `database/seeders/RolesAndPermissionsSeeder.php`, `app/Http/Controllers/Tenant/Pelayanan/SuratPengajuanController.php`, `app/Http/Controllers/Tenant/Admin/BackupController.php`, `app/Http/Controllers/Tenant/Admin/AuditLogController.php`, `routes/tenant/admin.php`, `app/Services/Pelayanan/SuratPengajuanService.php`, `tests/Feature/AuthorizationGranularTest.php`
- Commit: `db103b7`
- Test: `php artisan test --filter=AuthorizationGranularTest` (4 passed, 7 assertions)
- Dampak/risiko: Pengguna dengan hak akses viewer atau staf biasa tidak bisa lagi menghapus surat, merestore database, atau menghapus log audit.
- Rollback: `git revert HEAD`
- Tindakan manual: Jalankan `php artisan migrate` di server produksi saat deployment agar permission granular terpasang.

---

## [23:50] security — Pengamanan prosedur restore database & validasi integritas backup zip
- Ringkasan: Menambahkan validasi integritas berkas backup zip sebelum diekstrak (memastikan arsip valid dan memuat berkas SQL), mencegah eksploitasi path traversal pada nama berkas backup, dan secara otomatis membuat snapshot backup cadangan database terbaru (`pre_restore_safety_*`) sebelum proses penulisan/DROP TABLE database dilakukan. Apabila pembuatan backup pengaman gagal, operasi restore langsung dibatalkan demi keamanan data.
- File: `app/Services/System/BackupService.php`, `tests/Feature/BackupSafetyTest.php`
- Commit: `d49eaa6`
- Test: `php artisan test --filter=BackupSafetyTest` (5 passed, 9 assertions)
- Dampak/risiko: Prosedur restore kini aman dari kegagalan parsial; jika berkas zip rusak atau backup pengaman gagal, data produksi yang ada tetap utuh.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [23:54] security — Pembersihan pencatatan PII warga dari application log
- Ringkasan: Menghapus seluruh pencatatan data pribadi sensitif (PII) dari log aplikasi Laravel. Menghapus NIK dan tanggal lahir dari debug logging `BantuanSosialController::checkByNik`, mengganti parameter NIK menjadi boolean/metadata pada `PublicApiProxyController`, masking NIK pada `BsreService`, serta mencegah pencatatan full data dump warga pada `StoreSuratAction` dan `MutasiService`.
- File: `app/Http/Controllers/Api/BantuanSosialController.php`, `app/Http/Controllers/Api/PublicApiProxyController.php`, `app/Actions/Surat/StoreSuratAction.php`, `app/Services/BsreService.php`, `app/Services/Kependudukan/MutasiService.php`, `tests/Feature/BantuanSosialNoPiiLogTest.php`
- Commit: `552369b`
- Test: `php artisan test --filter=BantuanSosialNoPiiLogTest` (2 passed, 5 assertions)
- Dampak/risiko: Berkas log aplikasi sekarang steril dari data pribadi warga (UU PDP compliance), tanpa mengurangi kemampuan observabilitas sistem.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [23:56] security — Pendaftaran Security Headers ke grup middleware web
- Ringkasan: Mendaftarkan `AdminSecurityMiddleware` ke grup middleware `web` di `bootstrap/app.php` untuk memastikan setiap respon HTTP mengembalikan security headers standar (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `X-XSS-Protection: 1; mode=block`, `Referrer-Policy: strict-origin-when-cross-origin`). Berdasarkan analisis risiko, filter string naif SQLi/XSS dinonaktifkan demi mencegah false positive pada konten editor berita (HTML) dan formulir warga, di mana perlindungan injection telah dijamin oleh Eloquent PDO Parameter Binding dan React JSX escaping.
- File: `app/Http/Middleware/AdminSecurityMiddleware.php`, `bootstrap/app.php`, `tests/Feature/SecurityHeadersTest.php`
- Commit: `de1c14f`
- Test: `php artisan test --filter=SecurityHeadersTest` (1 passed, 9 assertions)
- Dampak/risiko: Melindungi aplikasi dari serangan clickjacking, MIME confusion, dan kebocoran referrer tanpa mengganggu fungsionalitas input form atau editor konten.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [23:58] chore — Dokumentasi rekomendasi enkripsi sesi dan secure cookie di .env.example
- Ringkasan: Memperbarui template environment `.env.example` dengan rekomendasi keamanan produksi `SESSION_ENCRYPT=true` dan `SESSION_SECURE_COOKIE=true` disertai panduan konfigurasi SSL/HTTPS untuk mencegah sniffing cookie dan kebocoran payload sesi. Berkas `.env` lokal tidak diubah.
- File: `.env.example`
- Commit: `477439a`
- Test: Verifikasi diff konfigurasi
- Dampak/risiko: Memandu deployment server baru/produksi agar langsung menggunakan konfigurasi sesi yang aman.
- Rollback: `git revert HEAD`
- Tindakan manual: Pada server produksi yang sudah berjalan dengan HTTPS, pastikan `SESSION_ENCRYPT=true` dan `SESSION_SECURE_COOKIE=true` sudah diset pada file `.env` server.

---

## [00:03] fix — Audit dependensi npm dan perbaikan patch keamanan modul frontend
- Ringkasan: Menjalankan audit dependensi riil (`npm audit` & `composer audit`). Menambal 14 kerentanan frontend (3 critical dan 9 high CVE pada axios, tinymce, vite v8.3.6, postcss, shell-quote, dompurify, source-map-js) menggunakan patch semver kompatibel via `npm audit fix --legacy-peer-deps`. Melakukan kompilasi aset produksi (`npm run build` berhasil 100%). Pada sisi backend (`composer audit`), tercatat advisory pada `dompdf/dompdf` (<3.1.6) dan `symfony/*`, di mana pembaruan tertahan akibat kendala jaringan lokal PHP cURL timeout (curl error 28) ke Packagist dan dicatat dalam checklist tindakan manual server.
- File: `package-lock.json`
- Commit: `a1b3aa6`
- Test: `npm run build` (lulus tanpa error, 5299 modul), `php artisan test` (12 passed, 30 assertions)
- Dampak/risiko: Menutup celah keamanan XSS, Prototype Pollution, dan Arbitrary File Disclosure pada pustaka aset frontend.
- Rollback: `git checkout HEAD~1 package-lock.json`
- Tindakan manual: Jalankan `composer update dompdf/dompdf --with-dependencies` di server produksi saat tersambung stabil ke repo Packagist.

---

## [01:52] security — Pembatasan izin backup.download khusus untuk Super Admin
- Ringkasan: Memperketat penugasan hak akses pada `RolesAndPermissionsSeeder.php` dengan mengecualikan `backup.download` dari role 'Admin Desa', sehingga hak mengunduh arsip pangkalan data backup desa secara eksklusif hanya dimiliki oleh 'Super Admin' (Admin Desa hanya memiliki izin `backup.view` dan `backup.create`). Menambahkan unit feature test `BackupPermissionTest` untuk memverifikasi penegakan otorisasi HTTP 403 Forbidden bagi Admin Desa.
- File: `database/seeders/RolesAndPermissionsSeeder.php`, `tests/Feature/BackupPermissionTest.php`
- Commit: `67a292e`
- Test: `php artisan test --filter=BackupPermissionTest` (3 passed, 11 assertions)
- Dampak/risiko: Mencegah staf level Admin Desa mengunduh raw dump database desa yang memuat seluruh PII warga Cibatu.
- Rollback: `git revert 67a292e`
- Tindakan manual: Jalankan `php artisan db:seed --class=RolesAndPermissionsSeeder` di server agar pembaruan permission terpasang.

---

## [01:54] build — Perbaikan tag image FrankenPHP dan pembuatan direktori runtime di Dockerfile.prod
- Ringkasan: Mengoreksi tag base image Dockerfile produksi dari `dunglas/frankenphp:latest-php8.4-alpine` (yang tidak tersedia di Docker Hub) menjadi `dunglas/frankenphp:php8.4-alpine`. Menambahkan pembuatan direktori runtime yang dibutuhkan Laravel (`storage/framework/cache/data`, `sessions`, `views`, `logs`, dan `bootstrap/cache`) dengan permission www-data 775, serta menyertakan `php artisan package:discover --ansi` pada tahap build image. Pengujian kontainer berhasil berjalan hingga menyajikan halaman web Laravel Inertia.
- File: `Dockerfile.prod`
- Commit: `606b9be`
- Test: `docker build -f Dockerfile.prod -t desa-cibatu-prod .` (exit 0), `docker run -d --name test-cibatu-prod -p 8088:80 ...` (berhasil melayani respon HTML Inertia)
- Dampak/risiko: Image Docker produksi dapat di-build mandiri secara reproducible tanpa mengandalkan volume mount host.
- Rollback: `git revert 606b9be`
- Tindakan manual: Tidak ada.
