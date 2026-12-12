# Laporan Verifikasi Keamanan Menyeluruh — Sistem Informasi Desa Cibatu

- **Tanggal Verifikasi**: 12 Desember 2026
- **Repo Backend (Laravel 12 / Inertia React 19)**: `sistem-desa-cibatu` — branch `chore/security-verify` (base `main` @ `c4c82b80bc6934e28734015583c4885c1fbde279`, setelah A.1 `fe4271d` & A.2 `8df2ff1`)
- **Repo Frontend (Next.js 16)**: `cibatu-vibe-ai` — branch aktif `fix/proxy-redesign` @ `e228cec` *(catatan: pastikan branch ini sudah di-merge ke `main` dan di-deploy)*
- **Lingkungan Pengujian**: PHP `8.4.27`, Composer, Docker Engine `29.8.1`, Gitleaks `ghcr.io/gitleaks/gitleaks:latest` (`--redact`)
- **Kepatuhan UU PDP & Keamanan**: Tidak ada nilai secret, password, token, maupun NIK/PII asli warga yang dicetak atau disimpan dalam dokumen ini. Seluruh klaim didukung bukti kode (`file:baris`), nama test, atau keluaran perintah nyata; item tanpa bukti ditandai **"belum terbukti"**.

---

## B.1 Matriks Penutupan Temuan Audit Awal (1.1 – 10.2) & Temuan Susulan (S1 – S9)

### A. Temuan Audit Awal (1.1 – 10.2)

