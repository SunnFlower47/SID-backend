# Changelog — 2026-11-08 (Analisis Pemisahan Storage & Celah Penyimpanan)

Dokumen ini mencatat analisis mendalam terhadap mekanisme penyimpanan berkas eksisting pada branch `chore/storage-separation`.

---

## [00:30] docs — Analisis mekanisme pemisahan storage eksisting dan deteksi celah eksposur S3
- Ringkasan: Melakukan audit kode mendalam terhadap implementasi `Storage`, `StorageHelper`, dan `config/filesystems.php`. Mengidentifikasi bahwa mekanisme pemisahan privat (`local` -> `storage/app/private`) dan publik (`FILESYSTEM_DISK` switch antara `s3` dan `public`) sudah ada. Menemukan bahwa beberapa berkas sensitif (dokumen pendukung mutasi kependudukan, bukti kuitansi APBDes, surat balasan admin, dan pengaduan warga) masih disimpan via disk default sehingga ikut terlempar ke S3/R2 jika switch S3 diaktifkan. Merumuskan perbaikan minimal tanpa mengubah arsitektur disk eksisting.
- File: `app/Services/Kependudukan/MutasiService.php`, `app/Services/Pelayanan/SuratPengajuanService.php`, `app/Services/Keuangan/AnggaranService.php`, `app/Http/Controllers/Api/SuratPengajuanApiController.php`, `app/Http/Controllers/Tenant/Pelayanan/SuratPengajuanController.php`, `routes/web.php`
- Commit: Belum ada commit kode (tahap analisis dan inventarisasi disetujui)
- Test: Verifikasi sintaks dan pencarian kode statis (grep/read_file)
- Dampak/risiko: Analisis murni (read-only), tidak ada perubahan fungsional atau breaking change.
- Rollback: `git checkout main`
- Tindakan manual: Tidak ada.
