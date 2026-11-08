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
