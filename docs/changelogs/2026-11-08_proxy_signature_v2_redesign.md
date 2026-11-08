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