| No | Judul Temuan | Status | Bukti Nyata (`file:baris` / Test / Output) | Sisa Risiko |
|---|---|---|---|---|
| **1.1** | `.dockerignore` tidak ada | **Tutup** | `.dockerignore:1-38` mengecualikan `.env`, `.env.*`, `.git/`, `vendor/`, `node_modules/`, `storage/logs/*`, `*.sql`, `*.zip`; `docker build -f Dockerfile.prod` sukses (`fe4271d`). | Image backend steril, **tetapi** di repo frontend `cibatu-vibe-ai/Dockerfile:40` masih ada `COPY --from=builder /app/.env ./.env` (risiko tinggi jika build image frontend lokal). |
| **1.2** | Kredensial aktif di `.env` lokal | **Terbuka** | Gitleaks `dir --redact` menemukan 6 entri di `.env` lokal Laravel (`L13,17,18,24,116,135`) + 7 entri di `.env`/`.env.local` frontend + 8 entri di `storage/logs/laravel.log` (`L8130-8965`) + 1 historis di git commit awal `8d4742cf` (`config/app.php:135`). | Kredensial lokal tidak ter-commit di HEAD, namun kebocoran historis di log lokal & commit `8d4742cf` tetap berisiko bila kunci lama belum dirotasi. |
| **2.1** | `SESSION_ENCRYPT` / `SESSION_SECURE_COOKIE` dimatikan | **Tutup** *(kode)* / **Belum terbukti** *(env prod)* | `config/session.php:50,172,185,202` default `encrypt=true`, `secure=true`, `http_only=true`, `same_site=strict`; `.env.example:42,45` menyetel `true`. | Nilai aktual di `.env` server produksi **belum terbukti** (wajib diverifikasi manual pemilik). |
| **2.2** | Kebijakan password lemah | **Terbuka** | Tidak ada kustomisasi `Password::defaults()` di `app/Providers/*` (hanya min 8 karakter); `SettingsController.php:57,103` & `UserController.php:52,102` hanya `min:8` tanpa kompleksitas/`uncompromised()`. | Akun admin dapat memakai password lemah seperti `12345678`. |
| **2.3** | Paket 2FA terpasang tapi tidak dipakai | **Terbuka** | `composer.json:25` memuat `pragmarx/google2fa-laravel: ^3.0`; 0 pemakaian di alur login (`routes/auth.php`, `AuthenticatedSessionController.php`). | Akun admin/Super Admin masih single-factor (password + reCAPTCHA). |
| **3.1** | Hapus surat hanya cek `surat.view` | **Sebagian** | `SuratPengajuanController::destroy` sudah cek `surat.delete` (`AuthorizationGranularTest::test_user_with_only_surat_view_cannot_delete_surat_pengajuan` PASS). Namun `TteController::sign` (`L34`) & `SuratPengajuanController::updateStatus/store/update` masih hanya cek `surat.view`. | User dengan izin baca surat (`surat.view`) masih dapat memproses status & memicu tanda tangan elektronik BSrE (`POST /admin/tte/{suratPengajuan}/sign`). |
| **3.2** | Otorisasi backup longgar (download/hapus/restore) | **Tutup** | `BackupController` membatasi `backup.view/create/download/delete/restore`; `RolesAndPermissionsSeeder` membatasi `backup.download` hanya Super Admin; `BackupPermissionTest` (3 passed) & `AuthorizationGranularTest` (4 passed). | Pastikan `RolesAndPermissionsSeeder` / migrasi `2026_11_07_000001_seed_granular_rbac_permissions` sudah dijalankan di produksi. |
| **3.3** | Unduh berkas generik `/file/download/{path}` (IDOR) | **Tutup** | Grep `file/download\|downloadFile` di `routes/` & `app/` menghasilkan 0 kecocokan. Seluruh unduhan berkas sensitif melewati controller terproteksi + Gate (`KeputusanKadesStorageTest`, `KuitansiAnggaranStorageTest`, `LampiranSuratStorageTest`, `MutasiStorageTest`, `PengaduanStorageTest`, `PeraturanDesaStorageTest`, `SuratBalasanStorageTest` — semuanya PASS). | Sisa risiko di endpoint berbeda: `DesaInfoApiController::getGeoJson` (`L162-209`) memiliki potensi local JSON read & SSRF bila setting `batas_wilayah_geojson` dimanipulasi. |
| **4.1** | Proxy HMAC dengan kunci statis (signing oracle) | **Tutup** | Protokol `CIBATU-PROXY-V2` (HMAC-SHA256 + timestamp + nonce anti-replay + body/multipart SHA-256 + rotasi kunci `PROXY_SIGNING_KEYS`, fail-closed min 32 karakter) aktif di `ValidateProxySignatureV2.php` & `cibatu-vibe-ai/src/lib/security.js:46-64,88-345`; `ProxySignatureV2Test` PASS. | Di frontend, `cibatu-vibe-ai` masih berada di branch `fix/proxy-redesign` (`e228cec`) — status deployment ke produksi **belum terbukti**. |
| **4.2** | Mass assignment `MasterJabatan` | **Sebagian** | `app/Models/MasterJabatan.php:13-19` sudah memakai `$fillable` (0 model di `app/Models/` memakai `$guarded = []`). Namun `MasterJabatanController.php:45,66` masih memanggil `create/update($request->all())` (injeksi `slug` tak tervalidasi), dan `Api/PengaduanController.php:62,78` memakai `$request->all()` ke `Pengaduan::create()` padahal `tanggapan`, `tanggal_tanggapan`, `user_id` ada di `$fillable`. | Risiko **Tinggi** pada `POST /api/v1/pengaduan/submit` (publik bisa menyuntikkan balasan admin palsu) dan rendah pada `MasterJabatanController`. |
| **4.3** | Stored XSS lewat `dangerouslySetInnerHTML` pada berita | **Terbuka** | `dompurify` tidak diimpor di Laravel maupun frontend (`cibatu-vibe-ai/package.json` tidak memuat `dompurify`). Titik render mentah: `resources/js/Pages/Tenant/Berita/Show.jsx:125,131`, `Berita/Index.jsx:144`, dan `cibatu-vibe-ai/src/app/info/berita/[slug]/page.jsx:125-127`. Diperparah CSP yang mengizinkan `'unsafe-inline'` (backend) dan ketiadaan CSP (frontend). | Editor/admin terkompromi (atau berita yang dimodifikasi) dapat mengeksekusi JS di browser Super Admin maupun warga pengunjung portal. |
| **5.1** | NIK di nama berkas lampiran | **Tutup** | `SuratPengajuanApiController.php:141-143` menyimpan ke disk `'local'` dengan nama `(string) Str::uuid().'.'.$ext`; `LampiranSuratStorageTest` PASS. | Minor: masih memakai `$file->getClientOriginalExtension()` alih-alih `$file->extension()`. |
| **5.2** | Dokumen mutasi ke disk default | **Tutup** | `MutasiService.php:746` memakai `storeAs('mutasi-documents', $filename, 'local')`; `MutasiStorageTest` (4 passed) & `StorageDiskExplicitTest` (PASS, `$ignoredDirectories = []`). | Tidak ada sisa risiko pada mutasi; perhatikan beberapa upload lain (`DesaSettingsController`, `VillageProfileController`, `KontakDesaController`) masih memakai disk default. |
| **6.1** | NIK/NKK tanpa enkripsi kolom | **Terbuka** | Grep `encrypted` di `app/Models/*` menghasilkan 0 temuan; kolom `nik`, `nkk`, `nik_pengaju`, `nik_pemilik` disimpan plaintext di MySQL. | Bila terjadi kebocoran SQL dump / backup tidak terenkripsi, seluruh NIK/NKK warga langsung terbaca (dampak kepatuhan UU PDP). |
| **6.2** | NIK/tanggal lahir di log aplikasi | **Sebagian** | Log PII di kode sudah dibersihkan (`BantuanSosialNoPiiLogTest` PASS, `StoreSuratAction`, `MutasiService`, `BsreService`), namun `storage/logs/laravel.log` lokal masih menyimpan riwayat lama (8 temuan Gitleaks) dan `LoginRequest.php:47,62` mencatat email mentah. | Log lama di lokal & server produksi perlu dirotasi/dibersihkan; redaksi email di log login disarankan. |
| **6.3** | Audit log menyimpan snapshot NIK | **Terbuka** | `Penduduk.php:75-81`, `PendudukDomisili.php:156`, `SuratPengajuan.php:179`, `Umkm.php:161`, dan `KartuKeluarga.php:182` (`logFillable()`) menulis `nik`, `nkk`, `nik_pengaju`, `nik_pemilik` ke `activity_log.properties`. | Siapa pun yang memiliki `settings.view` dapat membaca histori NIK warga lewat menu Audit Log meskipun tidak memiliki `penduduk.view`. |
| **7.1** | Advisory Composer (58) | **Sebagian** | Seluruh 58–59 advisory batch 25 Nov 2026 telah ditutup (`0` advisory di `d68f274`), namun per 12 Des 2026 `composer audit` melaporkan **14 advisory baru** (12 medium, 2 low) pada `laravel/framework` (9), `guzzlehttp/guzzle` (2), `nesbot/carbon` (2), dan `league/commonmark` (1). | Perlu batch patch rutin berkala (tidak ada advisory critical/high). |
| **7.2** | Kerentanan NPM | **Sebagian** | Frontend `cibatu-vibe-ai`: `npm audit --omit=dev` = **0 vulnerabilities**. Backend Laravel: `npm audit` & `npm audit --omit=dev` = **3 vulnerabilities** (1 high `dompurify <=3.4.18` transitif via `jspdf`, 2 low `quill =2.0.3` via `react-quill-new`, fungsi `getSemanticHTML()` tidak dipanggil). | `dompurify` bisa diperbaiki non-breaking lewat `npm audit fix`; `quill` risiko rendah (tidak memanggil export HTML). |
| **8.1** | `trustProxies('*')` | **Tutup** *(kode)* / **Belum terbukti** *(env prod)* | `bootstrap/app.php:29-34` memakai `env('TRUSTED_PROXIES', '127.0.0.1,::1')`; `.env.example:110` menyetel `127.0.0.1,::1`. | Perlu verifikasi manual bahwa `.env` produksi tidak menyetel `TRUSTED_PROXIES=*`. |
| **8.2** | `AdminSecurityMiddleware` tidak terpasang | **Sebagian** | Terdaftar di `bootstrap/app.php:53` (grup `web`), `SecurityHeadersTest` PASS, terbukti pada `curl -I /login`. Belum terpasang pada grup `api`, belum ada `Strict-Transport-Security` & `Permissions-Policy`, dan `X-Powered-By: PHP/8.4.28` masih terbuka. | Respons API & hardening HSTS/CSP produksi masih perlu ditingkatkan. |
| **8.3** | Konsol MinIO terbuka dengan password bawaan | **Terbuka** *(file legacy)* | `docker-compose.dev.yml:35-49` sudah beralih ke SeaweedFS terikat `127.0.0.1:8333/9333`, namun `docker-compose.minio.yml:8-12` masih ada di repo dengan `minioadmin/minioadmin` pada `0.0.0.0:9000` & `9001`. | Jika `docker-compose.minio.yml` dijalankan di VPS, konsol admin MinIO langsung terekspos ke internet dengan password default. |
| **9.1** | Pembersihan audit log tanpa izin khusus | **Tutup** | `AuditLogController.php:18,132` mengunci `clear()` ke `audit.manage`; `AuthorizationGranularTest::test_user_with_only_settings_view_cannot_clear_audit_logs` PASS. | `index`/`show`/`export` masih menggunakan `settings.view` (bukan `audit_log.view`). |
| **9.2** | Ekspor audit log masih stub | **Terbuka** | `AuditLogController.php:147-160` mengembalikan JSON `'PDF export not implemented yet'` dan `'Excel export not implemented yet'`. | Fitur kepatuhan/audit forensik belum fungsional. |
| **10.1** | Restore database `DROP TABLE` tanpa staging/pengaman | **Sebagian** | `BackupService.php:142-185` kini memvalidasi nama file, integritas ZIP, keberadaan `.sql`, dan wajib membuat `pre_restore_safety_*` sebelum restore (`BackupSafetyTest` 5 passed). Namun `restoreViaPdo()` (`L309-316`) masih melakukan `DROP TABLE` langsung di DB utama tanpa staging DB. | Bila restore PDO gagal di tengah jalan, DB aktif dalam keadaan kosong hingga dipulihkan manual dari `pre_restore_safety_*`. |
| **10.2** | Tidak ada backup offsite | **Terbuka** | `config/backup.php:153-155,258` hanya menulis ke `'disks' => ['local']`; tidak ada sinkronisasi offsite (S3/R2). | Kehilangan seluruh data apabila disk server rusak/ransomware. |

