# Changelog: 2026-11-08 — Proxy Signature V2 Redesign (Laravel Backend)

## [17:50] security — Implementasi Protokol Proxy Signature V2 & Fail-Closed Gateway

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

## [19:15] fix & test — Perbaikan Anomali 302, Perlindungan Anti-IDOR, Verifikasi Hash Multipart & Quality Gate Penuh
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
- **Commit**: (menunggu commit)
- **Test**:
  - `php artisan test tests/Feature/Security/ProxySignatureV2Test.php`: PASS (19 passed, 115 assertions)
  - `php artisan test`: PASS (115 passed, 412 assertions, 40.47s)
  - `./vendor/bin/pint --dirty --test`: PASSED (0 violation)
  - `npm run build`: PASSED (Vite build production 36.67s)
- **Dampak/risiko**: Seluruh endpoint data personal kini tertutup total dari akses publik langsung tanpa signature V2.
- **Rollback**: `git checkout HEAD~1 <file>`
- **Tindakan manual**: Pastikan driver cache di produksi menggunakan Redis atau Database (`CACHE_STORE=database` / `PROXY_CACHE_STORE=database`) agar atomisitas `Cache::add()` terjamin.

## [20:45] security — Multipart Canonical Digest, CAPTCHA Mock Driver, Rate Limit Per-NIK Terpisah & Chat Hardening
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
- **Commit**: (menunggu commit)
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
