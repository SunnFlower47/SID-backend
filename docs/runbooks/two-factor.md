# Runbook Operasional 2FA (TOTP) Panel Admin Desa Cibatu

Dokumen ini adalah panduan operasional wajib bagi pengelola server dan perangkat Desa Cibatu saat mengaktifkan dan memelihara autentikasi dua faktor (`TOTP RFC 6238`) pada panel admin (`v2.5.0+`).

---

## 1. Kebijakan Operasional Wajib (Keputusan Final #10)

1. **Minimal dua (2) akun `Super Admin`** yang aktif dan dipegang oleh **dua orang berbeda** di pemerintahan desa (mencegah titik kegagalan tunggal / terkunci total).
2. **Kode pemulihan (recovery code) dicetak atau dicatat di kertas**, dimasukkan ke amplop tersegel, dan disimpan di brankas fisik / lokasi aman kantor desa. Dilarang menyimpan recovery code di grup WhatsApp, email, atau cloud publik.
3. **Satu ponsel / perangkat autentikator per akun** — setiap operator atau perangkat desa wajib menggunakan akun pribadi masing-masing sesuai peran RBAC. Dilarang berbagi satu akun untuk banyak orang.
4. **Sinkronisasi waktu server (NTP)**: Pastikan host VM/container selalu sinkron NTP (`chrony` atau `systemd-timesyncd`). Selisih jam > ±30 detik dapat menyebabkan kode TOTP ditolak.

---

## 2. Rollout Bertahap

1. Default awal: `TWO_FACTOR_ENFORCED=false` (fitur 2FA aktif dan dapat diaktifkan sukarela dari menu **Pengaturan -> Profil -> Kelola 2FA**).
2. Pastikan minimal **2 akun Super Admin** sudah mengaktifkan 2FA dan mencetak recovery code masing-masing.
3. Setelah siap, ubah di `.env` produksi:
   ```env
   TWO_FACTOR_ENFORCED=true
   TWO_FACTOR_GRACE_DAYS=7
   ```
   lalu jalankan:
   ```bash
   php artisan config:clear
   php artisan optimize
   ```
4. Seluruh pengguna panel (termasuk `Kepala Desa` & `Viewer`) akan diarahkan ke `/two-factor/setup` saat login berikutnya dengan masa tenggang 7 hari. Setelah tenggang berakhir, pengguna wajib menyelesaikan aktivasi 2FA sebelum dapat mengakses panel.

---

## 3. Pencadangan & Rotasi `APP_KEY`

Kolom `users.two_factor_secret` dienkripsi memakai `APP_KEY` (AES-256-CBC + HMAC-SHA256). Jika `APP_KEY` hilang tanpa cadangan, seluruh secret 2FA **tidak dapat didekripsi**.

- **Pencadangan**: Simpan salinan `APP_KEY` produksi di password manager / vault terpisah di luar server sebelum mengaktifkan 2FA. Jangan pernah menaruh `.env` di git atau di dalam arsip backup (`config/backup.php` sudah mengecualikan `.env*`).
- **Rotasi bertahap tanpa mengunci pengguna (`APP_PREVIOUS_KEYS`)**:
  Dukungan `APP_PREVIOUS_KEYS` di Laravel `v12.77.0` telah dibuktikan melalui automated test (`TwoFactorSchemaAndEncryptionTest::test_app_previous_keys_decrypts_two_factor_secret_after_key_rotation`).
  1. Pindahkan `APP_KEY` lama ke `APP_PREVIOUS_KEYS=<APP_KEY_LAMA>` di `.env`.
  2. Pasang kunci baru di `APP_KEY=<APP_KEY_BARU>`.
  3. Jalankan `php artisan config:clear` dan verifikasi login 2FA tetap berjalan.
  4. Lakukan re-enkripsi ulang setiap baris `users.two_factor_secret` agar tersimpan dengan `APP_KEY` baru.
  5. Hapus `APP_PREVIOUS_KEYS` hanya setelah seluruh akun berhasil diverifikasi dengan kunci baru.

---

## 4. Pemulihan Darurat (Tanpa Kill-Switch `TWO_FACTOR_ENABLED`)

Sesuai Keputusan Final #5, **tidak ada** variabel env kill-switch untuk mematikan 2FA secara global.

### Kasus A: Satu pengguna kehilangan ponsel
- `Super Admin` lain membuka **Pengaturan -> Manajemen Pengguna**, mengklik ikon **Reset 2FA** pada akun pengguna tersebut (mewajibkan step-up tingkat 2: **password + TOTP segar**).
- Seluruh sesi aktif pengguna tersebut otomatis dicabut dan tercatat di audit log (`rbac` dan `auth`).

### Kasus B: Satu-satunya Super Admin kehilangan ponsel & recovery code
1. Masuk ke SSH server / VM produksi.
2. Jalankan perintah interaktif:
   ```bash
   php artisan user:reset-2fa email-super-admin@desa.id
   ```
   *(Perintah ini menolak berjalan dengan `--no-interaction`, menampilkan detail akun, meminta konfirmasi eksplisit, menghapus seluruh state 2FA, mencabut seluruh sesi DB, dan mencatat event `two_factor_reset_cli` di `activity('rbac')`.)*
3. Login kembali menggunakan kata sandi, segera aktifkan 2FA baru, dan cetak 8 recovery code baru.
4. Segera buat akun Super Admin cadangan kedua pada orang berbeda.

### Kasus C: Rollback Rilis Darurat
Jika ditemukan kendala produksi kritis pada `v2.5.0`:
1. Kembalikan kode ke tag rilis sebelumnya (`v2.4.1`).
2. Jalankan `php artisan optimize:clear` dan rebuild aset frontend / image Docker.
3. Kolom DB `two_factor_*` bersifat `nullable` sehingga aman dibiarkan selama investigasi (atau rollback migrasi dengan `php artisan migrate:rollback --step=1` bila tidak dilanjutkan).