### B. Temuan Susulan (S1 – S9)

| No | Judul Temuan Susulan | Status | Bukti Nyata (`file:baris` / Test / Output) | Sisa Risiko |
|---|---|---|---|---|
| **S1** | Backup ZIP memuat `.env` / `.git` / log | **Terbuka** | `config/backup.php:17-29` menyertakan `base_path()` dan hanya mengecualikan `vendor` & `node_modules`. `BackupService.php:96-101` masih menyediakan opsi backup `files` dan `full`. | Backup tipe `files`/`full` membocorkan `.env`, riwayat `.git`, dan `storage/logs` ke dalam arsip ZIP (dan tidak terenkripsi bila `BACKUP_ARCHIVE_PASSWORD` kosong). |
| **S2** | NIK di query string GET dan `sessionStorage` frontend | **Tutup** *(branch FE)* | `cibatu-vibe-ai/src/lib/api.js:130-149`, `src/lib/security.js:385-386` (menolak GET status/riwayat), `src/app/layanan/surat/page.jsx:89-97` (`sessionStorage` hanya `{ step, selectedSurat }`, 0 PII di URL/storage). | Pastikan branch `fix/proxy-redesign` frontend (`e228cec`) di-merge ke `main` & di-deploy. |
| **S3** | Relay proxy tanpa allowlist & kunci cadangan hardcode | **Tutup** | `ApiProxyController.php` (`ALLOWED_ROUTES` + anti-traversal) & `cibatu-vibe-ai/src/lib/security.js:46-86,351-495` (allowlist 27 rute + 8 prefix storage + fail-closed min 32 char, 0 fallback key). | Temuan baru di frontend: `POST /api/clear-cache` (`cibatu-vibe-ai/src/app/api/clear-cache/route.js:4-12`) tanpa autentikasi/guard environment. |
| **S4** | Endpoint personal tanpa CAPTCHA/rate limit memadai | **Sebagian** | Backend: `routes/api.php:134,154-156,160` sudah memakai `proxy.signature.v2` + `throttle.personal` / `throttle:100,1` + `captcha`. Frontend: `cibatu-vibe-ai/src/app/layanan/bantuan-sosial/page.jsx:38-47` memakai `fetch` langsung sehingga melewati interceptor reCAPTCHA v3 di `src/lib/api.js:18-58`. | Alur cek bansos dari portal bisa gagal saat reCAPTCHA v3 aktif di produksi atau memerlukan penyelarasan klien. |
| **S5** | Endpoint chat tanpa throttle | **Tutup** | `routes/api.php:157` memakai `['proxy.signature.v2', 'throttle:chat_ip', 'captcha:v3']`; `AiChatSecurityTest` (4 passed). | Minor: `AiController.php:36-37` memakai header `X-Tenant` untuk cache key tanpa allowlist; `GEMINI_API_KEY` dikirim lewat query string `?key=`. |
| **S6** | Rahasia cadangan hardcode di limiter NIK | **Tutup** | `RateLimitPersonalDataMiddleware.php` (commit `c9c92e8`): hapus fallback hardcode, fail-closed `RuntimeException` bila `<32` char; `.env.example:105` menambahkan `PROXY_RATE_LIMIT_NIK_SECRET`; `ProxySignatureV2Test` PASS. | Nol sisa risiko. |
| **S7** | Impor Excel tanpa throttle dan menerima `.xls` | **Terbuka** | `routes/tenant/admin.php:72-85` tanpa middleware `throttle:`; `ImportController.php:40,59,76,95,112,129,143,160,180,211,242` masih menerima `mimes:xlsx,xls`; `ImportService.php:296` memuat seluruh file ke RAM via `Excel::toArray`. | Risiko DoS memori/CPU dan permukaan serangan parser BIFF8 `.xls` lama. |
| **S8** | `Dockerfile.prod` worker FrankenPHP | **Tutup** | Commit `fe4271d`: `ENV FRANKENPHP_CONFIG="worker ./public/index.php"` dihapus; image `desa-cibatu-prod` dibuild ulang & dijalankan tanpa override env FrankenPHP/Caddy/command -> `GET /up` HTTP 200 & `GET /login` HTTP 200 (`Auth/Login`). | Container masih berjalan sebagai `uid=0(root)` (lihat B.6). |
| **S9** | Pint penuh gagal di berkas lama | **Tutup** | Commit `8df2ff1`: 305 berkas PHP lama diformat khusus styling tanpa perubahan logika; `./vendor/bin/pint --test` penuh lulus (`passed`, exit code 0); `php artisan test` tetap hijau (144 passed, 3 skipped, 555 assertions). | Nol sisa risiko. |

---

## B.2 Autentikasi & Sesi

1. **Rate Limit / Lockout Login**:
   - `app/Http/Requests/Auth/LoginRequest.php:43,54,77-101`: `RateLimiter::tooManyAttempts($this->throttleKey(), 5)` dengan kunci `Str::lower(email)|IP`, decay default 60 detik.
   - `routes/auth.php:15`: `POST /login` dilindungi middleware `recaptcha` (`VerifyRecaptcha`), **tanpa `throttle:` per-IP** -> rentan *password spraying* (1–4 percobaan per email dari 1 IP).
   - `RecaptchaForgotPasswordMiddleware.php:24` & `RecaptchaResetPasswordMiddleware.php:24` melewati validasi reCAPTCHA jika `config('app.debug') === true`.
2. **Regenerasi Sesi**:
   - Login (`AuthenticatedSessionController.php:39`): `$request->session()->regenerate()` **[Aman]**.
   - Logout (`AuthenticatedSessionController.php:59-64,74-78`) & Delete Account (`ProfileController.php:70-75`): `logout()`, `session()->invalidate()`, `session()->regenerateToken()` **[Aman]**.
   - Ganti password (`PasswordController.php:23-25`, `ProfileController.php:52-54`) & reset password (`NewPasswordController.php:48-51`): **tidak** menginvalidasi sesi aktif di perangkat lain (`logoutOtherDevices` / hapus baris `sessions`).
3. **Masa Sesi & Idle Timeout**:
   - `config/session.php:21,35,37`: `driver` default `database`, `lifetime` default **30 menit** (sliding idle timeout), `expire_on_close` default `false`. `config/auth.php:113`: `password_timeout` = 1800 detik (30 menit).
   - **Tidak ada** middleware *absolute session timeout* (sesi dapat bertahan tak terbatas selama aktif tiap <30 menit).
4. **Atribut Cookie per Environment**:
   - `config/session.php:50,172,185,202,215`: default `encrypt=true`, `secure=true`, `http_only=true`, `same_site=strict`, `partitioned=false` (dikontrol env, tanpa percabangan `app()->environment()`).
   - Terbukti pada `curl -I /login` dari container: `laravel-session` membawa `httponly; samesite=strict; Max-Age=1800` (atribut `secure` tidak muncul di tes lokal karena container uji menyetel `SESSION_SECURE_COOKIE=false` untuk HTTP lokal; di produksi wajib `true`).
