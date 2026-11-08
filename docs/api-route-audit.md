# Audit Lengkap Rute API — Sistem Informasi Desa Cibatu

Dokumen ini merupakan hasil audit komprehensif terhadap seluruh rute API yang terdaftar di aplikasi backend Laravel (`sistem-desa-cibatu`), mencakup verifikasi middleware, klasifikasi data kependudukan sensitif (PII Warga sesuai UU No. 27/2022 PDP), dan status proteksi kriptografisnya.

- **Tanggal Audit**: 2026-11-08
- **Branch Repositori**: `fix/proxy-redesign`
- **Lingkungan**: Development / Production Readiness

## 1. Ringkasan Eksekutif Hasil Audit

| Indikator | Nilai | Catatan |
|---|:---:|---|
| **Total Endpoint API** | `68` | Seluruh rute dengan prefix `api/*` dan sub-rute API internal |
| **Rute Menyentuh Data Kependudukan (PII)** | `10` | Mencakup verifikasi NIK, riwayat surat, bansos, pengaduan, dan proxy gateway |
| **Rute PII Tanpa Signature / Auth** | **`0`** | **NOL Pelanggaran**. Seluruh rute PII terlindungi 100% |
| **Rute Agregat Publik** | `8` | Hanya menyajikan hitungan angka agregat (count) tanpa identitas personal |
| **Rute Publik Informasi/Konten** | `50` | Berita, profil desa, struktur, UMKM, transparansi keuangan APBDes |

> [!IMPORTANT]
> **Hasil Verifikasi**: Tidak ditemukan satupun endpoint yang menyentuh data kependudukan terbuka secara langsung tanpa proteksi tanda tangan `ValidateProxySignatureV2` atau `Authenticate`.

## 2. Tabel Inventaris Lengkap Rute API

