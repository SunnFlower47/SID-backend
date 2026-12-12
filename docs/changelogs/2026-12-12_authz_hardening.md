# Changelog — 2026-12-12 (Authorization & RBAC Hardening — v2.2.0)

Dokumen ini mencatat seluruh perubahan pada branch `chore/authz-hardening` (berbasis `main` @ `849744f`).

---

## [15:57] feat(rbac) — Permission granular baru, role Kepala Desa, migrasi idempotent & tes paritas
- Ringkasan: Menambahkan 4 permission baru (`buku_administrasi.view`, `buku_administrasi.export`, `surat.tte`, `aset_inventaris.export`) ke `config/permissions.php`. Membuat migrasi idempotent `2026_12_12_000001_harden_rbac_permissions_and_roles.php` yang menambahkan role baru `Kepala Desa` (seluruh `*.view` milik `Viewer` + `surat.tte`, tanpa mengubah role akun pengguna yang sudah ada) serta menyelaraskan izin `Admin Desa` (mencabut `roles.*`, `backup.download/delete/restore`, `audit.manage`, `surat.delete`, `surat.tte`, `penduduk.force_delete`). Memperbaiki bug nama `settings.roles.*` → `roles.*` di `RolesAndPermissionsSeeder.php` dan menetapkan akun seeder `kepaladesa@desacibatu.com` ke role `Kepala Desa`.
- File: `config/permissions.php`, `database/migrations/2026_12_12_000001_harden_rbac_permissions_and_roles.php`, `database/seeders/RolesAndPermissionsSeeder.php`, `tests/Feature/RbacParityTest.php`
- Commit: `4a6c58b`
- Test: `php artisan test --filter=RbacParityTest` (PASS, 2 passed, 24 assertions), `php vendor/bin/pint --dirty --test` (PASS)
- Dampak/risiko: Akun pengguna lama tidak berubah role; pemilik proyek perlu menetapkan role `Kepala Desa` secara manual ke akun pejabat penandatangan TTE bila sebelumnya masih memakai `Viewer`.
- Rollback: `php artisan migrate:rollback --step=1 && php artisan permission:cache-reset && git revert 4a6c58b`
- Tindakan manual: Jalankan `php artisan migrate && php artisan permission:cache-reset`.

---

## [15:59] security — Anti-eskalasi hierarki role ketat & audit log RBAC di SettingsController
- Ringkasan: Membuat `RoleHierarchyService` (`Super Admin=100`, `Admin Desa=80`, `Staf Desa=50`, `Kepala Desa=20`, `Viewer=20`, custom=`30`). Menegakkan aturan target akun & role yang ditetapkan wajib *strictly lower* dari pelaku, direct permission per pengguna khusus `Super Admin`, larangan mengubah role/permission diri sendiri, proteksi `Super Admin` terakhir, proteksi rename/hapus role `Super Admin`, dan pencatatan audit log kategori `rbac` (tanpa password/PII). Memindahkan seluruh `Gate::authorize` dan guard keluar `try/catch` agar respons HTTP `403` deterministik.
- File: `app/Services/Security/RoleHierarchyService.php`, `app/Http/Controllers/Tenant/Admin/SettingsController.php`, `tests/Feature/SettingsPrivilegeEscalationTest.php`
- Commit: `c49d294`
- Test: `php artisan test --filter=SettingsPrivilegeEscalationTest` (PASS, 5 passed, 35 assertions), `php vendor/bin/pint --dirty --test` (PASS)
- Dampak/risiko: `Admin Desa` kini hanya dapat mengelola `Staf Desa`, `Kepala Desa`, dan `Viewer`; akun `Admin Desa` baru hanya dibuat oleh `Super Admin`.
- Rollback: `git revert c49d294`
- Tindakan manual: Tidak ada.

---

