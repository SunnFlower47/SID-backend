# Changelog — 2026-11-08 (Pemisahan Storage Eksisting & Integrasi SeaweedFS)

Dokumen ini mencatat seluruh perbaikan bertahap pada branch `chore/storage-separation`.

---

## 📌 Backlog (Untuk Fase Berikutnya — Tidak Dikerjakan Sekarang)
1. **Pengecualian Berkas Spatie Backup**: Konfigurasi `config/backup.php` pada backup tipe file untuk mengecualikan `.env*`, `.git`, `storage/logs`, dan `storage/framework`.
2. **Editor Berita Image Upload**: Refaktor ReactQuill dari format inline Base64 menjadi upload berkas terpisah ke disk publik (`s3`/`public`).

---

## [00:43] test — Tambahkan test arsitektur untuk penegakan disk eksplisit pada penyimpanan berkas
- Ringkasan: Membuat unit architecture test `StorageDiskExplicitTest` yang secara otomatis memindai seluruh kode `app/` untuk mendeteksi pemanggilan `store()`, `storeAs()`, atau `Storage::put()` yang tidak menentukan parameter disk secara eksplisit, guna mencegah regresi kebocoran berkas sensitif ke disk publik.
- File: `tests/Unit/Architecture/StorageDiskExplicitTest.php`
- Commit: `901693f`
- Test: `php artisan test --filter=StorageDiskExplicitTest` (berhasil mendeteksi 11 pelanggaran eksisting yang akan diperbaiki bertahap)
- Dampak/risiko: Tidak ada dampak runtime, menjadi guard rail arsitektur codebase.
- Rollback: `git rm tests/Unit/Architecture/StorageDiskExplicitTest.php`
- Tindakan manual: Tidak ada.

---

