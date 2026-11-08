# Audit Lengkap Rute API — Sistem Informasi Desa Cibatu

Dokumen ini merupakan hasil audit komprehensif terhadap seluruh rute API yang terdaftar di aplikasi backend Laravel (`sistem-desa-cibatu`), mencakup verifikasi middleware, klasifikasi data kependudukan sensitif (PII Warga sesuai UU No. 27/2022 PDP), dan status proteksi kriptografisnya.

- **Tanggal Audit**: 2026-11-08
- **Branch Repositori**: `fix/proxy-redesign`
- **Lingkungan**: Development / Production Readiness

## 1. Ringkasan Eksekutif Hasil Audit

| Indikator | Nilai | Catatan |
|---|:---:|---|
| **Total Endpoint API** | `68` | Seluruh rute dengan prefix `api/*` dan sub-rute API internal |
| **Rute Menyentuh Data Kependudukan (PII)** | `10` | 10 baris rute pada `route:list` (9 endpoint URI unik, termasuk gateway proxy V2) |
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
| `GET` | `/sekretariat/anggota-bpd/api/check-nik` | `web, auth, can:anggota_bpd.view` | YA (PII Personal) | **Session Auth + RBAC Gate** | Aman |
| `GET` | `/sekretariat/kader-pemberdayaan/api/check-nik` | `web, auth, can:kader_pemberdayaan.view` | YA (PII Personal) | **Session Auth + RBAC Gate** | Aman |

---

## 3. Analisis & Rekonsiliasi Endpoint Kependudukan Sensitif (PII)

> **Catatan Rekonsiliasi Jumlah**:  
> - Pada `php artisan route:list`, rute PII tercatat sebanyak **10 baris**, karena rute Gateway Proxy V2 `/api/proxy/v1/{path?}` terdaftar dua kali (metode preflight `OPTIONS` dan metode agregat `GET|POST|PUT|PATCH|DELETE|OPTIONS`).
> - Dari segi resource aplikasi, terdapat **9 endpoint URI unik** yang menyentuh data kependudukan sensitif. Seluruh 9 endpoint ini terproteksi 100% oleh tanda tangan digital proxy V2 atau autentikasi sesi + izin RBAC.

Berikut inventaris rinci ke-9 endpoint unik tersebut:

1. `ANY /api/proxy/v1/{path?}` (Gateway Proxy Protokol V2)
   - Metode: `OPTIONS`, `GET`, `POST`, `PUT`, `PATCH`, `DELETE`
   - Middleware: `api`, `proxy.signature.v2`
   - Peran: Pintu gerbang utama server-to-server Next.js ke seluruh layanan warga dengan verifikasi digital signature HMAC-SHA256, hash raw body/multipart, timestamp $\pm 60$ detik, dan anti-replay nonce 120 detik.
   - **Status**: Terproteksi ketat (Fail-closed 401).

2. `POST /api/v1/search-penduduk`:
   - Middleware: `api`, `proxy.signature.v2`, `throttle.personal`, `captcha`
   - Mengembalikan data verifikasi penduduk tersamar untuk pengajuan layanan warga.
   - **Status**: Terproteksi ketat lewat proxy V2, rate limit IP, rate limit HMAC NIK, dan CAPTCHA.

3. `POST /api/v1/bantuan-sosial/check`:
   - Middleware: `api`, `proxy.signature.v2`, `throttle.personal`, `captcha`
   - Menampilkan status penerimaan bansos warga berdasarkan NIK.
   - **Status**: Terproteksi ketat lewat proxy V2, rate limit IP, rate limit HMAC NIK, dan CAPTCHA.

4. `POST /api/v1/surat-status`:
   - Middleware: `api`, `proxy.signature.v2`, `throttle.personal`, `captcha`
   - Memeriksa progres surat menggunakan HTTP POST body JSON (mencegah pencatatan NIK pada query log server).
   - **Status**: Terproteksi ketat lewat proxy V2, rate limit IP, rate limit HMAC NIK, dan CAPTCHA.

5. `POST /api/v1/surat-history`:
   - Middleware: `api`, `proxy.signature.v2`, `throttle.personal`, `captcha`
   - Menampilkan riwayat permohonan surat warga.
   - **Status**: Terproteksi ketat lewat proxy V2, rate limit IP, rate limit HMAC NIK, dan CAPTCHA.

6. `POST /api/v1/surat-pengajuan`:
   - Middleware: `api`, `proxy.signature.v2`, `throttle:100,1`, `VerifyRecaptcha:v2`
   - Dilengkapi validasi Anti-IDOR pada controller (memverifikasi kesesuaian `penduduk_id` dengan NIK dan tanggal lahir).
   - **Status**: Terproteksi ketat.

7. `POST /api/v1/pengaduan/submit`:
   - Middleware: `api`, `proxy.signature.v2`, `throttle:100,1`, `VerifyRecaptcha:v2`
   - Menerima laporan warga beserta bukti foto multipart.
   - **Status**: Terproteksi ketat.

8. `GET /sekretariat/kader-pemberdayaan/api/check-nik`:
   - Middleware: `web`, `auth`, `can:kader_pemberdayaan.view`
   - Controller Gate: `Gate::authorize('kader_pemberdayaan.view')`
   - Endpoint AJAX internal untuk modul administrasi desa pada dashboard admin.
   - **Status**: Terproteksi penuh oleh sesi autentikasi dan otorisasi izin Spatie (bukan sekadar login).

9. `GET /sekretariat/anggota-bpd/api/check-nik`:
   - Middleware: `web`, `auth`, `can:anggota_bpd.view`
   - Controller Gate: `Gate::authorize('anggota_bpd.view')`
   - Endpoint AJAX internal untuk modul administrasi BPD pada dashboard admin.
   - **Status**: Terproteksi penuh oleh sesi autentikasi dan otorisasi izin Spatie (bukan sekadar login).

