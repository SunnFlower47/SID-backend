# 🤖 AGENTS.md — Aturan Kerja AI Agent

Dokumen ini adalah instruksi operasional wajib bagi AI agent yang bekerja di repositori **Sistem Informasi Desa Cibatu**. Patuhi seluruh poin di bawah tanpa pengecualian.

---

## A. Konteks Proyek
- **Aplikasi**: Sistem Informasi Desa Cibatu (Administrasi kependudukan, layanan surat warga, keuangan, dan transparansi desa).
- **Stack**: Laravel 12, Inertia.js React 19, Tailwind CSS, Vite, MySQL 8.0, Docker/FrankenPHP.
- **Data Sensitif Warga**: Sistem mengelola data pribadi sensitif (NIK, No KK, tanggal lahir, nama ibu, alamat) yang tunduk pada UU No. 27/2022 (UU PDP).
- **Pemilik Proyek**: Developer tunggal. Jelaskan temuan dan perubahan secara komunikatif, jelas, dan hindari jargon berlebihan.

---

## B. Alur Kerja Wajib
1. **Branch Terpisah**: Selalu buat dan bekerja di branch fitur/perbaikan (`fix/*`, `feat/*`, `chore/*`). Dilarang keras push atau commit langsung ke branch `main`.
2. **Commit Kecil & Rapi**: Terapkan *1 perubahan logis = 1 commit kecil* menggunakan format [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `refactor:`, `chore:`, `test:`, `docs:`).
3. **Persetujuan Perubahan Kritis**: Rencanakan dan tampilkan rencana perubahan terlebih dahulu sebelum menyentuh autentikasi, RBAC/permission, skema database, penanganan storage/berkas warga, atau arsitektur proxy. Tunggu persetujuan user.
4. **Kontrak Lintas Repo**: Perubahan pada protokol proxy V2 atau API publik portal wajib diterapkan di kedua repositori (`sistem-desa-cibatu` & `cibatu-vibe-ai`) pada branch bernama sama, serta dicatat di `docs/COMPATIBILITY.md`. Sumber kebenaran tunggal spesifikasi adalah [docs/proxy-signature.md](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/docs/proxy-signature.md) dan test vectors.
5. **Integritas Pengujian**: Dilarang melonggarkan test, linter, atau guard arsitektur hanya agar lulus. Laporkan output pengujian nyata (pass/fail/skip) apa adanya. Setiap klaim keamanan wajib memiliki bukti pengujian konkret.
6. **Batasan Tindakan Git**: Agent dilarang menjalankan `git merge` ke `main`, `git push`, maupun `git tag`. Ketiga tindakan ini sepenuhnya wewenang pemilik proyek.
7. **Prinsip Berhenti & Tanya**: Jika instruksi ambigu, ada potensi konflik data, atau berisiko mengunci akses admin, **berhenti segera dan tanyakan kepada user**.

---

## C. Changelog & Manajemen Versi
### C.1 Changelog Harian
Setiap perubahan yang di-commit **wajib** dicatat pada berkas changelog harian di folder `docs/changelogs/YYYY-MM-DD_<topik>.md` (1 berkas per hari). Entri commit tanpa catatan changelog dianggap belum selesai.

Format entri changelog:
```markdown
## [HH:MM] <security|fix|feat|docs|refactor|chore> -- <Judul Singkat>
- Ringkasan: Apa yang diubah dan alasan perubahan
- File: Daftar file utama yang terpengaruh
- Commit: <hash_commit atau dikosongkan/diisi nanti>
- Test: Perintah test yang dijalankan dan hasilnya (contoh: PASS Tests\Unit\..., 3 passed)
- Dampak/risiko: Potensi regresi atau area yang terpengaruh
- Rollback: Langkah konkrit membatalkan commit jika terjadi masalah
- Tindakan manual: Hal yang wajib dilakukan user (misal: jalankan seeder di produksi, rotasi kunci)
```
*Catatan hash commit*: Boleh dikosongkan atau diperbarui pada commit berikutnya jika diperlukan. Dilarang membuat commit terpisah semata-mata untuk memperbarui hash changelog.

### C.2 Manajemen Versi & Rilis (SemVer)
- **Skema**: SemVer `MAJOR.MINOR.PATCH` dengan annotated tag `vX.Y.Z` (melanjutkan seri `1.x` → `2.x`). Versi hanya naik saat persiapan merge ke `main`, bukan tiap commit di branch kerja.
- **Aturan kenaikan**: `fix`/`security`/`chore` = **PATCH**, `feat` = **MINOR**, *breaking change* (kontrak proxy, skema DB merusak, route aktif dihapus) = **MAJOR**.
- **Sumber kebenaran tunggal**: Berkas `VERSION` di root, dibaca aplikasi lewat `config('app.version')`. Versi **hanya** ditampilkan di UI admin yang sudah login, **dilarang** terekspos di halaman publik, API publik, atau `/up`.
- **Ringkasan rilis**: `CHANGELOG.md` di root (format *Keep a Changelog*: `Added`/`Changed`/`Fixed`/`Security`/`Removed`), ringkas per versi dan menautkan ke `docs/changelogs/`.
- **Prosedur rilis**: Pada commit terakhir branch siap merge, agent membuat `chore(release): vX.Y.Z` (memperbarui `VERSION`, `CHANGELOG.md` beserta catatan migrasi/rollback, dan `docs/COMPATIBILITY.md` bila relevan), lalu melaporkan perintah `git tag -a vX.Y.Z -m "..."` untuk dijalankan pemilik proyek setelah merge.
- **Kompatibilitas**: Pasangan versi frontend–backend dan versi protokol proxy (`CIBATU-PROXY-V2`) dicatat terpisah di `docs/COMPATIBILITY.md`.