## [00:45] refactor — Hapus route unduh generik tidak aman /file/download/{path}
- Ringkasan: Menghapus route generik `/file/download/{path}` pada `routes/web.php` dan fungsi pembantu `StorageHelper::downloadFile` setelah diverifikasi secara menyeluruh bahwa tidak ada kode frontend, backend, blade, email, atau export yang menggunakannya. Menutup celah pengunduhan berkas privat via encoding base64 tanpa otorisasi.
- File: `routes/web.php`, `app/Helpers/StorageHelper.php`
- Commit: `98f8068`
- Test: Grep verifikasi 0 pemanggil, `php artisan route:list`
- Dampak/risiko: Menghilangkan endpoint rentan tanpa mengganggu modul aktif.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [00:47] security — Hardening disk local dengan menonaktifkan HTTP direct serving ('serve' => false)
- Ringkasan: Mengubah opsi `'serve' => false` pada disk `'local'` (`config/filesystems.php`). Telah diverifikasi melalui pemindaian kode bahwa tidak ada pemanggilan `temporaryUrl()` maupun `Storage::disk('local')->url()` di seluruh `app/` dan `resources/`. Mencegah disk privat dilayani langsung oleh server tanpa kontrol otorisasi controller.
- File: `config/filesystems.php`
- Commit: `12ad946`
- Test: Verifikasi grep 0 temuan direct URL, `php artisan config:clear`
- Dampak/risiko: Memastikan berkas di `storage/app/private` hanya dapat diakses melalui controller terotorisasi.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [00:49] feat — Kunci lampiran surat ke disk private dengan nama UUID dan unduhan terotorisasi
- Ringkasan: Mengganti penamaan berkas fisik lampiran surat pengajuan dari pola berbasis NIK menjadi UUID acak (`Str::uuid()`), mengunci penyimpanan berkas ke disk privat `'local'`, menghapus fallback disk public/s3 pada controller unduh admin, serta menambahkan test feature otorisasi unduhan lampiran (izin `surat.view`). Juga menambahkan konfigurasi SQLite in-memory dan database migration guards untuk kelancaran test suite.
- File: `app/Http/Controllers/Api/SuratPengajuanApiController.php`, `app/Http/Controllers/Tenant/Pelayanan/SuratPengajuanController.php`, `app/Services/Pelayanan/SuratPengajuanService.php`, `phpunit.xml`, `database/migrations/*`, `tests/Feature/Storage/LampiranSuratStorageTest.php`
- Commit: `602f8a4`
- Test: `php artisan test --filter=LampiranSuratStorageTest` (2 passed)
- Dampak/risiko: Nama berkas pada storage tidak lagi mengekspos NIK pengaju; pengunduhan berkas privat terisolasi di disk local dengan perlindungan otorisasi.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [00:52] feat — Kunci foto pengaduan warga ke disk private dengan nama UUID dan penampil foto terotorisasi
- Ringkasan: Mengubah penyimpanan foto pengaduan (pada API publik dan Controller Tenant) agar selalu disimpan di disk privat `'local'` dengan nama file UUID acak (`Str::uuid()`), membuat endpoint terotorisasi `GET /pengaduan/{pengaduan}/foto/{index}` yang dilindungi `Gate::authorize('pengaduan.view')`, memperbarui komponen React `Show.jsx` untuk memanggil endpoint terotorisasi, serta menambahkan test feature pengujian izin akses foto dan upload UUID.
- File: `app/Http/Controllers/Api/PengaduanController.php`, `app/Http/Controllers/Tenant/Pelayanan/PengaduanController.php`, `routes/tenant/pelayanan.php`, `resources/js/Pages/Tenant/Pengaduan/Show.jsx`, `tests/Feature/Storage/PengaduanStorageTest.php`
- Commit: `cd2d650`
- Test: `php artisan test --filter=PengaduanStorageTest` (4 passed)
- Dampak/risiko: Foto pengaduan tidak lagi terekspos langsung via `/storage/` publik; seluruh akses foto wajib melalui otorisasi user berizin.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [00:55] feat — Kunci surat balasan admin ke disk private dengan nama UUID dan unduhan terotorisasi
- Ringkasan: Mengubah penyimpanan file lampiran balasan surat (`file_balasan_admin`) pada `SuratPengajuanService` agar tersimpan secara eksplisit di disk privat `'local'` dengan nama UUID acak, membuat endpoint unduh terotorisasi `GET /admin/surat-pengajuan/{suratPengajuan}/balasan` dengan `Gate::authorize('surat.view')`, menambahkan tombol unduh pada halaman detail admin `Show.jsx`, dan menambahkan test feature otorisasi unduhan serta upload status 'selesai'.
- File: `app/Http/Controllers/Tenant/Pelayanan/SuratPengajuanController.php`, `app/Services/Pelayanan/SuratPengajuanService.php`, `routes/tenant/pelayanan.php`, `resources/js/Pages/Tenant/SuratPengajuan/Show.jsx`, `tests/Feature/Storage/SuratBalasanStorageTest.php`
- Commit: `25d12c9`
- Test: `php artisan test --filter=SuratBalasanStorageTest` (4 passed)
- Dampak/risiko: Berkas surat balasan tersimpan aman di disk privat tanpa kebocoran URL publik; akses unduhan dibatasi staf berwenang.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [00:57] feat — Kunci bukti kuitansi APBDes ke disk private dengan nama UUID dan unduhan terotorisasi
- Ringkasan: Mengunci penyimpanan berkas bukti pengeluaran APBDes pada `AnggaranService` ke disk privat `'local'` dengan penamaan UUID acak, membersihkan fallback disk publik/s3 pada controller `AnggaranController::downloadBukti`, menegakkan otorisasi `Gate::authorize('anggaran.view')`, serta menambahkan test feature pengujian izin unduh kuitansi kas desa.
- File: `app/Services/Keuangan/AnggaranService.php`, `app/Http/Controllers/Tenant/Keuangan/AnggaranController.php`, `tests/Feature/Storage/KuitansiAnggaranStorageTest.php`
- Commit: `845797b`
- Test: `php artisan test --filter=KuitansiAnggaranStorageTest` (4 passed)
- Dampak/risiko: Berkas sensitif keuangan desa (nota/kuitansi kas) terlindungi secara ketat di disk lokal dan hanya dapat diakses staf dengan izin `anggaran.view`.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [01:00] feat — Kunci dokumen mutasi kependudukan ke disk private dengan nama UUID dan unduhan terotorisasi
- Ringkasan: Mengunci penyimpanan berkas pindaian dokumen pendukung mutasi kependudukan (`dokumen_pendukung`) pada `MutasiService` ke disk privat `'local'` dengan penamaan UUID acak, menyediakan endpoint unduh terotorisasi `GET /mutasi/{mutasi}/dokumen` dengan otorisasi `Gate::authorize('mutasi.view', $mutasi)`, memperbarui tautan unduhan pada frontend `Show.jsx`, dan menambahkan test feature otorisasi pengunduhan serta upload dokumen mutasi.
- File: `app/Services/Kependudukan/MutasiService.php`, `app/Http/Controllers/Tenant/Kependudukan/MutasiController.php`, `routes/tenant/kependudukan.php`, `resources/js/Pages/Tenant/Mutasi/Show.jsx`, `tests/Feature/Storage/MutasiStorageTest.php`
- Commit: `147e402`
- Test: `php artisan test --filter=MutasiStorageTest` (4 passed)
- Dampak/risiko: Berkas kependudukan sensitif (akta lahir, surat pindah, surat nikah/cerai) tidak lagi diakses via URL publik `/storage/`, akses terkontrol oleh permission `mutasi.view`.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [01:02] feat — Kunci dokumen SK Kepala Desa ke disk private dengan nama UUID dan unduhan terotorisasi
- Ringkasan: Mengunci penyimpanan berkas SK Kepala Desa (`sekretariat/keputusan_kades`) ke disk privat `'local'` dengan penamaan UUID acak, membuat endpoint unduh terotorisasi `GET /sekretariat/keputusan-kades/{id}/download` dengan `Gate::authorize('keputusan_kades.view')`, memperbarui tautan unduh tabel `Index.jsx`, dan menambahkan test feature pengujian otorisasi unduhan dan upload SK Kades.
- File: `app/Http/Controllers/Tenant/Sekretariat/KeputusanKadesController.php`, `routes/tenant/sekretariat.php`, `resources/js/Pages/Tenant/Sekretariat/KeputusanKades/Index.jsx`, `tests/Feature/Storage/KeputusanKadesStorageTest.php`
- Commit: `0cc1a36`
- Test: `php artisan test --filter=KeputusanKadesStorageTest` (4 passed)
- Dampak/risiko: Berkas SK Kepala Desa tersimpan di disk lokal tanpa eksposur URL publik langsung; unduhan hanya dapat diakses staf berizin.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.


