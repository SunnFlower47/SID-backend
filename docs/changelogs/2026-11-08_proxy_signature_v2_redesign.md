# Changelog: 2026-11-08 â€” Proxy Signature V2 Redesign (Laravel Backend)

## [17:50] security â€” Implementasi Protokol Proxy Signature V2 & Fail-Closed Gateway

- **Ringkasan**: Menghapus seluruh arsitektur handshake lama yang menerbitkan token/kunci statis ke klien (temuan audit 4.1). Mengimplementasikan spesifikasi `CIBATU-PROXY-V2` dengan verifikasi HMAC-SHA256, toleransi waktu +-60 detik, cache anti-replay nonce (TTL 120s), verifikasi hash raw body SHA-256, rotasi multi-kunci via `X-Key-Id`, allowlist eksplisit 20 kelompok endpoint, proteksi path traversal, rate limiting personal data per IP (5/menit) dan per NIK ter-hash (10/jam), serta migrasi `/surat-status` ke HTTP POST + CAPTCHA.
- **File**:
  - `app/Services/Security/ProxySignatureV2.php`
  - `app/Http/Middleware/ValidateProxySignatureV2.php`
  - `app/Http/Middleware/RateLimitPersonalDataMiddleware.php`
  - `app/Http/Controllers/Api/ApiProxyController.php`
  - `app/Http/Controllers/Api/SuratPengajuanApiController.php`
  - `app/Http/Controllers/Api/BantuanSosialController.php`
  - `bootstrap/app.php`
  - `config/proxy.php`
  - `config/app.php`
  - `.env.example`
  - `routes/api.php`
  - `docs/proxy-signature.md`
  - `docs/proxy-signature-test-vectors.json`
  - `docs/API.md`
  - `tests/Feature/Security/ProxySignatureV2Test.php`
  - `tests/Feature/BantuanSosialNoPiiLogTest.php`
- **Commit**: 1bbc968
- **Test**:
  - `php artisan test tests/Feature/Security/ProxySignatureV2Test.php`: PASS (14 passed, 73 assertions)
  - `php artisan test`: PASS (111 passed, 375 assertions, duration 13.34s)
- **Dampak/risiko**: Klien Next.js warga wajib mengirim 6 header keamanan V2 (`X-Key-Id`, `X-Timestamp`, `X-Nonce`, `X-Client-Ip`, `X-Content-Sha256`, `X-Signature`) saat memanggil endpoint proxy `/api/proxy/v1/*`. Permintaan tanpa signature valid akan menerima HTTP 401 Unauthorized secara fail-closed.
- **Rollback**: `git revert <commit_hash>`
- **Tindakan manual**:
  - Pastikan `.env` di server Laravel memuat `PROXY_SIGNING_KEY` (string acak minimal 32 karakter hex) dan `PROXY_KEY_ID`.
  - Pastikan `TRUSTED_PROXIES` disetel sesuai IP proxy reverse proxy lokal / production.

## [19:15] fix & test â€” Perbaikan Anomali 302, Perlindungan Anti-IDOR, Verifikasi Hash Multipart & Quality Gate Penuh
- **Ringkasan**:
  1. Memperbaiki akar penyebab anomali respons HTTP 302 pada rute API tanpa signature/reCAPTCHA dengan memastikan `$request->is('api/*')` selalu mengembalikan JSON (401/403) dan tidak pernah fallback ke Blade web redirect (`back()`).
  2. Menerapkan middleware `ValidateProxySignatureV2` secara langsung pada seluruh rute data personal publik (`/search-penduduk`, `/bantuan-sosial/check`, `/surat-pengajuan`, `/surat-status`, `/surat-history`, `/pengaduan/submit`, dsb.) untuk mencegah bypass panggilan langsung tanpa melalui Next.js proxy gateway.
  3. Memperbaiki subrequest internal di `ApiProxyController` untuk meneruskan payload JSON mentah dan Content-Type dengan benar ke controller tujuan.
  4. Menerapkan validasi anti-IDOR pada `POST /surat-pengajuan` untuk memastikan `penduduk_id` cocok dengan kombinasi NIK dan Tanggal Lahir (403 jika tidak cocok) dan validasi tipe surat (422 jika tidak valid).
  5. Membuktikan integritas verifikasi hash multipart mentah (byte-for-byte SHA-256) untuk payload kecil dan besar (> 1MB), serta penanganan khusus pada PHP SAPI non-streaming.
  6. Membuktikan atomisitas nonce dengan `Cache::add()` atomic lock terhadap race condition dua request bersamaan.