5. **Alur Reset Password & Account Enumeration**:
   - `config/auth.php:93-100`: `expire` = 60 menit, `throttle` = 60 detik. Tidak ada route-level `throttle:` di `routes/auth.php:20-29`.
   - **[Sedang] Account Enumeration**: `PasswordResetLinkController.php:39-42` membedakan `RESET_LINK_SENT` vs `INVALID_USER`; `NewPasswordController.php:64-69` secara eksplisit mengembalikan `'Email tidak ditemukan.'` (`INVALID_USER`) vs `'Token reset password tidak valid...'` (`INVALID_TOKEN`).
   - **[Rendah]**: `AppServiceProvider.php:78-82` memilih URL reset berdasarkan header `Referer` (`localhost:3000`).
6. **Kebijakan Password**:
   - **[Sedang]**: `Password::defaults()` tidak dikustomisasi (hanya min 8 karakter). `SettingsController.php:57,103` & `UserController.php:52,102` hanya mengecek `min:8`.
7. **Endpoint Login Lain**:
   - Tidak ada endpoint login lain selain `GET/POST /login` (`routes/auth.php:12-15`). Route registrasi publik nonaktif (`RegistrationTest` PASS). Sanctum sudah dihapus. `GET /api/v1/contact-messages/notifications` (`routes/api.php:137`) memakai middleware `auth` pada grup `api` yang tidak memuat session middleware.

---

## B.3 Otorisasi Menyeluruh (`routes/web.php` & `routes/tenant/*`)

> Catatan: Seluruh `routes/tenant/*.php` dibungkus `Route::middleware('auth')` di `routes/web.php:39-93`. `AuthServiceProvider.php:22` memiliki bug import pada mapping `KartuKeluargaPolicy` (kehilangan `use App\Models\KartuKeluarga;`, meski Laravel auto-discovery masih menemukan policy).

### 1. Matriks Otorisasi Route

#### A. Route HANYA `auth` (0 Permission) — **Menyentuh Data Kependudukan / PII Warga [KRITIS / TINGGI]**
| File Route & Path | Controller | Data / Aksi yang Terekspos |
|---|---|---|
| `routes/tenant/admin.php:134-139` (`/buku-administrasi/*`) | `BukuAdministrasiController` | **[KRITIS]** Lihat & ekspor Excel/PDF `buku-induk-penduduk`, `buku-mutasi-penduduk`, `buku-ktp-kk`, `buku-penduduk-sementara`, dll. (NIK, NKK, TTL, alamat seluruh warga). |
| `routes/tenant/kependudukan.php:38-41` (`/mutasi/search-kk`, `search-penduduk`, `check-nkk`, `get-anggota-keluarga`) | `MutasiController` (`L298-405,461-483`) | **[KRITIS]** 4 endpoint AJAX tanpa `Gate::authorize` mengembalikan NIK, NKK, nama, TTL, alamat, dan daftar anggota keluarga. |
| `routes/tenant/pelayanan.php:72-84` (`/bantuan-sosial/*`, `POST /check-nik`, `/penerima/*`) | `BantuanSosialController` | **[KRITIS]** 0 permission di controller (FormRequest hanya cek `'pelayanan_informasi'` yang tak ada di `config/permissions.php`). `check-nik` & `penerima` mengekspos PII penuh + mengizinkan edit/hapus penerima & program. |
| `routes/tenant/pelayanan.php:26` (`GET /admin/surat-pengajuan/check-domisili`) | `CheckDomisiliController` | **[KRITIS]** 0 permission; mengembalikan PII lengkap penduduk domisili berdasarkan NIK. |
| `routes/tenant/pelayanan.php:88` (`/pengaduan` resource CRUD) | `PengaduanController` | **[TINGGI]** Hanya `showFoto` yang cek `pengaduan.view`; 7 aksi CRUD mengekspos `nik_pelapor`, `telepon`, `email`, `alamat` dan mengizinkan balas email/hapus. |
| `routes/web.php:73-77` (`/notifications`, `/notifications/mark-read`) | `NotificationController` | **[TINGGI]** 0 permission; mengekspos nama pemohon surat/pengaduan dan **`POST /mark-read` mengubah status surat/pengaduan sembarang ID menjadi `diproses`**. |
| `routes/web.php:46-47` (`/dashboard`, `/dashboard/refresh`) | `DashboardController` | **[SEDANG]** Memuat `recentMutasi` dengan relasi `penduduk` penuh tanpa cek `mutasi.view`/`penduduk.view`. |
| `routes/tenant/kependudukan.php:18-27` (`GET /penduduk/export-dinamis`) | Closure | **[RENDAH]** Hanya `auth`, tidak cek `penduduk.export`. |

#### B. Route HANYA `auth` (0 Permission) — Operasional / Keuangan / Aset
- `routes/web.php:51-64` (`POST /clear-cache`, `POST /clear-optimization-cache`) & `routes/tenant/admin.php:28-32` (`POST /settings/clear-cache`) — siapa pun yang login dapat menghapus cache aplikasi.
- `routes/tenant/keuangan.php:18-19` (`MutasiBankController`) — CRUD penuh mutasi kas bank hanya `auth`.
- `routes/tenant/aset.php:11-39` (`AsetInventarisController`, `AsetMutasiController`, `AsetBarangController`) — 0 permission (padahal `aset_*` tersedia di `config/permissions.php:38-40`).
- `routes/tenant/sekretariat.php:20` (`BukuEkspedisiController`) — CRUD penuh hanya `auth`.

#### C. Route dengan Permission Terlalu Kasar (Aksi Tulis/Hapus/Ekspor/TTE Pakai `*.view`)
- `TteController::sign` (`POST /admin/tte/{suratPengajuan}/sign`): hanya cek `surat.view` **[TINGGI]**.
- `SuratPengajuanController` (`store`, `update`, `updateStatus`, `generatePdf`): hanya cek `surat.view`.
- `TrashPendudukController` (`restore`, `forceDelete` hapus permanen penduduk) & `ExportController` (ekspor massal penduduk/KK/bansos/pengaduan): hanya cek `settings.view`, bukan `penduduk.force_delete` / `penduduk.export` **[TINGGI]**.
- `AnggaranController` & `Keuangan\PeraturanDesaController`: seluruh aksi tulis/hapus hanya cek `anggaran.view`.
- `ImportController`: `importPenduduk`, `importBantuanSosial`, `importUmkm` hanya cek `settings.view` (bukan `*.import`).
- `DesaSettingsController::reset` (menjalankan `truncate` & `migrate:refresh`!), `WilayahController`, `ImportConflictController`, `SuratTypeController`: seluruh aksi mutasi hanya cek `settings.view`.
- `BeritaController`, `UmkmController`, `FasilitasDesaController`, `StrukturDesaController`, `KontakDesaController`, `MasterJabatanController`, `ContactMessageController`, `TestimoniController`: seluruh CRUD hanya cek `surat.view`.

