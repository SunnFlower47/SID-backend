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
