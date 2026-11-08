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
- **Commit**: (akan dicatat setelah commit)
- **Test**:
  - `php artisan test tests/Feature/Security/ProxySignatureV2Test.php`: PASS (14 passed, 73 assertions)
  - `php artisan test`: PASS (111 passed, 375 assertions, duration 13.34s)
- **Dampak/risiko**: Klien Next.js warga wajib mengirim 6 header keamanan V2 (`X-Key-Id`, `X-Timestamp`, `X-Nonce`, `X-Client-Ip`, `X-Content-Sha256`, `X-Signature`) saat memanggil endpoint proxy `/api/proxy/v1/*`. Permintaan tanpa signature valid akan menerima HTTP 401 Unauthorized secara fail-closed.
- **Rollback**: `git revert <commit_hash>`
- **Tindakan manual**:
  - Pastikan `.env` di server Laravel memuat `PROXY_SIGNING_KEY` (string acak minimal 32 karakter hex) dan `PROXY_KEY_ID`.
  - Pastikan `TRUSTED_PROXIES` disetel sesuai IP proxy reverse proxy lokal / production.