#### D. Route dengan Permission Granular (Sudah Baik)
- `routes/tenant/pajak_pbb.php` (`pajak_pbb.view/sync/delete`), `routes/tenant/sekretariat.php` (kecuali `buku-ekspedisi`), `PendudukController` (kecuali closure `export-dinamis`), `KartuKeluargaController`, `PendudukDomisiliController`, `BackupController`, `AuditLogController::clear` (`audit.manage`).

### 2. Model Binding, IDOR & Privilege Escalation
- **[TINGGI] Privilege Escalation di `SettingsController.php:49-131,146-206`**: User dengan `users.create`/`users.edit` (non-Super Admin) dapat menetapkan role `Super Admin` ke dirinya/user baru atau mengubah password akun `Super Admin`. `updateRole`/`deleteRole` tidak melindungi role `Super Admin`.
- **[SEDANG] Missing Parent-Child Scoping (`BantuanSosialController.php:166-213`)**: Route penerima tidak memakai `->scopeBindings()` dan tidak memverifikasi `$penerima->bantuan_sosial_id === $bantuanSosial->id`, sehingga kunci `isEditable()` untuk program selesai/kadaluarsa bisa dilewati.
- **[SEDANG] IDOR Mutasi Status (`NotificationController.php:103-115`)**: `mark-read` dapat mengubah status `SuratPengajuan` yang sudah `selesai` / `is_tte` menjadi `diproses`.

### 3. Mass Assignment & Raw SQL
- **Model**: Seluruh 46 model di `app/Models/` memakai `$fillable`; **0 model** memakai `$guarded = []`.
- **`$request->all()` / `$request->except()` ke Model**:
  - **[TINGGI]** `Api/PengaduanController.php:62,78` (`Pengaduan::create($request->all())`) -> publik bisa menyuntikkan `tanggapan`, `tanggal_tanggapan`, `user_id` yang ada di `Pengaduan::$fillable`.
  - **[RENDAH]** `MasterJabatanController.php:45,66` (`$request->all()`), `KontakDesaController.php:119,127,197,211`, `StrukturDesaController.php:74,119`.
- **Raw SQL (`DB::raw`, `*Raw`, `DB::select`, `DB::statement`)**: Seluruh 52 pemakaian di `app/` sudah diperiksa — menggunakan binding `?` atau ekspresi konstan tanpa interpolasi input pengguna (**0 temuan SQL Injection**).

---

## B.4 Sink XSS, SSRF & Open Redirect

1. **Blade `{!! !!}`**: 4 kemunculan custom (`emails/contact-reply.blade.php:29,34`, `emails/pengaduan-reply.blade.php:32,42`) seluruhnya dibungkus `e()` sebelum `nl2br()` -> **Aman**.
2. **React `dangerouslySetInnerHTML` & DOM XSS**:
   - **[TINGGI] Stored XSS Berita (4.3)**: Editor `react-quill-new` (`BeritaForm.jsx:9,89`) menyimpan HTML mentah ke DB tanpa sanitasi backend. Dirender mentah tanpa `DOMPurify` di:
     - Admin Laravel: `resources/js/Pages/Tenant/Berita/Show.jsx:125,131` & `Berita/Index.jsx:144`.
     - Portal Next.js: `cibatu-vibe-ai/src/app/info/berita/[slug]/page.jsx:125-127`.
   - **[SEDANG] Stored DOM XSS SweetAlert2 `html:`**: 37 lokasi `Swal.fire({ html: \`...${var}...\` })`, berisiko nyata pada data dari publik (`Pengaduan/Index.jsx:46`, `ContactMessage/Index.jsx:36`, `ContactMessage/Show.jsx:32`, `Testimoni/Index.jsx:16`).
   - **[RENDAH]**: 5 komponen pagination merender `link.label` Laravel via `dangerouslySetInnerHTML`.
3. **SSRF & Outbound HTTP (`Http::` / Guzzle)**:
   - **[TINGGI] `DesaInfoApiController::getGeoJson()` (`L152-209`)**: Mengambil `$storedUrl` dari `desa_settings.batas_wilayah_geojson` lalu memanggil `Http::timeout(10)->get($storedUrl)` hanya dengan `filter_var(..., FILTER_VALIDATE_URL)` tanpa allowlist domain / blokir IP privat/loopback/metadata (`127.0.0.1`, `169.254.169.254`, `10.0.0.0/8`), serta pembacaan lokal `Storage::disk('public')->path($cleanPath)` tanpa blokir `..`.
   - **[SEDANG] `SyncPbbMapagbumiJob.php:38`**: Memakai `->withoutVerifying()` (menonaktifkan verifikasi sertifikat TLS, rentan MITM) dan tidak melakukan `urlencode` pada `$nop`.
   - `BeritaEksternalController`, `BsreService`, `AiController`, `ApiProxyController`: host/endpoint hardcoded atau ter-allowlist -> **Bukan SSRF** (catatan: `BeritaEksternalController` belum memakai `Cache::remember`).
4. **Open Redirect**: **0 temuan** di seluruh `app/` (seluruh redirect menggunakan named route, `back()`, atau `intended()`).

---

## B.5 Unggah Berkas & Impor Excel

1. **Temuan Kritis & Tinggi pada Upload**:
   - **[KRITIS] `DesaSettingsController::update` & `updateSetting` (`L52-66,103-114`)**: **Tidak ada validasi tipe file, ekstensi, maupun batas ukuran sama sekali**; memakai disk default dan nama file `$key.'_'.time().'.'.$file->getClientOriginalExtension()`.
   - **[TINGGI] `Tenant\Pelayanan\PengaduanController::store`**: Tanpa permission (`auth` saja).
   - **[SEDANG] `DesaSettingsController::import` (`L176-207`)**: Validasi `mimes:json` tanpa batas ukuran (`max:`) dan dapat menimpa setting sensitif seperti `batas_wilayah_geojson`.
   - **[RENDAH]** `VillageProfileController::updateLogos` & `KontakDesaController` memakai disk default tanpa disk eksplisit; banyak endpoint memakai `$file->getClientOriginalExtension()` bukan `$file->extension()`.
2. **Audit `Excel::import` (`ImportController` & `ImportService`)**:
   - **Permission**: Constructor memakai `auth` + `can:settings.view`. Hanya `excel()` yang cek `penduduk.view` dan `importPajakPbb()` yang cek `pajak_pbb.sync`. `importPenduduk`, `importBantuanSosial`, `importUmkm`, dan seluruh `preview*` **tidak** mengecek permission `*.import`.
   - **Validasi Tipe & Ukuran**: `required|file|mimes:xlsx,xls|max:10240` (10 MB). Laravel `mimes:` memeriksa magic bytes via `finfo`, tetapi belum disertai `mimetypes:` eksplisit untuk `.xlsx`.
   - **Lokasi Simpan**: Diproses langsung dari temp OS (`UploadedFile`), **tidak** ditulis ke disk `public`.
   - **Throttle & Resource**: **Tidak ada throttle** di `routes/tenant/admin.php:72-85`; `ImportController.php:245-246` menyetel `set_time_limit(0)` + `memory_limit=512M` dan `ImportService.php:296` memakai `Excel::toArray()` yang memuat seluruh workbook ke RAM.
   - **Apakah `.xls` Lama Diperlukan?**: **TIDAK**. Seluruh template resmi yang dihasilkan sistem (`ImportController.php:266-280`, `ImportService.php:563-566`) 100% berformat `.xlsx`. Format biner `.xls` (OLE2/BIFF8) memperluas permukaan serangan parser PhpSpreadsheet dan ambiguitas MIME; disarankan membatasi hanya ke `.xlsx` (`mimes:xlsx|mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`).