---

## [01:06] feat — Kunci dokumen Peraturan Desa ke disk private dan sediakan endpoint streaming publik terkontrol
- Ringkasan: Mengunci penyimpanan dokumen Peraturan Desa pada dua controller (Sekretariat dan Keuangan) ke disk privat `'local'` dengan penamaan UUID acak, menyelaraskan perilaku penanganan berkas antar kedua controller, membuat route streaming publik `GET /peraturan-desa/{peraturanDesa}/download` dengan rate limit `throttle:60,1` yang mengecek status publikasi (status `disetujui`/`published` -> 200, status `draft` -> 404, serta izin staf admin untuk pratinjau), memperbarui accessor `file_dokumen_url` pada model `PeraturanDesa` dan tautan frontend terkait, serta menambahkan suite test lifecycle status perdes.
- File: `app/Http/Controllers/Tenant/Sekretariat/PeraturanDesaController.php`, `app/Http/Controllers/Tenant/Keuangan/PeraturanDesaController.php`, `app/Models/PeraturanDesa.php`, `routes/web.php`, `resources/js/Pages/Tenant/Sekretariat/*`, `tests/Feature/Storage/PeraturanDesaStorageTest.php`
- Commit: `b011429`
- Test: `php artisan test --filter=PeraturanDesaStorageTest` (5 passed), `php artisan test --filter=StorageDiskExplicitTest` (1 passed / 0 violations)
- Dampak/risiko: Naskah draf perdes terlindungi dari akses publik; hanya naskah yang telah sah disetujui yang dapat diakses publik melalui header stream yang aman.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.


---

## [01:12] chore — Integrasi SeaweedFS S3 backend untuk lingkungan development lokal
- Ringkasan: Menggantikan MinIO dengan SeaweedFS (`chrislusf/seaweedfs:3.79`) pada `docker-compose.dev.yml` dengan port strictly loopback `127.0.0.1:8333` dan healthcheck master cluster. Menyiapkan template autentikasi S3 `docker/seaweedfs/s3.json.template` dengan izin non-admin (`Read, Write, List, Tagging`) untuk aplikasi Laravel dan pembacaan anonim bucket publik `desa-cibatu-public`. Menyediakan skrip inisialisasi idempotent `scripts/init-seaweedfs.bat` dan `.sh`, mengabaikan `docker/seaweedfs/s3.json` dari Git, memperbarui `.env.example`, serta menambahkan test integrasi S3 feature testing.
- File: `docker-compose.dev.yml`, `docker/seaweedfs/s3.json.template`, `.gitignore`, `.env.example`, `scripts/*`, `tests/Feature/Storage/SeaweedFsIntegrationTest.php`
- Commit: `6202f81`
- Test: `scripts/init-seaweedfs.bat`, `php scripts/test-seaweedfs-s3.php`, `php artisan test --filter=SeaweedFsIntegrationTest` (3 passed)
- Dampak/risiko: Menyediakan penyimpanan object storage S3 lokal yang ringan, sepenuhnya open-source, dan aman tanpa lisensi berbayar; izin akses anonim dan laravel-app terisolasi dengan ketat.
- Rollback: `git revert HEAD`
- Tindakan manual: Jalankan `scripts\init-seaweedfs.bat` untuk menjalankan SeaweedFS lokal saat development.

---

- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [02:35] feat — Penegakan allowlist direktori publik pada FileUploadService dan pengetatan test arsitektur
- Ringkasan: Menambahkan `ALLOWED_PUBLIC_FOLDERS` dan validasi ketat pada `FileUploadService` guna memastikan hanya aset publik sah (`berita`, `fasilitas-desa`, `struktur-desa`, `umkms`, `logos`, `profil-desa`, `kontak-desa`) yang dapat disimpan di disk publik, serta menolak folder sensitif (`pengaduan`, `mutasi-documents`, `surat-balasan`) dengan `InvalidArgumentException`. Mengganti pemanggilan langsung `storage_path('app/...')` di seluruh `app/` menjadi `Storage::disk('local')->path(...)`. Memperketat `StorageDiskExplicitTest` agar menangkap `putFile`, `putFileAs`, `Storage::get/exists/delete/url/download/response`, serta `storage_path('app/...')`.
- File: `app/Services/System/FileUploadService.php`, `tests/Unit/FileUploadServiceTest.php`, `tests/Unit/Architecture/StorageDiskExplicitTest.php`, `app/Services/Pelayanan/*`, `app/Http/Controllers/*`, `app/Console/Commands/*`
- Commit: `25a5c83`
- Test: `php artisan test tests/Unit/FileUploadServiceTest.php tests/Unit/Architecture/StorageDiskExplicitTest.php` (4 passed)
- Dampak/risiko: Mencegah berkas sensitif warga diunggah ke disk publik via service generik.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [02:37] test — Penyelarasan pengujian warisan dan penghitungan usia SQLite untuk suite hijau penuh
- Ringkasan: Memperbaiki kegagalan pengujian lama: (1) Mengubah `RegistrationTest` dan `EmailVerificationTest` menjadi verifikasi bahwa endpoint registrasi dan verifikasi email publik dinonaktifkan (HTTP 404). (2) Memperbaiki assertion `PasswordResetTest` agar memverifikasi `CustomPasswordResetNotification` kustom aplikasi. (3) Menambahkan `RefreshDatabase` pada `ExampleTest` agar tabel `desa_settings` termigrasi. (4) Memperbaiki namespace `KartuKeluargaService` pada `KartuKeluargaSyncTest`. (5) Menyelaraskan assertion `ProfileTest` ke redirect `settings.index?tab=profile`. (6) Menambahkan fallback penghitungan rentang tanggal lahir pada `VillageStatisticsService` untuk kompatibilitas SQLite in-memory dan MySQL.
- File: `app/Services/Kependudukan/VillageStatisticsService.php`, `tests/Feature/Auth/*`, `tests/Feature/ExampleTest.php`, `tests/Feature/KartuKeluargaSyncTest.php`, `tests/Feature/ProfileTest.php`, `tests/TestCase.php`
- Commit: `fbc30b6`
- Test: `php artisan test` (82 passed, 260 assertions, 0 failures)
- Dampak/risiko: Menjamin seluruh suite pengujian proyek 100% hijau di lingkungan development lokal tanpa error palsu.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [02:39] chore — Koreksi konfigurasi user MySQL development pada docker-compose
- Ringkasan: Mengubah konfigurasi `MYSQL_USER` pada `docker-compose.dev.yml` menjadi `${DB_USER:-cibatu}` untuk mencegah crash kontainer saat environment host mendefinisikan `DB_USERNAME=root` (karena MySQL 8 menolak `MYSQL_USER=root`).
- File: `docker-compose.dev.yml`
- Commit: `3a78187`
- Test: `docker compose -f docker-compose.dev.yml up -d mysql` (running & healthy)
- Dampak/risiko: Memastikan kontainer database MySQL dev dapat dijalankan secara instan tanpa error inisialisasi.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.

---

## [02:41] fix — Pembaruan semver aman untuk axios, dompurify, dan vite guna menambal kerentanan frontend
- Ringkasan: Melakukan update dependensi npm semver aman (`npm update axios vite --legacy-peer-deps` dan `npm audit fix --legacy-peer-deps` tanpa `--force`). Menambal kerentanan critical/high pada `axios` (v1.21.0), `dompurify` (v3.4.17), `vite` (v8.3.6), `follow-redirects`, `browserslist`, `postcss-selector-parser`, dan `shell-quote`. Sisa 2 advisory berstatus low pada `quill` dipertahankan demi kompatibilitas React 19. Kompilasi aset `npm run build` sukses 100%.
- File: `package-lock.json`
- Commit: `832bee8`
- Test: `npm run build` (✓ built in 1.91s, 5299 modules), `npm audit` (tersisa hanya 2 low)
- Dampak/risiko: Menutup celah Prototype Pollution, SSRF, XSS, dan Command Injection pada pustaka front-end.
- Rollback: `git checkout HEAD~1 package-lock.json && npm install --legacy-peer-deps`
- Tindakan manual: Tidak ada.
- Rollback: `git revert HEAD`
- Tindakan manual: Tidak ada.