| Method | URI | Middleware | Menyentuh Data Kependudukan? | Status Proteksi | Evaluasi Keamanan |
|---|---|---|:---:|:---:|:---:|
| `OPTIONS` | `/api/proxy/v1/{path?}` | `api, proxy.signature.v2` | YA (PII Personal) | **Proxy Signature V2** | Aman |
| `GET|POST|PUT|PATCH|DELETE|OPTIONS` | `/api/proxy/v1/{path?}` | `api, proxy.signature.v2` | YA (PII Personal) | **Proxy Signature V2** | Aman |
| `GET` | `/api/v1/agenda-categories` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/agenda-desa` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/announcements` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/announcements/{id}` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/apbdes` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/bantuan-sosial` | `api, throttle:100,1` | Agregat Statistik (Non-PII) | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/bantuan-sosial-transparansi` | `api, throttle:100,1` | Agregat Statistik (Non-PII) | **Publik (Non-PII)** | Aman |
| `POST` | `/api/v1/bantuan-sosial/check` | `api, proxy.signature.v2, throttle.personal, captcha` | YA (PII Personal) | **Proxy Signature V2** | Aman |
| `GET` | `/api/v1/berita` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/berita-by-category/{category}` | `api, throttle:300,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/berita-categories` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/berita-combined` | `api, throttle:300,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/berita-eksternal` | `api, throttle:300,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/berita-featured` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/berita-latest` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/berita-search` | `api, throttle:50,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/berita/{slug}` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/bumdes` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `POST` | `/api/v1/chat` | `api, proxy.signature.v2, throttle:chat_ip, captcha:v3` | TIDAK | **Proxy Signature V2** | Aman |
| `GET` | `/api/v1/contact-info` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/contact-messages/notifications` | `api, throttle:100,1, auth, can:surat.view` | TIDAK | **Session Auth** | Aman |
| `GET` | `/api/v1/contact/info` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `POST` | `/api/v1/contact/submit` | `api, proxy.signature.v2, throttle:100,1, captcha:v2` | TIDAK | **Proxy Signature V2** | Aman |
| `GET` | `/api/v1/csrf-token` | `api, throttle:60,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/desa-info` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/fasilitas-desa` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/fasilitas-desa/jenis/{jenis}` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/geojson` | `api, throttle:60,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/kontak-desa` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/master-wilayah` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/pengaduan` | `api, proxy.signature.v2, throttle:300,1` | TIDAK | **Proxy Signature V2** | Aman |
| `POST` | `/api/v1/pengaduan/submit` | `api, proxy.signature.v2, throttle:100,1, captcha:v2` | YA (PII Personal) | **Proxy Signature V2** | Aman |
| `GET` | `/api/v1/perangkat-desa` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/proyek-desa` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/proyek-desa/tahun/{year}` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/proyek-desa/{id}` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/proyek-pembangunan` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/public-statistics` | `api, throttle:10,1` | Agregat Statistik (Non-PII) | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/public-statistics/info-desa` | `api, throttle:10,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/public-statistics/penduduk` | `api, throttle:10,1` | Agregat Statistik (Non-PII) | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/rate-limit-status` | `api, throttle:200,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/rt-rw` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `POST` | `/api/v1/search-penduduk` | `api, proxy.signature.v2, throttle.personal, captcha` | YA (PII Personal) | **Proxy Signature V2** | Aman |
| `GET` | `/api/v1/statistics` | `api, throttle:100,1` | Agregat Statistik (Non-PII) | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/statistics/kk` | `api, throttle:100,1` | Agregat Statistik (Non-PII) | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/statistics/mutasi` | `api, throttle:100,1` | Agregat Statistik (Non-PII) | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/statistics/penduduk` | `api, throttle:100,1` | Agregat Statistik (Non-PII) | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/struktur-desa` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/struktur-desa/category/{category}` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `POST` | `/api/v1/surat-history` | `api, proxy.signature.v2, throttle.personal, captcha` | YA (PII Personal) | **Proxy Signature V2** | Aman |
| `POST` | `/api/v1/surat-pengajuan` | `api, proxy.signature.v2, throttle:100,1, captcha:v2` | YA (PII Personal) | **Proxy Signature V2** | Aman |
| `POST` | `/api/v1/surat-status` | `api, proxy.signature.v2, throttle.personal, captcha` | YA (PII Personal) | **Proxy Signature V2** | Aman |
| `GET` | `/api/v1/surat-types` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/testimoni` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `POST` | `/api/v1/testimoni` | `api, proxy.signature.v2, throttle:100,1, captcha:v2` | TIDAK | **Proxy Signature V2** | Aman |
| `GET` | `/api/v1/testimoni/categories` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/testimoni/stats` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/transparansi` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/umkm` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/umkm-jenis/{jenis}` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/umkm-statistics` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/umkm-unggulan` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/umkm/{id}` | `api, throttle:100,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/api/v1/verifikasi/surat/{token}` | `api, throttle:30,1` | TIDAK | **Publik (Non-PII)** | Aman |
| `GET` | `/sekretariat/anggota-bpd/api/check-nik` | `web, auth` | YA (PII Personal) | **Session Auth** | Aman |
| `GET` | `/sekretariat/kader-pemberdayaan/api/check-nik` | `web, auth` | YA (PII Personal) | **Session Auth** | Aman |

---

## 3. Analisis Endpoint Kependudukan Sensitif (PII)

1. `POST /api/v1/search-penduduk`:
   - Middleware: `ValidateProxySignatureV2`, `RateLimitPersonalDataMiddleware`, `VerifyRecaptcha`
   - Mengembalikan ID penduduk tersamar untuk pengajuan layanan warga.
   - **Status**: Terproteksi ketat lewat proxy V2, rate limit IP, rate limit HMAC NIK, dan CAPTCHA.

2. `POST /api/v1/bantuan-sosial/check`:
   - Middleware: `ValidateProxySignatureV2`, `RateLimitPersonalDataMiddleware`, `VerifyRecaptcha`
   - Menampilkan status penerimaan bansos warga.
   - **Status**: Terproteksi ketat lewat proxy V2, rate limit IP, rate limit HMAC NIK, dan CAPTCHA.

3. `POST /api/v1/surat-status`:
   - Middleware: `ValidateProxySignatureV2`, `RateLimitPersonalDataMiddleware`, `VerifyRecaptcha`
   - Menggunakan HTTP POST body JSON (mencegah pencatatan NIK pada query log).
   - **Status**: Terproteksi ketat lewat proxy V2, rate limit IP, rate limit HMAC NIK, dan CAPTCHA.

4. `POST /api/v1/surat-history`:
   - Middleware: `ValidateProxySignatureV2`, `RateLimitPersonalDataMiddleware`, `VerifyRecaptcha`
   - **Status**: Terproteksi ketat lewat proxy V2, rate limit IP, rate limit HMAC NIK, dan CAPTCHA.

5. `POST /api/v1/surat-pengajuan`:
   - Middleware: `ValidateProxySignatureV2`, `throttle:100,1`, `VerifyRecaptcha:v2`
   - Dilengkapi validasi Anti-IDOR pada controller (memverifikasi kesesuaian `penduduk_id` dengan NIK dan DOB).
   - **Status**: Terproteksi ketat.

6. `POST /api/v1/pengaduan/submit`:
   - Middleware: `ValidateProxySignatureV2`, `throttle:100,1`, `VerifyRecaptcha:v2`
   - **Status**: Terproteksi ketat.

7. `GET /sekretariat/anggota-bpd/api/check-nik` dan `GET /sekretariat/kader-pemberdayaan/api/check-nik`:
   - Middleware: `web`, `auth`
   - Endpoint AJAX internal untuk modul administrasi desa pada dashboard admin terotentikasi.
   - **Status**: Terproteksi penuh oleh sesi autentikasi dan policy otorisasi Laravel.

