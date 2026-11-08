# 🔍 Audit & Analisis Keamanan Frontend Web Warga (Cibatu Vibe AI)

**Tanggal Audit:** 8 November 2026  
**Repositori Target:** [`cibatu-vibe-ai`](https://github.com/SunnFlower47/web-desa-sid.git) (`D:\SISTEM-DESA-CIBATU\cibatu-vibe-ai`)  
**Backend:** Sistem Informasi Desa Cibatu (Laravel 12)  
**Status:** Tahap Development (Analisis Arsitektur & Keamanan Defensif)

---

## 1. Identifikasi Stack & Lingkungan Deployment
- **Framework:** Next.js v16.2.6 (App Router).
- **Library UI:** React 19.2.4, Tailwind CSS v4, Framer Motion v12.38.0, Lucide React, Leaflet.
- **HTTP Client:** Axios v1.16.0 (dengan Request & Response Interceptors).
- **Mode Render:** Hybrid (SSR + ISR/Data Cache + CSR).
  - *Server-Side / SSR:* Root layout (`src/app/layout.jsx`) dan fungsi `generateMetadata` mengeksekusi `getDesaSettings()` di server Node.js.
  - *Data Cache (ISR):* Next.js Route Handler (`src/app/api/proxy/[...path]/route.js`) menerapkan cache level server dengan TTL bertingkat (24 jam untuk struktur desa, 6 jam untuk info desa/GeoJSON, 1 jam untuk statistik, 30 menit untuk anggaran APBDes, 10 menit untuk berita).
  - *Client-Side (CSR):* Seluruh halaman formulir warga (`/layanan/bantuan-sosial`, `/layanan/surat`, `/layanan/status`, `/layanan/pengaduan`, `/layanan/kontak`) bertanda `'use client'` dan dijalankan di browser.
- **Komponen Sisi Server:**
  - Route Handlers Next.js:
    - `src/app/api/proxy/[...path]/route.js` (BFF Reverse Proxy ke Laravel).
    - `src/app/api/storage/[...path]/route.js` (Proxy berkas/gambar publik).
    - `src/app/api/clear-cache/route.js` (Invalidasi cache internal).
  - Server Helpers: `src/lib/server-api.js` (`getDesaSettings`, `getTenantFromHost`).
  - *Server Actions:* Tidak diimplementasikan (direktori `src/app/actions` kosong).
  - *Middleware:* Tidak ada file `middleware.js`; proteksi request langsung ditangani manual via pengecekan `sec-fetch-site` dan `referer` di dalam route proxy.
- **Target Deployment:**
  - Konfigurasi `next.config.mjs` menggunakan `output: 'standalone'`.
  - Berkas `Dockerfile` menjalankan multi-stage build Node 20 Alpine dengan runner `CMD ["node", "server.js"]` pada port `8080`.
  - Menggunakan konfigurasi `.gcloudignore` dengan target deployment **Google Cloud Run (Serverless Containerized Node.js)**. URL produksi tercatat: `https://cibatu-vibe-ai-505268805663.asia-southeast2.run.app`.

---

## 2. Analisis Kunci Proxy (PROXY_CLIENT_KEY & X-Proxy-App-Id)
- **Lokasi Pembacaan:**
  - `src/app/api/proxy/[...path]/route.js` (baris 26):
    ```javascript
    const proxyKey = process.env.PROXY_KEY || process.env.NEXT_PROXY_KEY || process.env.NEXT_PUBLIC_PROXY_KEY;
    ```
  - `src/app/api/storage/[...path]/route.js` (baris 17):
    ```javascript
    const secretKey = process.env.BACKEND_SECRET_KEY || 'CibatuVibeCoding2026';
    ```
- **Bahaya Prefiks & Hardcode:**
  1. *Fallback `NEXT_PUBLIC_PROXY_KEY`:* Jika variabel didefinisikan dengan prefiks `NEXT_PUBLIC_`, Next.js compiler akan menyuntikkannya ke file JavaScript klien di browser.
  2. *Hardcoded Default Secret:* File storage proxy memiliki fallback string bawaan jika `BACKEND_SECRET_KEY` tidak diisi di environment.
- **Lokasi Pengiriman:**
  - Header `'X-Proxy-App-Id': proxyKey` dikirim oleh **Server Node.js Next.js** menuju backend Laravel (`/api/proxy/v1/${path}`).
  - Browser (klien) **TIDAK PERNAH** mengirim header ini secara mandiri; header disematkan di server Next.js.
- **Pemeriksaan Build Artifact (`.next/`):**
  - String pencarian nilai `NEXT_PROXY_KEY` pada seluruh file `.js` di `.next/static` menghasilkan **TIDAK DITEMUKAN** (nilai kunci tidak tertanam di bundle browser).
  - Hal ini karena variabel di `.env` yang aktif menggunakan nama `NEXT_PROXY_KEY` (tanpa prefiks `NEXT_PUBLIC_`).

---

## 3. Alur Panggilan API & Penanganan HMAC Signature
- **Alur Request:**
  `Browser (React Client)` ➔ `Next.js Route Handler (/api/proxy/...)` ➔ `Backend Laravel (/api/proxy/v1/...)` ➔ `Internal Laravel Dispatch (/api/v1/...)`
- **Mekanisme Signature HMAC:**
  - Frontend Next.js **TIDAK menghitung HMAC Signature** untuk request proxy umum; frontend hanya mengirimkan kunci statis `X-Proxy-App-Id`.
  - Di sisi **Backend Laravel (`ApiProxyController.php`)**:
    1. Laravel memverifikasi apakah header `X-Proxy-App-Id` cocok dengan `PROXY_CLIENT_KEY` di server.
    2. Jika cocok, **Laravel sendiri** yang men-generate `X-Signature` HMAC-SHA256 (`hash_hmac('sha256', $timestamp . $method . $signaturePath, $apiKey)`) dan `X-Timestamp`.
    3. Laravel mengeksekusi sub-request internal ke `/api/v1/{path}` dalam proses PHP yang sama (`app()->handle($internalRequest)`), di mana middleware `ApiSignatureMiddleware` memverifikasi signature tersebut.
  - *Catatan Storage Route:* Pada `src/app/api/storage/[...path]/route.js` baris 24-27, terdapat baris perhitungan HMAC `crypto.createHmac('sha256', secretKey)`, namun variabel `signature` tersebut merupakan **dead code** (tidak dikirimkan ke dalam headers fetch).

---

## 4. Pemetaan Endpoint, Data, dan Privasi Data Warga (UU PDP)
Terdapat 20 grup endpoint Laravel yang dipanggil oleh frontend. 

### ⚠️ Temuan Penanganan NIK dan Tanggal Lahir:
1. **Penyimpanan di Web Storage (`sessionStorage`):**
   - 🚨 **TEMUAN KRITIS:** Pada `src/app/layanan/surat/page.jsx` (baris 48–80), data `nik`, `tanggalLahir`, dan seluruh objek `pendudukData` (nama lengkap, alamat, tempat/tanggal lahir, pekerjaan, status perkawinan) **disimpan secara mentah (unencrypted JSON) ke dalam `sessionStorage.setItem('surat_form_state', ...)`** agar state formulir tidak hilang saat refresh/pindah step.
   - *Rekomendasi:* Hapus penyimpanan identitas lengkap dari `sessionStorage`; cukup simpan token sesi sementara terenkripsi atau biarkan di memori React saja.
2. **Penyimpanan di URL / Query Parameter (HTTP GET):**
   - 🚨 **TEMUAN KRITIS:** Pada `src/app/layanan/status/page.jsx` (baris 46–48), pencarian status surat menggunakan metode GET:
     ```javascript
     res = await api.get('/surat-status', { params: { nik, nomor_surat: nomorResi } });
     ```
   - *Dampak:* NIK warga terekspos di query string URL (`/api/proxy/surat-status?nik=...&nomor_surat=...`), sehingga tercatat di browser history, header HTTP `Referer`, dan log web server/reverse proxy.
   - *Rekomendasi:* Ubah endpoint cek status agar menggunakan `POST` dengan NIK di dalam request body.
3. **Penyimpanan Lainnya:**
   - *State React (`useState`):* Ya, tersimpan selama komponen terpasang di memori.
   - *LocalStorage & Cookies:* Tidak digunakan untuk menyimpan data pribadi.
   - *Logging:* Tidak ada logging NIK sengaja di browser; namun error di Route Handler Next.js mencetak URL request yang berpotensi mencatat query string NIK.
   - *Third-party Analytics:* Bersih, tidak ada Google Analytics atau SDK pelacak pihak ketiga.

---

## 5. Implementasi Google reCAPTCHA
- **reCAPTCHA v3 (Invisible):** Dimuat di `src/app/layout.jsx` via site key `NEXT_PUBLIC_RECAPTCHA_V3_SITE_KEY`. Interceptor Axios di `src/lib/api.js` otomatis menghasilkan token untuk setiap request manipulasi data (POST/PUT/DELETE) dan mengirimkannya via header `X-Recaptcha-V3-Token`.
- **reCAPTCHA v2 (Checkbox):** Diwajibkan pada form spesifik warga:
  - Form Kontak (`src/app/layanan/kontak/page.jsx`)
  - Form Pengaduan (`src/app/layanan/pengaduan/page.jsx`)
  - Form Permohonan Surat (`src/app/layanan/surat/page.jsx`)
  - Form Testimoni (`src/app/page.jsx` dan `src/app/testimoni/page.jsx`)
- **Pihak yang Memverifikasi:**
  - Server Next.js **TIDAK memverifikasi** token reCAPTCHA; server hanya meneruskan (*forward*) header `X-Recaptcha-Token` dan `X-Recaptcha-V3-Token` ke backend Laravel.
  - **Backend Laravel** memverifikasi token ke API Google (`https://www.google.com/recaptcha/api/siteverify`) menggunakan Secret Key privat milik server.

---

## 6. Variabel Lingkungan & Pelacakan Git
- **Daftar Variabel yang Dibutuhkan:**
  1. `INTERNAL_API_URL` (URL internal backend Laravel di server)
  2. `NEXT_PROXY_KEY` (atau `PROXY_KEY`) (Shared secret proxy ke Laravel)
  3. `BACKEND_SECRET_KEY` (Secret proxy gambar)
  4. `NEXT_PUBLIC_API_URL` (Base URL publik)
  5. `NEXT_PUBLIC_SITE_URL` (Domain publik web warga)
  6. `NEXT_PUBLIC_RECAPTCHA_V2_SITE_KEY` (Site key reCAPTCHA v2)
  7. `NEXT_PUBLIC_RECAPTCHA_V3_SITE_KEY` (Site key reCAPTCHA v3)
  8. `NEXT_PUBLIC_DEFAULT_TENANT` (Tenant ID default, mis. `cibatu`)
  9. `NEXT_PUBLIC_CENTRAL_DOMAINS` (Domain multi-tenancy)
- **Keberadaan `.env.example`:** Tidak ada di repositori frontend.
- **Pelacakan Git:** Hasil eksekusi `git log --all --oneline -- .env*` menghasilkan 0 entri. File `.env` dan `.env.local` bersih dan **tidak pernah terlacak di riwayat Git**.

---

## 7. Hasil Audit Dependensi (npm audit)
Ditemukan **22 kerentanan** (1 low, 9 moderate, 11 high, 1 critical):
- **Runtime:**
  - `axios` (v1.16.0) ➔ Severity High (Prototype pollution, formToJSON recursion DoS, CIDR NO_PROXY bypass, Header injection).
  - `next` (v16.2.6) ➔ Severity High (SSRF pada Server Actions, Cache Poisoning SSG/ISR, Image Optimization SVG/AVIF DoS).
  - `sharp` (transitive via Next.js) ➔ Severity High (Celah native libvips, libheif, librsvg).
  - `zod` (transitive) ➔ Severity High (Memory exhaustion DoS).
- **Dev-only / Build-time:**
  - `@babel/core` (Moderate — Arbitrary File Read).
  - `baseline-browser-mapping` (Moderate — Process termination DoS).
  - `brace-expansion` (High — ReDoS & memory crash).
  - `postcss` (High — XSS via unescaped `</style>`, path traversal source map).
  - `source-map-js` (High — Event-loop DoS).

---

## 8. Status Aturan Kerja (AGENTS.md)
File `AGENTS.md` di repositori frontend saat ini hanya berisi 5 baris template bawaan Next.js.
### Usulan Aturan Kerja Standar:
1. **Branching Model:** Dilarang commit langsung ke `main`; wajib melalui branch fitur `feat/*` atau perbaikan `fix/*`.
2. **Conventional Commits:** Terapkan standar pesan commit ringkas (`feat:`, `fix:`, `chore:`, dll.).
3. **Pencatatan Changelog:** Setiap perubahan didokumentasikan di `docs/changelogs/`.
4. **Perlindungan Rahasia & PII (UU PDP):**
   - Dilarang membubuhkan prefiks `NEXT_PUBLIC_` pada kunci rahasia atau shared secrets.
   - Dilarang menyimpan NIK / identitas kependudukan di `sessionStorage`, `localStorage`, atau query parameter URL.
   - Dilarang mencetak NIK ke `console.log` atau commit message.
5. **Quality Gate:** Wajib menjalankan `npm run build` dan `npm run lint` sebelum pengajuan PR/merge.

---

## 9. Kesimpulan Desain Arsitektur
**Frontend web warga Sistem Informasi Desa Cibatu mengadopsi Arsitektur Sisi Server (Desain A), bukan murni browser (Desain B).**

**Bukti Konkrit:**
1. Aplikasi dibangun di atas Next.js App Router dengan opsi `output: 'standalone'` dan dideploy sebagai server Node.js mandiri pada container Docker / Google Cloud Run.
2. Request ke backend Laravel dijembatani oleh Route Handler sisi server (`src/app/api/proxy/[...path]/route.js`).
3. Variabel lingkungan tanpa prefiks `NEXT_PUBLIC_` (`NEXT_PROXY_KEY`) hanya dievaluasi di level server Node.js dan **terbukti tidak tertanam** di dalam bundle browser client (`.next/static`).

**Kelemahan & Rekomendasi:**
Meskipun berstatus Desain A, implementasi saat ini memiliki celah keamanan:
1. Endpoint internal `/api/proxy/*` dapat diakses oleh publik tanpa otorisasi/sesi warga, sehingga `X-Proxy-App-Id` hanya melindungi pembatasan origin dari Next.js ke Laravel, bukan otorisasi individual.
2. NIK warga masih terekspos di `sessionStorage` form surat dan query string GET `/surat-status`.
3. Terdapat potensi kebocoran kunci akibat adanya fallback `NEXT_PUBLIC_PROXY_KEY` pada route handler proxy serta nilai default hardcode pada storage proxy.