## [16:02] security — Otorisasi granular BukuAdministrasi, Export, TrashPenduduk, TTE & audit log ekspor
- Ringkasan: Menerapkan izin granular pada `BukuAdministrasiController` (beserta allowlist 23 slug dan cek lapis kedua `penduduk.view`/`penduduk.export` untuk 5 buku PII), mengganti `can:settings.view` pada `ExportController` dengan izin per modul (dan `can:penduduk.export` pada `/penduduk/export-dinamis`), mengunci `TrashPendudukController` ke `penduduk.restore`/`penduduk.force_delete`, dan mengunci `TteController::sign` ke `surat.tte` (route middleware + `Gate::authorize`). Menambahkan audit log kategori `export` (pelaku, jenis ekspor, format, jumlah baris, tanpa PII) pada seluruh aksi ekspor.
- File: `app/Http/Controllers/Tenant/Administrasi/BukuAdministrasiController.php`, `app/Http/Controllers/Tenant/Admin/ExportController.php`, `app/Http/Controllers/Tenant/Kependudukan/TrashPendudukController.php`, `app/Http/Controllers/Tenant/TteController.php`, `routes/tenant/kependudukan.php`, `routes/tenant/pelayanan.php`, `tests/Feature/ModuleAuthorizationHardeningTest.php`
- Commit: `c0b602c`
- Test: `php artisan test --filter=ModuleAuthorizationHardeningTest` (PASS, 4 passed, 67 assertions), `php vendor/bin/pint --dirty --test` (PASS)
- Dampak/risiko: `Staf Desa` kini dapat mengakses ekspor modul pelayanan; `Viewer` terblokir dari ekspor/Trash/TTE; `Admin Desa` terblokir dari `forceDelete` dan `surat.tte`.
- Rollback: `git revert c0b602c`
- Tindakan manual: Tidak ada.

---

## [16:05] security — Otorisasi BantuanSosial (+scopeBindings), Pengaduan, CheckDomisili & hardening 4 AJAX Mutasi
- Ringkasan: Menambahkan otorisasi granular pada `BantuanSosialController` dan memperbaiki bug FormRequest `'pelayanan_informasi'` → `bantuan_sosial.create`/`edit`/`manage_penerima`, menambahkan `scopeBindings()` + mapping `childRouteBindingRelationshipName` pada `BantuanSosial` untuk mencegah bypass kunci program selesai lintas ID. Menambahkan izin CRUD lengkap pada `Tenant\Pelayanan\PengaduanController`, izin pada `CheckDomisiliController`, serta izin + `throttle:60,1` + minimal 3 karakter + limit hasil + kolom minimal pada 4 endpoint AJAX `MutasiController`.
- File: `app/Models/BantuanSosial.php`, `app/Http/Controllers/Tenant/Pelayanan/BantuanSosialController.php`, `app/Http/Requests/BantuanSosial/*.php`, `app/Http/Controllers/Tenant/Pelayanan/PengaduanController.php`, `app/Http/Controllers/Tenant/Api/CheckDomisiliController.php`, `app/Http/Controllers/Tenant/Kependudukan/MutasiController.php`, `routes/tenant/pelayanan.php`, `routes/tenant/kependudukan.php`, `tests/Feature/PelayananAndMutasiAuthzTest.php`
- Commit: `5faea42`
- Test: `php artisan test --filter=PelayananAndMutasiAuthzTest` (PASS, 3 passed, 63 assertions), `php vendor/bin/pint --dirty --test` (PASS)
- Dampak/risiko: Memulihkan akses simpan/edit Bantuan Sosial bagi `Staf Desa` & `Admin Desa`; pencarian <3 karakter pada AJAX Mutasi kini mengembalikan array kosong.
- Rollback: `git revert 5faea42`
- Tindakan manual: Tidak ada.

---

## [16:08] security — Hardening validasi upload & izin DesaSettingsController serta penghapusan reset()
- Ringkasan: Menghapus permanen `DesaSettingsController::reset()` dan rute `POST /settings/desa/reset` (0 pemanggil di frontend). Memisahkan izin `settings.view`/`settings.edit`/`settings.export`/`settings.import`. Menambahkan validasi ketat berbasis isi/MIME pada upload gambar (`png/jpg/webp`, maks 2 MB, menolak SVG dan polyglot `.php`, `getimagesize`) dan GeoJSON (maks 5 MB, validasi struktur GeoJSON), penamaan UUID berbasis `$file->extension()`, dan penyimpanan ke disk publik eksplisit (`public`/`s3`). Menambahkan validasi ukuran & anti-SSRF pada `import()`.
- File: `app/Http/Controllers/Tenant/Admin/DesaSettingsController.php`, `routes/tenant/admin.php`, `tests/Feature/DesaSettingsSecurityTest.php`
- Commit: `dacc7ec`
- Test: `php artisan test --filter=DesaSettingsSecurityTest` (PASS, 3 passed, 13 assertions), `StorageDiskExplicitTest` (PASS), `php vendor/bin/pint --dirty --test` (PASS)
- Dampak/risiko: Logo berformat SVG tidak lagi dapat diunggah demi mencegah Stored XSS; unggahan wajib PNG/JPG/WebP.
- Rollback: `git revert dacc7ec`
- Tindakan manual: Tidak ada.