---

## B.6 Konfigurasi & Infrastruktur

1. **`APP_DEBUG` & Penanganan Error**:
   - `config/app.php:42` default `false`; `.env.example:4` masih menyetel `APP_DEBUG=true` (untuk dev). `bootstrap/app.php:64-79` merender halaman Inertia `Errors/Error` generik untuk kode `401/403/404/419/429/500/503` (JSON murni dibiarkan generik).
2. **CORS (`config/cors.php`)**:
   - `paths`: `['api/*']` (Sanctum sudah dihapus); `supports_credentials => true`; `allowed_methods => ['*']`.
   - Fallback `allowed_origins` (`L22-35`) masih menyertakan `http://localhost:3000/3001/3030`, `http://127.0.0.1:3000`, `http://sistem-desa-cibatu.test` jika `CORS_ALLOWED_ORIGINS` tidak diset di env. `allowed_headers` (`L41`) masih mencantumkan header legacy `X-API-Key`.
3. **CSP & Header Keamanan Nyata (`curl -I` ke container `desa-cibatu-prod` dengan `APP_ENV=production`)**:
   - **Web (`/`, `/login`, `/kebijakan-privasi`)**:
     - Ada: `Content-Security-Policy` (dengan `'nonce-...'`), `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `X-Xss-Protection: 1; mode=block`, `Referrer-Policy: strict-origin-when-cross-origin`.
     - **Kelemahan CSP (`CspNonceMiddleware.php:40-56`)**: Bahkan saat `APP_ENV=production`, CSP tetap menyertakan `'unsafe-inline'`, `'unsafe-eval'`, `script-src-attr 'unsafe-inline'`, seluruh host Vite dev (`http/ws://localhost:5173-5175`, `localhost:9000`), serta CDN luas (`unpkg.com`, `cdn.jsdelivr.net`, `cdn.tailwindcss.com`).
     - **Header hilang / bocor**: Tidak ada `Strict-Transport-Security` (HSTS) maupun `Permissions-Policy`; header `X-Powered-By: PHP/8.4.28` masih terekspos (`expose_php` aktif).
   - **API (`/api/v1/surat-types`)**:
     - Mengembalikan `X-Ratelimit-Limit: 100`, `Vary: Origin`, `X-Powered-By: PHP/8.4.28`, **tanpa** `X-Content-Type-Options: nosniff` / `Referrer-Policy`.
4. **`TRUSTED_PROXIES`**: `bootstrap/app.php:29-34` default aman `127.0.0.1,::1` (`.env.example:110`).
5. **Selisih `.env.example` vs `env()` di Kode**:
   - Variabel penting dipakai kode namun **belum terdokumentasi di `.env.example`**: `BACKUP_ARCHIVE_PASSWORD`, `BSRE_API_URL`, `BSRE_USERNAME`, `BSRE_PASSWORD`, `GEMINI_API_KEY`, `GEMINI_MODEL`, `FRONTEND_URL`, `API_BASE_URL`, `RECAPTCHA_DRIVER`, `PROXY_NONCE_TTL`, `PROXY_SIGNATURE_TOLERANCE`, `RATE_LIMIT_*`, `SESSION_EXPIRE_ON_CLOSE`, `SESSION_HTTP_ONLY`.
   - Variabel di `.env.example` yang tidak dipakai langsung `env()` di `app/`/`config/`: `BCRYPT_ROUNDS`, `BROADCAST_CONNECTION`, `MAIL_ENCRYPTION`, `OPCACHE_ENABLE`, `PHP_CLI_SERVER_WORKERS`, `VITE_APP_NAME`.
6. **User Proses di `Dockerfile.prod`**:
   - Terbukti dari `docker exec ... id; ps aux`: **`uid=0(root) gid=0(root)`** (`frankenphp run ...` berjalan sebagai `root`, tidak ada direktif `USER` non-root di `Dockerfile.prod`).
   - Catatan tambahan: `docker-php-ext-install` memunculkan warning duplikat modul (`opcache`, `bcmath`, `exif`, `gd`, `intl`, `pcntl`, `pdo_mysql`, `sodium`, `zip`) karena sebagian sudah pre-loaded di base image `dunglas/frankenphp:php8.4-alpine`.
7. **Port di `docker-compose*.yml`**:
   - `docker-compose.prod.yml:11-14`: `80`, `443`, `443/udp` (mysql & redis hanya di network internal — baik; catatan: `volumes: - .:/var/www/html` di `L16` menimpa layer image jika dipakai di prod).
   - `docker-compose.dev.yml`: `mysql` (`3306`), `redis` (`6379`), `mailpit` (`1025`, `8025`) terikat semua interface (`0.0.0.0`) + `MYSQL_ALLOW_EMPTY_PASSWORD: 1`; `seaweedfs` (`8333`, `9333`) sudah terikat aman ke `127.0.0.1`.
   - `docker-compose.minio.yml`: `9000` & `9001` terikat `0.0.0.0` dengan `minioadmin/minioadmin` **[TINGGI jika dipakai di server]**.
8. **Isi Backup ZIP (`config/backup.php:17-29`)**:
   - Backup `files`/`full` menyertakan seluruh `base_path()` dan hanya mengecualikan `vendor` & `node_modules` -> **memuat `.env`, `.git`, `storage/logs`, dan `storage/app/private`**. Backup `database` (`--only-db`) tidak memuat berkas tersebut, namun tidak terenkripsi bila `BACKUP_ARCHIVE_PASSWORD` tidak diset.

---

## B.7 Pemindaian Secret (Gitleaks via Docker `--redact` & Riwayat `.env`)

- **Tool**: `ghcr.io/gitleaks/gitleaks:latest` via Docker (`--redact --no-banner --report-format json`), tanpa menginstal apa pun di host. Nilai rahasia tidak pernah dicetak.
- **Riwayat Git `.env` (`git log --all --stat --oneline -- .env .env.*`)**:
  - `sistem-desa-cibatu`: **0 commit** untuk `.env`, `.env.local`, `.env.production`, `.env.staging`. Berkas `.env.testing` pernah di-commit di 4 commit awal (`ccf5c25`, `55ebbd6`, `75379b5`, `a133a12`) — sudah tidak ada di working tree.
  - `cibatu-vibe-ai`: **0 commit** untuk `.env` / `.env.local` (hanya `.env.example`).
- **Hasil Gitleaks**:

