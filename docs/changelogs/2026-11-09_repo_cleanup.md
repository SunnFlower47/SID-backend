# Changelog: 2026-11-09 -- Repository Cleanup & Standardization (Branch chore/repo-cleanup-b)

## [01:55] docs(agent) -- Pembaruan Komprehensif Panduan Operasional AI Agent pada AGENTS.md
- Ringkasan: Memperbarui berkas AGENTS.md sebagai single source of truth aturan AI Agent. Mengubah alur changelog wajib ke folder docs/changelogs/ (1 berkas per hari), memperjelas aturan hash commit (tidak boleh membuat commit terpisah hanya demi mengisi hash), menegaskan larangan pelonggaran test/guard arsitektur, memperjelas larangan PII pada fixtures/seeder, memperketat kewajiban disk storage private local eksplisit, larangan kunci fallback hardcoded, batasan larangan git push dan git merge bagi agent, serta menambahkan gate validasi build Docker jika menyentuh dependensi/konfigurasi.
- File:
  - AGENTS.md
  - docs/changelogs/2026-11-09_repo_cleanup.md
- Commit: 
- Test: php artisan test (142 passed, 531 assertions), npm run build (1.81s)
- Dampak/risiko: Tidak ada risiko fungsional pada aplikasi. Standar kerja agen semakin terdefinisi secara disiplin.
- Rollback: git checkout HEAD~1 AGENTS.md
- Tindakan manual: Tidak ada.

## [01:58] chore(changelog) -- Migrasi Direktori Changelog dari logs/changelogs/ ke docs/changelogs/
- Ringkasan: Memindahkan seluruh riwayat changelog (42 berkas) dari logs/changelogs/ ke docs/changelogs/ menggunakan git mv. Untuk berkas tumpang tindih 2026-11-08_proxy_signature_v2_redesign.md, telah dibuktikan secara empiris melalui diff bahwa versi logs/ adalah superset lengkap (memuat 4 entri perbaikan tambahan), sehingga versi terlengkap ini dipertahankan di docs/changelogs/. Direktori logs/ yang telah kosong berhasil dihapus dan storage/logs/ tetap utuh terlindungi.
- File:
  - docs/changelogs/*
  - docs/changelogs/2026-11-09_repo_cleanup.md
- Commit: 
- Test: php artisan test (142 passed, 531 assertions), npm run build (1.81s)
- Dampak/risiko: Tidak ada. Seluruh riwayat changelog kini terpusat rapi di folder docs/.
- Rollback: git revert <commit_hash>
- Tindakan manual: Tidak ada.

## [02:00] refactor(api) -- Hapus Controller ApiAdminPanel dan Rute Komentar yang Usang
- Ringkasan: Menghapus seluruh direktori app/Http/Controllers/ApiAdminPanel/ (41 controller) karena keputusan final pembatalan frontend admin SPA terpisah. Menghapus blok rute komentar ApiAdminPanel di routes/api.php baris 186-333 setelah diverifikasi secara matematis bahwa keluaran php artisan route:list sebelum dan sesudah penghapusan adalah 100% identik tanpa perbedaan. Menghapus pengecualian folder ApiAdminPanel pada tes arsitektur StorageDiskExplicitTest.
- File:
  - app/Http/Controllers/ApiAdminPanel/*
  - routes/api.php
  - tests/Unit/Architecture/StorageDiskExplicitTest.php
  - docs/changelogs/2026-11-09_repo_cleanup.md
- Commit: 
- Test: php artisan test (142 passed, 531 assertions), npm run build (1.81s)
- Dampak/risiko: Nol risiko fungsional. Tidak ada rute aktif maupun modul internal yang terputus.
- Rollback: git revert <commit_hash>
- Tindakan manual: Tidak ada.

## [02:02] chore(cleanup) -- Hapus PendudukResource, CsrfApiMiddleware, dan RecaptchaMiddleware Lama
- Ringkasan: Menghapus 3 file kelas mati yang tidak memiliki referensi aktif setelah dibuktikan melalui grep ke seluruh repositori: (1) PendudukResource yang sebelumnya disiapkan untuk API penduduk eksternal, (2) CsrfApiMiddleware beserta pendaftaran alias 'csrf.api' pada bootstrap/app.php, dan (3) RecaptchaMiddleware lama yang telah sepenuhnya digantikan oleh VerifyRecaptcha. Memperbarui referensi dokumentasi di docs/RECAPTCHA_SETUP.md dan docs/SECURITY_DOCUMENTATION.md.
- File:
  - app/Http/Resources/PendudukResource.php (deleted)
  - app/Http/Middleware/CsrfApiMiddleware.php (deleted)
  - app/Http/Middleware/RecaptchaMiddleware.php (deleted)
  - bootstrap/app.php
  - docs/RECAPTCHA_SETUP.md
  - docs/SECURITY_DOCUMENTATION.md
  - docs/changelogs/2026-11-09_repo_cleanup.md
- Commit: 
- Test: php artisan test (142 passed, 531 assertions), npm run build (1.81s)
- Dampak/risiko: Nol risiko. Seluruh kelas yang dihapus terbukti tidak lagi digunakan pada rute aktif maupun arsitektur sistem.
- Rollback: git revert <commit_hash>
- Tindakan manual: Tidak ada.

## [02:04] docs(api) -- Pembersihan Bagian Admin REST API pada docs/API.md
- Ringkasan: Menghapus seluruh dokumentasi endpoint Admin REST API eksternal yang telah ditiadakan dari docs/API.md berdasarkan judul bagiannya (Authentication, Mutasi API V3.0, Penduduk API, Kartu Keluarga API, Contact Message Management Admin Only, Search API, dan Webhooks). Seluruh dokumentasi spesifikasi Proxy Gateway V2 (CIBATU-PROXY-V2) dan Public API portal web warga tetap dipertahankan utuh.
- File:
  - docs/API.md
  - docs/changelogs/2026-11-09_repo_cleanup.md
- Commit: 
- Test: php artisan test (142 passed, 531 assertions), npm run build (1.81s)
- Dampak/risiko: Tidak ada. Dokumentasi API kini mencerminkan rute aktif yang sebenarnya.
- Rollback: git revert <commit_hash>
- Tindakan manual: Tidak ada.