---

## [16:11] security — Isolasi notifikasi per pengguna (`user_notification_reads`) & whitelist Pengaduan publik
- Ringkasan: Menambahkan tabel `user_notification_reads` untuk menyimpan status baca notifikasi per `user_id` dan memfilter `NotificationController` berdasarkan izin `surat.view` & `pengaduan.view`. **Perubahan perilaku**: `POST /notifications/mark-read` tidak lagi mengubah status bisnis `SuratPengajuan`/`Pengaduan` ke `diproses` — perpindahan status bisnis kini sepenuhnya melalui aksi eksplisit di halaman modul. Hasil pemeriksaan UI (`Navbar.jsx` & `Tenant/Notification/Index.jsx`): tidak ada alur UI yang bergantung pada perubahan status otomatis ke `diproses` (`Navbar.jsx` sudah memakai `read_at`, dan diperbaiki agar mengirim `type` bersama `id`; `Notification/Index.jsx` diperbarui memakai `!notif.read_at`). Mengganti `$request->all()` pada `Api/PengaduanController::submit` dengan whitelist 11 field publik (mengabaikan `tanggapan`, `tanggal_tanggapan`, `user_id`, dan memaksa `status = 'baru'`).
- File: `database/migrations/2026_12_12_000002_create_user_notification_reads_table.php`, `app/Models/UserNotificationRead.php`, `app/Http/Controllers/Api/NotificationController.php`, `resources/js/Components/Layout/Navbar.jsx`, `resources/js/Pages/Tenant/Notification/Index.jsx`, `app/Http/Controllers/Api/PengaduanController.php`, `tests/Feature/NotificationAndPublicPengaduanSecurityTest.php`
- Commit: `1f28697`
- Test: `php artisan test --filter=NotificationAndPublicPengaduanSecurityTest` (PASS, 2 passed, 22 assertions), `PengaduanStorageTest` (PASS, 6 passed), `php vendor/bin/pint --dirty --test` (PASS)
- Dampak/risiko: Staf/admin yang sebelumnya terbiasa klik notifikasi untuk otomatis mengubah status surat ke `diproses` kini harus menggunakan tombol perubahan status di halaman detail surat/pengaduan.
- Rollback: `php artisan migrate:rollback --step=1 && git revert 1f28697`
- Tindakan manual: Jalankan `php artisan migrate && npm run build`.

---

## [16:14] chore(release) — Persiapan rilis v2.2.0
- Ringkasan: Menaikkan `VERSION` dari `2.1.0` ke `2.2.0`, memperbarui `CHANGELOG.md`, `docs/COMPATIBILITY.md`, dan melengkapi changelog harian ini.
- File: `VERSION`, `CHANGELOG.md`, `docs/COMPATIBILITY.md`, `docs/changelogs/2026-12-12_authz_hardening.md`
- Commit: *(commit release ini)*
- Test: Seluruh suite `php artisan test`, `php vendor/bin/pint --test` (penuh), `npm run build`, diff `route:list`, dan migrasi + verifikasi DB dev.
- Dampak/risiko: Rendah (minor release, kompatibel dengan `cibatu-vibe-ai v2.0.x`).
- Rollback: `git revert <commit_hash>`
- Tindakan manual: Merge `chore/authz-hardening` ke `main`, buat tag `v2.2.0`, jalankan `php artisan migrate && php artisan permission:cache-reset && npm run build` di produksi, dan tetapkan role `Kepala Desa` ke akun pejabat TTE bila diperlukan.
