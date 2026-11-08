# Changelog Audit Arsitektur Frontend — 2026-11-08

## [03:45] docs — Analisis keamanan dan arsitektur proxy frontend web warga (cibatu-vibe-ai)
- Ringkasan: Melakukan audit menyeluruh tanpa mengubah kode pada repositori front-end Next.js web warga (`D:\SISTEM-DESA-CIBATU\cibatu-vibe-ai`). Mengidentifikasi bahwa frontend mengadopsi Arsitektur Sisi Server (Desain A) dengan Next.js standalone di Docker/Google Cloud Run. Membuktikan bahwa `NEXT_PROXY_KEY` tidak tertanam di bundle browser `.next/static`. Menemukan celah privasi PDP di mana NIK dan data kependudukan disimpan mentah di `sessionStorage` formulir surat serta dikirimkan melalui query string GET pada pelacakan status surat. Menemukan fallback berbahaya `NEXT_PUBLIC_PROXY_KEY` dan default hardcoded secret pada route storage proxy. Mencatat hasil npm audit (22 advisories) dan menyusun rekomendasi mitigasi.
- File: `docs/FRONTEND_AUDIT_SECURITY_ANALYSIS.md`, `logs/changelogs/2026-11-08_frontend_proxy_audit.md`
- Commit: N/A (Tahap analisis)
- Test: Analisis statis kode sumber, verifikasi bundle build `.next/static`, pemeriksaan riwayat git `.env*`, dan eksekusi `npm audit`.
- Dampak/risiko: Memberikan dasar audit objektif untuk restrukturisasi keamanan endpoint proxy warga dan kepatuhan UU Perlindungan Data Pribadi (UU PDP).
- Rollback: Hapus file dokumentasi jika tidak dibutuhkan.
- Tindakan manual: Perbaiki penanganan NIK pada frontend di masa mendatang (hapus dari `sessionStorage`, ubah GET `/surat-status` menjadi POST).