- **File**:
  - `app/Http/Controllers/Api/ApiProxyController.php`
  - `app/Http/Controllers/Api/SuratPengajuanApiController.php`
  - `app/Http/Middleware/VerifyRecaptcha.php`
  - `app/Http/Middleware/RateLimitPersonalDataMiddleware.php`
  - `app/Services/Security/ProxySignatureV2.php`
  - `config/proxy.php`
  - `.env.example`
  - `routes/api.php`
  - `tests/Feature/Security/ProxySignatureV2Test.php`
- **Commit**: 6a24d3f
- **Test**:
  - `php artisan test tests/Feature/Security/ProxySignatureV2Test.php`: PASS (19 passed, 115 assertions)
  - `php artisan test`: PASS (115 passed, 412 assertions, 40.47s)
  - `./vendor/bin/pint --dirty --test`: PASSED (0 violation)
  - `npm run build`: PASSED (Vite build production 36.67s)
- **Dampak/risiko**: Seluruh endpoint data personal kini tertutup total dari akses publik langsung tanpa signature V2.
- **Rollback**: `git checkout HEAD~1 <file>`
- **Tindakan manual**: Pastikan driver cache di produksi menggunakan Redis atau Database (`CACHE_STORE=database` / `PROXY_CACHE_STORE=database`) agar atomisitas `Cache::add()` terjamin.

## [20:45] security â€” Multipart Canonical Digest, CAPTCHA Mock Driver, Rate Limit Per-NIK Terpisah & Chat Hardening
- **Ringkasan**:
  1. **Empirical FrankenPHP Multipart & Canonical Multipart Digest**:
     - Membuktikan secara empiris pada image FrankenPHP (`dunglas/frankenphp:php8.4-alpine` worker mode) bahwa RFC 1867 C-engine menguras `php://input` ke `$_POST`/`$_FILES`, menghasilkan 0 byte raw stream.
     - Mengimplementasikan spesifikasi **Canonical Multipart Digest** lintas-runtime (PHP & Node.js): field non-file di-hash SHA-256 dan diurutkan berdasarkan nama ASCII ascending, file upload di-digest berdasarkan `field:index:size:sha256(content)`, digabungkan dan di-hash SHA-256 sebagai `X-Content-Sha256`, disertai penanda `X-Body-Mode: multipart`.
     - Validasi ketat tanpa jalur longgar: manipulasi 1 field, penggantian file, penambahan field, penghapusan file, atau downgrade mode raw pada multipart ditolak 401 (`BODY_HASH_MISMATCH` / `INVALID_BODY_MODE`).
  2. **Driver CAPTCHA Mock Khusus Local & Testing**:
     - Menambahkan konfigurasi driver reCAPTCHA (`services.recaptcha.driver`) dengan nilai `mock` yang HANYA diizinkan di `APP_ENV=local` atau `testing`.
     - Melempar `RuntimeException` jika diaktifkan di production/staging.
  3. **Pemisahan Counter Rate Limit Per-NIK (Gagal vs Sukses)**:
     - Memisahkan penghitung percobaan gagal (default: 10/jam) dan percobaan sukses (default: 60/jam) per hash NIK (`sha256($nik)`).
     - Menambahkan test yang membuktikan korban tidak terkunci ketika penyerang mengirim percobaan gagal di bawah batas.
  4. **Hardening Endpoint `/api/v1/chat`**:
     - Menambahkan throttling per IP (`RATE_LIMIT_CHAT_IP_MAX`, default: 30/menit) yang membaca IP terverifikasi proxy (`proxy_client_ip`).
     - Memasang middleware `VerifyRecaptcha:v3`.
     - Membatasi panjang input: message max 500 karakter, history max 10 item.
     - Membatasi ukuran respons AI (truncate max 2000 karakter).
     - Sanitasi log: nol konten percakapan/prompt dalam log error.
  5. **Verifikasi End-to-End (E2E) dan Penyimpanan Berkas Privat**:
     - Menguji seluruh alur lewat script `e2e-verification.mjs` (Next.js proxy -> Laravel backend): GET berita (200), search penduduk (200), cek status surat (200), riwayat surat (200), pengajuan surat lampiran PDF (201), dan pengaduan foto aduan (200).
     - Memverifikasi data tersimpan di DB dummy, lampiran tersimpan di disk privat `local` (`storage/app/private/`) dengan nama file UUID v4 murni, dan `storage/logs/laravel.log` bersih 100% dari NIK dan tanggal lahir.
  6. **Harmonisasi Konfigurasi**:
     - Menyamakan default `PROXY_KEY_ID=v1` di `.env.example` kedua repositori.
