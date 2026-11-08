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