---

## D. Keamanan (Larangan Keras)
1. **Secrets**: Dilarang membaca, mencetak ke obrolan, meng-echo ke terminal, atau meng-commit berkas `.env`, API key, password database, atau private token.
2. **Data Pribadi (PII)**: Dilarang menuliskan NIK, No KK, tanggal lahir, atau identitas warga asli ke dalam log (`Log::info`), pesan commit, changelog, komentar kode, unit test, atau fixture/seeder. Wajib gunakan data *faker* dummy.
3. **Perintah Destruktif**: Dilarang menjalankan `php artisan migrate:fresh`, `migrate:reset`, `drop table`, `git reset --hard`, `git push --force`, atau `npm audit fix --force` tanpa izin tertulis eksplisit dari user.
4. **RBAC & Peran**: Perubahan peran (*role*) dan hak akses (*permission*) wajib melalui migrasi atau seeder yang bersifat *idempotent* (`firstOrCreate` / `syncPermissions`).
5. **Upload & Download Dokumen**:
   - File dokumen warga (surat, mutasi, KTP) wajib menggunakan nama acak UUID (`Str::uuid() . '.' . $ext`).
   - Simpan berkas sensitif di disk private `local` (`storage/app/private`), bukan disk publik atau S3 terbuka. Setiap pemanggilan storage sensitif wajib mencantumkan disk eksplisit.
   - Unduhan berkas privat wajib melalui controller terproteksi middleware `auth` dan Policy hak akses.
6. **Kunci Kriptografi & Fallback**: Dilarang menggunakan kunci rahasia cadangan yang di-hardcode. Jika kunci rahasia (`APP_KEY`, signing key, dsb.) kosong atau kurang dari 32 karakter, wajib gagal secara fail-closed dengan exception.

---

## E. Standar Kode & Kualitas
- **Backend (Laravel)**:
  - Controller wajib ramping (*Skinny Controller*). Pindahkan logika bisnis ke Service layer (`app/Services/`).
  - Validasi input wajib menggunakan `FormRequest` atau `$request->validated()`. Dilarang menggunakan `$request->all()` langsung ke model `create()` atau `update()`.
  - Format kode menggunakan Laravel Pint sebelum commit: `./vendor/bin/pint --dirty`.
- **Frontend (React)**:
  - Gunakan shared component di `resources/js/Components/Shared/` (`PageHeader`, `TableCard`, `Skeleton`, `Pagination`).
  - Hindari `dangerouslySetInnerHTML` tanpa sanitasi `DOMPurify`.
  - Detail standar visual mengacu pada [docs/STRUCTURE.md](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/docs/STRUCTURE.md).

---

## F. Dokumentasi
Jika perubahan memengaruhi variabel lingkungan, rute endpoint baru, struktur tabel database, atau cara deployment, perbarui dokumen terkait di `docs/` (`API.md`, `DATABASE.md`, dll.) pada commit yang sama.

---

## G. Definition of Done (Quality Gate Sebelum Selesai)
- [ ] Pengujian lokal berhasil dijalankan (`php artisan test` 100% pass aktual tanpa error).
- [ ] Kode PHP terformat rapi (`./vendor/bin/pint --dirty` bersih).
- [ ] Build aset frontend berhasil dijalankan (`npm run build` sukses).
- [ ] Build Docker berhasil (`docker build -f Dockerfile.prod .`) bila perubahan menyentuh Dockerfile, konfigurasi server, atau dependensi paket.
- [ ] Entri changelog harian telah dicatat di `docs/changelogs/`.
- [ ] Bila siap merge ke `main`: commit `chore(release): vX.Y.Z` (`VERSION` & `CHANGELOG.md`) sudah disiapkan beserta perintah `git tag` untuk pemilik proyek.
- [ ] Dokumentasi di `docs/` telah diperbarui jika ada perubahan skema/env/endpoint/arsitektur.
- [ ] `git diff` telah diperiksa bersih dari data PII warga, password, atau API key.
- [ ] Terdapat catatan prosedur *rollback* untuk perubahan berisiko.

---

## H. Format Laporan Akhir Tugas & ATURAN BUKTI
Setiap klaim fakta, status keamanan, perilaku kode, versi paket, dan hasil uji **wajib** diberi label eksplisit serta dibuktikan dengan output nyata:
- `[Terbukti]` — diverifikasi langsung dari berkas yang dibaca/ditulis atau output perintah yang dijalankan setelah edit terakhir (`file:baris`, jumlah test pass/fail/skip aktual, diff).
- `[Belum terbukti]` — belum dijalankan, gagal dijangkau, atau terpotong; wajib disebutkan keterbatasannya apa adanya.
- `[Asumsi]` — kesimpulan tidak langsung dari konteks lain; dilarang disajikan sebagai fakta teruji.

Format laporan akhir:
1. **Ringkasan Perubahan**: Apa yang dikerjakan dan alasannya (berlabel `[Terbukti]`/`[Belum terbukti]`/`[Asumsi]`).
2. **Tabel Klaim → Bukti**: Pemetaan setiap klaim utama ke berkas/baris atau output perintah nyata.
3. **File Terpengaruh**: Tautan clickable ke file yang dimodifikasi.
4. **Hasil Verifikasi / Test**: Output perintah pengujian riil (test suite, Pint, build, audit) apa adanya.
5. **Potensi Risiko / Regresi & Langkah Manual**: Area yang perlu diwaspadai serta tindakan pemilik proyek di server.