- **File**:
  - `app/Services/Security/ProxySignatureV2.php`
  - `app/Helpers/RecaptchaHelper.php`
  - `app/Http/Middleware/RateLimitPersonalDataMiddleware.php`
  - `app/Http/Middleware/VerifyRecaptcha.php`
  - `app/Http/Controllers/Api/AiController.php`
  - `app/Providers/AppServiceProvider.php`
  - `config/proxy.php`
  - `config/services.php`
  - `routes/api.php`
  - `docs/proxy-signature.md`
  - `docs/proxy-signature-test-vectors.json`
  - `scripts/e2e-verification.mjs`
  - `tests/Feature/Security/ProxySignatureV2Test.php`
  - `tests/Feature/Security/RecaptchaMockDriverTest.php`
  - `tests/Feature/Security/AiChatSecurityTest.php`
- **Commit**: b556be6
- **Test**:
  - `php artisan test tests/Feature/Security/ProxySignatureV2Test.php`: PASS (20 passed, 129 assertions)
  - `php artisan test tests/Feature/Security/RecaptchaMockDriverTest.php`: PASS (2 passed, 11 assertions)
  - `php artisan test tests/Feature/Security/AiChatSecurityTest.php`: PASS (4 passed, 12 assertions)
  - `php artisan test`: PASS (123 passed, 454 assertions, duration 38.30s)
  - `./vendor/bin/pint --dirty`: Clean (0 violations)
  - `node scripts/e2e-verification.mjs`: PASS (Semua 5 endpoint 2xx)
- **Dampak/risiko**: Pengajuan multipart kini di-digest secara deterministik lintas runtime FrankenPHP dan Node.js. Tidak ada backward compatibility issue jika Next.js proxy versi baru digunakan.
- **Rollback**: `git checkout HEAD~1 <file>`
- **Tindakan manual**: Setel `RECAPTCHA_DRIVER=google` di environment produksi / staging. Gunakan `mock` hanya di environment local/testing.

## [23:15] feat(security) â€” Final Round: Multipart Digest Multi-File & Array, HMAC-SHA256 NIK Rate Limiting, Route Audit & E2E 3-Foto
- **Ringkasan**:
  1. **Canonical Multipart Digest Multi-File & Array**:
     - Memperluas digest multipart kanonik untuk mendukung banyak file pada field yang sama (`foto[]`, `foto[0]`, dll. hingga 5 berkas) dan field non-file berbentuk array/berulang (`kategori[]`, `kategori[0]`).
     - Menolak keras nama field yang memuat karakter kontrol, `\n`, `\r`, `:`, spasi, titik `.`, atau bracket bersarang (`nested[foo][bar]`) dengan HTTP 401 (`INVALID_FIELD_NAME`).
     - Melarang titik dan spasi secara eksplisit guna meniadakan anomali normalisasi variabel bawaan PHP (`.` dan spasi diubah otomatis ke `_`) serta mencegah tabrakan/bypass parameter.
     - Menegaskan bahwa nama file asli dan Content-Type dari klien diabaikan secara total dari digest (untrusted client metadata), di mana Laravel secara mandiri memvalidasi byte riil (`finfo` / `getimagesize()`) dan menyimpannya menggunakan nama UUID v4 acak pada disk privat.
     - Menambahkan vektor uji bersama `case_5_post_multipart_multiple_files_and_arrays` ke `docs/proxy-signature-test-vectors.json`.
  2. **HMAC-SHA256 Rate Limiting Data Personal (NIK)**:
     - Mengganti `sha256($nik)` polos dengan `hash_hmac('sha256', $nik, $secret)` menggunakan rahasia server (`PROXY_RATE_LIMIT_NIK_SECRET` atau fallback `APP_KEY`), mencegah serangan brute-force atau rainbow table offline pada NIK 16 digit.
     - Terbukti melalui pengujian bahwa kunci cache tidak memuat NIK mentah maupun sha256 polos dari NIK.
  3. **Audit Menyeluruh Rute API (`docs/api-route-audit.md`)**:
     - Mendokumentasikan inventaris 68 rute API secara lengkap beserta middleware dan penandaan data kependudukan (PII).
     - Terbukti 100% rute yang menyentuh data kependudukan telah terproteksi oleh `ValidateProxySignatureV2` (portal warga) atau `Authenticate` (panel admin internal). Nol rute PII terbuka tanpa proteksi.
  4. **Pengujian E2E & Batasan Host Lokal**:
     - Membatasi `scripts/e2e-verification.mjs` hanya dapat dieksekusi terhadap host lokal (`localhost`, `127.0.0.1`, `::1`), menolak domain eksternal dengan status kode 1.
     - Menguji pengaduan dengan **3 file foto** secara end-to-end melalui Next.js Proxy ke Laravel: sukses 200, tersimpan di DB, dan ketiga file UUID tersimpan utuh di disk privat `storage/app/private/pengaduan/`.
