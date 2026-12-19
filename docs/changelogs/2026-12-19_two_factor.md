# Changelog Harian -- 2026-12-19 (Implementasi 2FA TOTP & Verifikasi Docker Produksi)

Branch: `feat/two-factor` (base `main` @ `7e088304b1914f77d80f46d13e02af2f9106ab98`, `VERSION` `2.4.1`).

## [20:00] chore -- Tambah skrip verify-docker-prod.sh dan panduan VM
- Ringkasan: Menambahkan `scripts/verify-docker-prod.sh` untuk membangun `Dockerfile.prod` dan memverifikasi `/up` serta `/login` mengembalikan HTTP `200` tanpa override FrankenPHP/Caddy, menggunakan `APP_KEY` acak sementara dan SQLite sementara tanpa membaca/menulis `.env`. Menambahkan panduan eksekusi via `git archive` di VM Docker.
- File: `scripts/verify-docker-prod.sh`, `docs/runbooks/verify-docker-prod.md`
- Commit:
- Test: Belum dijalankan di host Windows (Docker tidak terpasang). Disiapkan untuk dijalankan pemilik proyek di VM `192.168.1.74` (`[Belum terbukti]`).
- Dampak/risiko: Tidak memengaruhi runtime aplikasi produksi maupun berkas `.env`.
- Rollback: `git revert <hash_commit>` atau hapus kedua berkas baru.
- Tindakan manual: Jalankan panduan di `docs/runbooks/verify-docker-prod.md` pada VM Docker dan verifikasi output `[PASS]`.

## [20:05] feat -- Tambah skema 2FA, User hidden/casts, allowlist Inertia, dan config
- Ringkasan: Menambahkan 5 kolom nullable 2FA di tabel `users`, menyembunyikan `two_factor_secret`, `two_factor_recovery_codes`, dan `two_factor_last_used_timestep` di `User::$hidden` (tidak fillable) dengan cast `encrypted`, membatasi shared props `auth.user` di `HandleInertiaRequests` ke daftar field eksplisit (`id`, `name`, `email`, `roles`, `two_factor_enabled`, `two_factor_enforced`, `two_factor_grace_until`), serta menambahkan konfigurasi `auth.two_factor` tanpa kill-switch `TWO_FACTOR_ENABLED`. Membuktikan `APP_PREVIOUS_KEYS` bekerja pada atribut terenkripsi Laravel `v12.77.0`.
- File: `database/migrations/2026_12_19_000001_add_two_factor_columns_to_users_table.php`, `app/Models/User.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `config/auth.php`, `.env.example`, `tests/Feature/Auth/TwoFactorSchemaAndEncryptionTest.php`
- Commit:
- Test: PASS `Tests\Feature\Auth\TwoFactorSchemaAndEncryptionTest` (5 passed, 64 assertions); Pint passed.
- Dampak/risiko: Kolom baru nullable sehingga aman bagi data lama. `auth.user` tidak lagi membawa atribut model di luar allowlist (frontend terverifikasi hanya memakai `id`, `name`, `email`).
- Rollback: `git revert <hash_commit>` diikuti `php artisan migrate:rollback --step=1`.
- Tindakan manual: Jalankan `php artisan migrate` dan salin opsi `TWO_FACTOR_*` dari `.env.example` ke `.env` produksi saat rollout dimulai.

## [20:10] feat -- Implementasi TwoFactorService (TOTP atomik, recovery code, QR SVG luring)
- Ringkasan: Menambahkan `TwoFactorService` memakai `pragmarx/google2fa` (`v8.0.3`, window ±1, konversi counter 30s dan `oldCounter = $lastUsedTimestep ?? 0` agar selalu mengembalikan timestep integer), update bersyarat atomik dalam `DB::transaction()` untuk mencegah replay/race, konsumsi recovery code atomik memakai `lockForUpdate()` (8 kode format `XXXXX-XXXXX` di-hash), serta QR `otpauth://` SVG data-URI luring memakai `chillerlan/php-qrcode` `QRMarkupSVG`.
- File: `app/Services/Auth/TwoFactorService.php`, `tests/Unit/TwoFactorServiceTest.php`
- Commit:
- Test: PASS `Tests\Unit\TwoFactorServiceTest` (5 passed, 44 assertions); Pint passed.
- Dampak/risiko: Menambah service baru tanpa mengubah alur login aktif sampai middleware dipasang di commit berikutnya.
- Rollback: `git revert <hash_commit>`.
- Tindakan manual: Tidak ada.
