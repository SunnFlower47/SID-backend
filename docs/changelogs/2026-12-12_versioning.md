# Changelog — 2026-12-12 (Manajemen Versi & Baseline v2.1.0)

Dokumen ini mencatat seluruh perubahan pada branch `chore/versioning`.

---

## [15:40] docs — Tambahkan aturan manajemen versi SemVer di AGENTS.md dan matriks kompatibilitas
- Ringkasan: Menambahkan prosedur manajemen versi SemVer, sumber kebenaran tunggal `VERSION`, prosedur commit `chore(release): vX.Y.Z`, serta larangan `git tag` bagi AI agent pada `AGENTS.md` (total 102 baris). Membuat `docs/COMPATIBILITY.md` untuk melacak pasangan versi `sistem-desa-cibatu` ↔ `cibatu-vibe-ai` dan protokol `CIBATU-PROXY-V2` secara terpisah dari versi aplikasi.
- File: `AGENTS.md`, `docs/COMPATIBILITY.md`
- Commit: `d207f31`
- Test: Verifikasi panjang `AGENTS.md` (102 baris, di bawah batas ~150 baris)
- Dampak/risiko: Dokumentasi aturan kerja dan kompatibilitas lintas repo menjadi eksplisit tanpa mengubah perilaku runtime.
- Rollback: `git revert d207f31`
- Tindakan manual: Tidak ada.

---

## [15:42] feat — Baca versi dari berkas VERSION dan tampilkan hanya di footer admin terautentikasi
- Ringkasan: Menambahkan `config('app.version')` di `config/app.php` yang membaca berkas `VERSION` di root (dengan fallback aman `'0.0.0'`). Membagikan prop `app_version` melalui `HandleInertiaRequests` hanya ketika pengguna terautentikasi, dan menampilkannya di footer `AuthenticatedLayout.jsx`. Menghapus field `"version"` dari `package.json` Laravel agar `VERSION` menjadi sumber kebenaran tunggal. Menambahkan `AppVersionVisibilityTest` untuk memastikan versi tampil di halaman admin terautentikasi dan tidak terekspos pada halaman publik (`/`, `/login`, `/kebijakan-privasi`, `/ketentuan-layanan`), `/up`, maupun `/manifest.json`.
- File: `config/app.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/Layouts/AuthenticatedLayout.jsx`, `package.json`, `tests/Feature/AppVersionVisibilityTest.php`
- Commit: `6608120`
- Test: `php artisan test --filter=AppVersionVisibilityTest` (5 passed, 86 assertions), `php vendor/bin/pint --dirty --test` (passed)
- Dampak/risiko: Rendah. Halaman publik dan endpoint health check dipastikan tidak menampilkan nomor versi.
- Rollback: `git revert 6608120`
- Tindakan manual: Jalankan `npm run build` dan `php artisan config:clear` saat deployment.

---

## [15:45] chore — Persiapan rilis baseline v2.1.0 (VERSION dan CHANGELOG.md)
- Ringkasan: Menaikkan berkas `VERSION` dari `1.14.1` ke `2.1.0` sebagai baseline resmi manajemen versi pasca gelombang hardening keamanan, pemisahan storage, Proxy Signature V2, pembersihan repo, upgrade dependensi Composer, dan verifikasi keamanan. Membuat `CHANGELOG.md` di root dengan format Keep a Changelog yang merangkum riwayat `v1.14.1` hingga `v2.1.0` tanpa PII atau secret.
- File: `VERSION`, `CHANGELOG.md`, `docs/changelogs/2026-12-12_versioning.md`
- Commit: *(commit release ini)*
- Test: Seluruh suite `php artisan test`, `php vendor/bin/pint --test`, dan `npm run build` (dijalankan dan diverifikasi pada quality gate akhir).
- Dampak/risiko: Tidak ada perubahan skema database maupun kontrak API.
- Rollback: `git revert <commit_hash>`
- Tindakan manual: Pemilik proyek melakukan merge `chore/versioning` ke `main` dan membuat annotated tag `v2.1.0` (serta opsional tag historis bila diperlukan).