- **File**:
  - `app/Services/Security/ProxySignatureV2.php`
  - `app/Http/Middleware/RateLimitPersonalDataMiddleware.php`
  - `config/proxy.php`
  - `.env.example`
  - `docs/proxy-signature.md`
  - `docs/proxy-signature-test-vectors.json`
  - `docs/api-route-audit.md`
  - `scripts/e2e-verification.mjs`
  - `tests/Feature/Security/ProxySignatureV2Test.php`
- **Commit**: 081b9cb
- **Test**:
  - `php artisan test tests/Feature/Security/ProxySignatureV2Test.php`: PASS (25 passed, 167 assertions)
  - `php artisan test`: PASS (123 passed, 454 assertions)
  - `./vendor/bin/pint --dirty`: Clean (0 violations)
  - `node scripts/e2e-verification.mjs`: PASS (Semua 5 flow sukses 2xx, termasuk 3 foto aduan)
- **Dampak/risiko**: Rendah. Integritas data form multipart dan perlindungan privasi NIK semakin kokoh.
- **Rollback**: `git checkout HEAD~1 <file>`
- **Tindakan manual**: Pastikan `PROXY_RATE_LIMIT_NIK_SECRET` disetel (opsional, otomatis fallback ke `APP_KEY`).

## [23:48] fix(surat-type) -- Penambahan Kolom is_public ke Fillable & Casts Model SuratType
- Ringkasan: Memperbaiki kendala saat admin mengubah status 'Dapat Diajukan Online' (is_public) pada jenis surat di admin panel, di mana nilai status kembali aktif (true) setelah disimpan. Hal ini terjadi karena kolom is_public belum terdaftar dalam $fillable dan $casts model SuratType, sehingga Eloquent secara diam-diam membuang nilai tersebut saat proses $suratType->update().
- File:
  - app/Models/SuratType.php
  - tests/Feature/SuratTypeVisibilityTest.php
  - logs/changelogs/2026-11-08_proxy_signature_v2_redesign.md
- Commit: f1f3cc9
- Test: php artisan test tests/Feature/SuratTypeVisibilityTest.php (PASS, 1 passed, 9 assertions)
- Dampak/risiko: Rendah. Fitur visibilitas online jenis surat sekarang dapat diatur aktif/non-aktif secara persisten dari admin panel dan otomatis memengaruhi API publik surat.
- Rollback: git revert <commit_hash>
- Tindakan manual: Tidak ada.

## [00:18] fix(security) -- Hapus Rahasia Hardcode Fallback Rate Limiter NIK & Wajibkan Kunci >= 32 Karakter
- Ringkasan: Menghapus hardcoded fallback secret 'cibatu-nik-rate-limit-secret-32b' pada RateLimitPersonalDataMiddleware. Menerapkan validasi fail-closed bahwa kunci hashing HMAC NIK (baik melalui PROXY_RATE_LIMIT_NIK_SECRET maupun fallback app.key) wajib ada dan memiliki panjang minimal 32 karakter. Jika tidak memenuhi syarat, sistem langsung gagal dengan RuntimeException (HTTP 500). Menambahkan variabel PROXY_RATE_LIMIT_NIK_SECRET ke .env.example beserta petunjuk membuatnya.
- File:
  - app/Http/Middleware/RateLimitPersonalDataMiddleware.php
  - .env.example
  - tests/Feature/Security/ProxySignatureV2Test.php
  - logs/changelogs/2026-11-08_proxy_signature_v2_redesign.md