| Repo & Cakupan | Jumlah Temuan | Jenis & Lokasi (File / Commit) — Tanpa Nilai Rahasia |
|---|---|---|
| `sistem-desa-cibatu` — **Git History** (233 commit) | **5** | • `generic-api-key`: `config/app.php:135` @ commit `8d4742cf` *(wajib verifikasi & rotasi bila pernah aktif)*<br>• `curl-auth-header`: `docs/API_SECURITY.md:27`, `docs/SECURITY_SUMMARY.md:77`, `docs/API_SECURITY_GUIDE.md:234`, `docs/SECURITY_DOCUMENTATION.md:344` @ commit `8d4742cf` *(contoh header dokumentasi)* |
| `sistem-desa-cibatu` — **Working Tree (`dir`)** | **15** proyek (+16 di `vendor`/`node_modules`) | • `.env` lokal (untracked): `gcp-api-key` (`L24`), `generic-api-key` (`L13,17,18`), `stripe-access-token`-pattern (`L116,135`)<br>• **`storage/logs/laravel.log` (untracked): 8× `generic-api-key`** (`L8130, 8212, 8567, 8637, 8707, 8777, 8895, 8965`) *(wajib rotasi & bersihkan log)*<br>• `docs/SECURITY_DOCUMENTATION.md:344`: `curl-auth-header` |
| `cibatu-vibe-ai` — **Git History** (54 commit) | **2** | • `generic-api-key`: `scripts/test-security.mjs:30` (`f6becbbc`) & `scripts/test-security.mjs:77` (`c8936d6b`) *(dummy key unit test — false positive)* |
| `cibatu-vibe-ai` — **Working Tree (`dir`)** | **9** proyek (+38 di `node_modules`/`.next`) | • `.env` lokal (untracked): `generic-api-key` (`L9,10,23,24`), `stripe-access-token`-pattern (`L15`)<br>• `.env.local` (untracked): `generic-api-key` (`L1,2`)<br>• `scripts/test-security.mjs:42,81`: `generic-api-key` *(dummy key test)* |

---

## B.8 Audit Dependensi (Per 12 Desember 2026)

### 1. Backend Laravel — `composer audit` (14 advisories pada 4 paket)
| Paket | Jumlah | Severity | Rincian Advisory & Versi Perbaikan |
|---|---|---|---|
| `laravel/framework` (`v12.74.0`) | **9** | 9 Medium | `PKSA-t3j2-z489-s8s7` (`<12.77.0` operator injection `whereRelation`/`wherePivot`/`whereNot`), `PKSA-3hwq-8887-7jyg` & `PKSA-wc5q-4dzj-9kcd` & `PKSA-xdzw-wz88-g4fr` (`<12.76.0` `X-Forwarded-Prefix`), `PKSA-5dj2-fd25-jhbd` (`<12.76.0`), `PKSA-h3t8-9js4-fnmt` (`<12.76.0` open redirect backslash), `PKSA-8xww/72qz/9k58` (`<12.75.0` rule `distinct`). Perbaikan: `^12.77.0`. |
| `guzzlehttp/guzzle` (`7.17.0`) | **2** | 2 Low | `PKSA-3vmw-783p-b41f` (`<7.17.4`), `PKSA-qbjw-g7cw-56zd` (`<7.17.1`). Perbaikan: `^7.17.4`. |
| `nesbot/carbon` (`3.15.1`) | **2** | 2 Medium | `PKSA-f7y1-63y2-26n7` & `PKSA-4m8w-st5d-6d84` (`<=3.15.1` quadratic time ReDoS/CPU). |
| `league/commonmark` (`2.10.8`) | **1** | 1 Medium | `PKSA-2bmm-q557-5vc9` (`<=2.10.8` regex DoS). |

### 2. Backend Laravel — `npm audit` & `npm audit --omit=dev` (Identik: 3 vulnerabilities)
| Paket | Severity | Keterangan |
|---|---|---|
| `dompurify` (`<=3.4.18`, transitif via `jspdf`) | **1 High** | `GHSA-qm7q-q8h9-jg8q`, `GHSA-hrxw-jjj6-2g2j` (`SAFE_FOR_TEMPLATES` bypass) — perbaikan non-breaking via `npm audit fix`. |
| `quill` (`=2.0.3`) / `react-quill-new` (`>=3.8.2`) | **2 Low** | `GHSA-v3m3-f69x-jf25` (XSS pada `getSemanticHTML()`). Fungsi tersebut **tidak dipakai** di codebase; perbaikan membutuhkan breaking change. |

### 3. Frontend (`cibatu-vibe-ai`) — `npm audit --omit=dev`
- **0 vulnerabilities** (`prod: 142` paket produksi bersih sepenuhnya).

---

## B.9 Ringkasan Audit Frontend (`cibatu-vibe-ai`)

1. **Security Headers & CSP**: **Tidak ada** `async headers()` di `next.config.mjs:1-46` dan tidak ada `middleware.js/ts`. Tidak ada CSP, HSTS, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, atau `Permissions-Policy` dari aplikasi Next.js.
2. **Source Map Produksi**: `productionBrowserSourceMaps` belum diset eksplisit (mengandalkan default `false`).
3. **`images.remotePatterns` (`next.config.mjs:4-43`)**: Masih menyertakan host dev HTTP (`http://sistem-desa-cibatu.test/**`, `http://localhost:8000/**`) dan wildcard luas `https://*.r2.dev/**`.
4. **Script Pihak Ketiga**: **Hanya Google reCAPTCHA** (v3 di `src/app/layout.jsx:149-154`, v2 via `react-google-recaptcha` di 5 halaman formulir). Asset non-script: tile OSM, ikon Leaflet CDN (`unpkg`/`cdnjs`), fallback Unsplash/transparenttextures.
5. **Data Warga di State / URL / Storage / Log**:
   - **URL / Query String**: **0 temuan PII** (cek status/riwayat/bansos semua POST JSON body).
   - **`localStorage` / `sessionStorage` / Cookie**: 0 PII (`sessionStorage` hanya `{ step, selectedSurat }`).
   - **React State**: PII hanya di memori saat pengisian form; catatan minor: `nik`/`tanggalLahir` tidak di-clear saat submit sukses atau ganti tab (`surat/page.jsx:196-200,606`, `status/page.jsx:100,106`), dan hasil bansos (`bantuan-sosial/page.jsx:239-296`) menampilkan NIK & nomor kartu mentah sesuai respons backend.
   - **Logging**: 0 `console.log`; `redactNik()` aktif di `api.js` & proxy route; catatan: `console.error(err)` mentah di `testimoni/page.jsx:102`, `page.jsx:92`, `ChatAssistant.jsx:66`.
6. **Temuan Tambahan Kritis/Tinggi di Frontend**:
   - **[TINGGI] `cibatu-vibe-ai/Dockerfile:40`**: `COPY --from=builder --chown=nextjs:nodejs /app/.env ./.env` menanamkan `.env` ke image Docker.
   - **[TINGGI] `src/app/info/berita/[slug]/page.jsx:125-127`**: `dangerouslySetInnerHTML={{ __html: berita.konten }}` tanpa `DOMPurify` + tanpa CSP.
   - **[TINGGI] `src/app/api/clear-cache/route.js:4-12`**: `POST /api/clear-cache` terbuka publik tanpa autentikasi/secret/guard env (cache-busting DoS).
   - **[SEDANG]** `src/app/layout.jsx:127,133-139` (`<style dangerouslySetInnerHTML>` menyisipkan `primaryColor` mentah tanpa validasi hex); `VillageMap.jsx:49-55` (HTML popup tanpa escape); `berita/[slug]/page.jsx:140` & `Footer.jsx:63-83` (link dinamis tanpa validasi skema `http/https`); `bantuan-sosial/page.jsx:38-47` memakai `fetch` langsung melewati interceptor reCAPTCHA v3; dead dependency `@google/generative-ai`.