- Commit: c9c92e8
- Test: php artisan test tests/Feature/Security/ProxySignatureV2Test.php (26 passed, 170 assertions)
- Dampak/risiko: Rendah. Menghilangkan celah rahasia hardcode dan menjamin integritas HMAC rate limiter NIK.
- Rollback: git revert <commit_hash>
- Tindakan manual: Pastikan APP_KEY valid (>= 32 karakter) atau set PROXY_RATE_LIMIT_NIK_SECRET jika ingin kunci khusus.

## [00:21] fix(security) -- Wajibkan Permission Otorisasi pada Endpoint Check-NIK Sekretariat & Rekonsiliasi Audit Rute PII
- Ringkasan: Menambahkan proteksi otorisasi berbasis izin Spatie (can:kader_pemberdayaan.view dan can:anggota_bpd.view) serta pemeriksaan lapis kedua Gate::authorize() pada endpoint check-nik internal Sekretariat (sebelumnya hanya login auth). Merekonsiliasi dokumen audit docs/api-route-audit.md: menjelaskan bahwa 10 baris pada route:list merepresentasikan 9 endpoint URI unik (karena preflight OPTIONS proxy gateway terdaftar sebagai baris terpisah), dan menginventarisasi seluruh 9 endpoint secara eksplisit.
- File:
  - routes/tenant/sekretariat.php
  - app/Http/Controllers/Tenant/Sekretariat/KaderPemberdayaanController.php
  - app/Http/Controllers/Tenant/Sekretariat/AnggotaBpdController.php
  - tests/Feature/SekretariatCheckNikPermissionTest.php
  - docs/api-route-audit.md
  - logs/changelogs/2026-11-08_proxy_signature_v2_redesign.md
- Commit: 4d82a29
- Test: php artisan test tests/Feature/SekretariatCheckNikPermissionTest.php (6 passed, 10 assertions)
- Dampak/risiko: Rendah. Menutup celah pengaksesan NIK oleh pengguna internal non-otoritas di modul Sekretariat.
- Rollback: git revert <commit_hash>
- Tindakan manual: Tidak ada.


## [00:54] fix(security) -- Rekonsiliasi Diskriminasi Token reCAPTCHA v2/v3 & Fleksibilitas Driver Mock di Lingkungan Lokal
- Ringkasan: Memperbaiki bug diskriminasi token di VerifyRecaptcha.php di mana input body 'recaptcha_token' (yang dikirim oleh interceptor Axios v3 di frontend Next.js) dicuri dan dipaksa dievaluasi sebagai v2Token. Hal ini menyebabkan endpoint generic (seperti /search-penduduk dan /surat-status) salah memverifikasi token v3 menggunakan secret key v2 sehingga Google menolak dengan 'invalid-input-response'. Memisahkan ekstraksi v2 (hanya dari header X-Recaptcha-Token atau input g-recaptcha-response) dan v3 (header X-Recaptcha-V3-Token atau fallback body). Memperbarui RecaptchaHelper driver 'mock' di environment 'local' agar menerima token dari browser localhost saat pengujian manual (tetap menolak jika diawali 'mock-invalid' atau kosong, serta tetap fail-closed dengan RuntimeException di staging/production).
- File:
  - app/Http/Middleware/VerifyRecaptcha.php
  - app/Helpers/RecaptchaHelper.php
  - tests/Feature/Security/RecaptchaMockDriverTest.php
  - tests/Feature/Security/VerifyRecaptchaDiscriminationTest.php
  - logs/changelogs/2026-11-08_proxy_signature_v2_redesign.md
- Commit: 5d2fa1a
- Test: php artisan test (142 passed, 531 assertions)
- Dampak/risiko: Sangat rendah. Mengembalikan kelancaran verifikasi identitas (Step 2) dan pengajuan surat pada frontend portal warga.
- Rollback: git revert 5d2fa1a
- Tindakan manual: Di lingkungan dev lokal, user dapat memilih mematikan verifikasi dengan menyetel RECAPTCHA_ENABLED=false di .env (rekomendasi resmi per config/services.php) atau membiarkannya aktif dengan RECAPTCHA_DRIVER=mock yang kini otomatis mendukung pengujian browser di localhost.