---

## B.10 Backlog Terprioritas & Prasyarat Sebelum Menambah 2FA

> **Aturan Gerbang 2FA**: Jangan menambahkan fitur 2FA (`pragmarx/google2fa-laravel`) sebelum seluruh item bertanda **`[WAJIB SEBELUM 2FA]`** selesai — karena 2FA tidak berguna jika masih ada bypass otorisasi/privilege escalation, RCE/upload bebas, Stored XSS yang mencuri sesi admin pasca-2FA, atau kebocoran `.env`/session.

| Urutan | Prioritas | Item Perbaikan | Usaha | Prasyarat 2FA |
|---|---|---|---|---|
| **1** | **KRITIS** | Kunci otorisasi semua route kependudukan & operasional yang masih `auth`-only (`BukuAdministrasiController`, 4 AJAX `MutasiController`, `BantuanSosialController`, `CheckDomisiliController`, `PengaduanController`, `NotificationController`, `MutasiBankController`, `Aset*Controller`, `BukuEkspedisiController`, `/clear-cache`) + pisahkan `TteController::sign`, `TrashPendudukController`, `ExportController`, `ImportController` dari permission `*.view`. | **L** | **[WAJIB SEBELUM 2FA]** |
| **2** | **KRITIS** | Perbaiki unrestricted upload di `DesaSettingsController::update/updateSetting/import` (validasi ketat `image`/`mimes`/`mimetypes`/`max`, disk eksplisit, nama UUID) & hapus `DesaSettingsController::reset` yang memanggil `migrate:refresh`. | **S** | **[WAJIB SEBELUM 2FA]** |
| **3** | **KRITIS** | Perbaiki `config/backup.php` (`S1`: kecualikan `.env*`, `.git`, `storage/logs`, `storage/app/private`, atau wajibkan `--only-db` + `BACKUP_ARCHIVE_PASSWORD`) dan hapus `COPY ... .env` di `cibatu-vibe-ai/Dockerfile:40`. | **S** | **[WAJIB SEBELUM 2FA]** |
| **4** | **TINGGI** | Cegah Privilege Escalation di `SettingsController` (larang non-Super Admin menetapkan/mengubah role atau akun `Super Admin`) & perbaiki `Api/PengaduanController::submit` agar memakai `$validator->validated()` (bukan `$request->all()`). | **S** | **[WAJIB SEBELUM 2FA]** |
| **5** | **TINGGI** | Tutup Stored XSS Berita (`4.3`) di kedua repo: pasang sanitasi HTML backend (HTMLPurifier / whitelist tag ketat) + `DOMPurify` di `Berita/Show.jsx`, `Berita/Index.jsx`, dan `cibatu-vibe-ai/src/app/info/berita/[slug]/page.jsx`; ganti 37 `Swal.fire({ html: })` dengan `text:` atau escaping; validasi hex `primaryColor` di `cibatu-vibe-ai/src/app/layout.jsx`. | **M** | **[WAJIB SEBELUM 2FA]** |
| **6** | **TINGGI** | Tutup SSRF & local file read di `DesaInfoApiController::getGeoJson()` (blokir `..`, wajibkan baca hanya dari disk `public`/S3 allowlisted domain, blokir IP privat/loopback/metadata) + hapus `withoutVerifying()` di `SyncPbbMapagbumiJob`. | **S** | **[WAJIB SEBELUM 2FA]** |
| **7** | **TINGGI** | Amankan `cibatu-vibe-ai`: tambah `headers()` (CSP, HSTS, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`), kunci `POST /api/clear-cache` (hapus di prod / wajib token rahasia), bersihkan `remotePatterns` dev HTTP, dan pastikan branch `fix/proxy-redesign` di-merge ke `main`. | **M** | **[WAJIB SEBELUM 2FA]** |
| **8** | **TINGGI** | Hardening autentikasi & sesi (`2.2`, B.2): kustomisasi `Password::defaults()` (min 12 karakter, mixedCase, numbers, symbols, uncompromised), tambah rate limit login per-IP + lockout progresif, seragamkan pesan reset password anti-enumerasi, invalidasi sesi lain saat ganti/reset password, dan tambah *absolute session timeout*. | **M** | **[WAJIB SEBELUM 2FA]** |
| **9** | **TINGGI** | Rotasi rahasia yang pernah muncul di `storage/logs/laravel.log` & commit `8d4742cf` (`config/app.php`), hapus/truncation `storage/logs/laravel.log`, dan hapus/amankan `docker-compose.minio.yml` (`8.3`). | **S** | **[WAJIB SEBELUM 2FA]** |
| **10** | **SEDANG** | Perketat impor Excel (`S7`): tambah `throttle:10,1` di `/import/*`, hentikan format `.xls` (hanya `.xlsx` + `mimetypes:`), dan ganti `Excel::toArray` ke chunked reader; tambah `->scopeBindings()` di route penerima bansos; selaraskan `bantuan-sosial/page.jsx` frontend agar lewat interceptor `api.js` (reCAPTCHA v3). | **M** | Disarankan sebelum 2FA |
| **11** | **SEDANG** | Hardening CSP & Docker produksi (`8.2`, B.6): pisahkan CSP dev vs produksi (hapus `localhost:*`, `'unsafe-eval'`, CDN tak perlu saat `production`), tambah HSTS & `Permissions-Policy`, matikan `expose_php=Off`, terapkan header keamanan ke grup `api`, jalankan container FrankenPHP sebagai non-root `USER`, dan perbarui patch rutin Composer (14 advisory) + `npm audit fix` Laravel (`dompurify`). | **M** | Boleh paralel / pasca-2FA |
| **12** | **SEDANG** | Privasi UU PDP (`6.1`, `6.3`, `10.2`): hapus/masking NIK & NKK dari `activity_log` (`LogsActivity`), rancang enkripsi kolom NIK/NKK + blind index HMAC untuk pencarian, konfigurasi backup offsite terenkripsi ke S3/R2, dan tambahkan staging DB untuk `restoreViaPdo` (`10.1`). | **L** | Pasca-2FA (roadmap privasi) |
| **13** | **RENDAH** | Lengkapi ekspor audit log (`9.2`), lengkapi dokumentasi `.env.example`, perbaiki import `KartuKeluargaPolicy` di `AuthServiceProvider.php:22`, gunakan `$file->extension()`, bersihkan dead dependency (`@google/generative-ai`, redundansi QR, `breeze`/`dom-crawler` ke `require-dev`), dan **aktifkan 2FA (`2.3`)** bagi Super Admin & Admin Desa setelah item #1–#9 tuntas. | **M** | **Tahap Aktivasi 2FA** |
