# Matriks Kompatibilitas Lintas Repositori

Dokumen ini mencatat pasangan versi yang kompatibel antara **Backend Laravel (`sistem-desa-cibatu`)** dan **Frontend Portal Warga Next.js (`cibatu-vibe-ai`)**, serta versi **protokol proxy** yang dilacak terpisah dari versi aplikasi.

---

## 1. Versi Protokol Proxy

Versi protokol proxy (`PROTOCOL_VERSION`) tidak mengikuti nomor versi aplikasi dan hanya naik jika kontrak kriptografi/canonical string berubah.

| Protokol | Status | Spesifikasi & Ringkasan |
| :--- | :--- | :--- |
| `CIBATU-PROXY-V2` | **Aktif (Wajib)** | Handshake HMAC-SHA256 kanonis (`X-Proxy-Key-Id`, `X-Proxy-Timestamp`, `X-Proxy-Nonce`, `X-Proxy-Signature`, `X-Proxy-Body-Hash`), canonical multipart digest (`multipart/form-data`), allowlist rute, dan `POST` untuk cek status surat. Lihat [docs/proxy-signature.md](proxy-signature.md). |
| Legacy Proxy (`PROXY_KEY` statis / `X-Proxy-App-Id`) | **Dihapus (Tidak Kompatibel)** | Dinonaktifkan permanen sejak `v2.0.0` di kedua repositori. |

---

## 2. Matriks Kompatibilitas Aplikasi

| Backend (`sistem-desa-cibatu`) | Frontend (`cibatu-vibe-ai`) | Protokol Proxy | Status | Catatan |
| :--- | :--- | :--- | :--- | :--- |
| `2.1.x` (saat ini: `2.1.0`) | `2.0.x` (saat ini: `2.0.1`) | `CIBATU-PROXY-V2` | **Kompatibel (Direkomendasikan)** | Baseline manajemen versi SemVer, seluruh hardening keamanan fase 1–2, pemisahan storage S3/private, upgrade dependensi Composer, dan verifikasi keamanan. |
| `2.0.x` (`2.0.0` – `2.0.3`) | `2.0.x` (`2.0.0` – `2.0.1`) | `CIBATU-PROXY-V2` | **Kompatibel** | Seluruh seri `2.x` berbagi kontrak `CIBATU-PROXY-V2` dan endpoint `POST /api/v1/surat-pengajuan/status`. |
| `1.14.x` – `1.16.x` | `1.0.x` – `1.2.x` | Legacy Proxy | **Tidak Didukung / Tidak Kompatibel dengan `2.x`** | Jangan mencampur backend `2.x` dengan frontend `1.x` (atau sebaliknya); permintaan proxy akan ditolak `401`/`403`. |

---

## 3. Aturan Pembaruan Matriks

1. Setiap perubahan pada kontrak `CIBATU-PROXY-V2`, endpoint API publik `/api/v1/*`, atau variabel lingkungan wajib proxy **harus** diterapkan pada kedua repositori di branch bernama sama.
2. Perbarui tabel di `docs/COMPATIBILITY.md` pada kedua repositori pada commit yang sama atau commit `chore(release): vX.Y.Z`.
3. Jika perubahan bersifat *breaking*, naikkan versi **MAJOR** pada kedua repositori dan tambahkan baris baru pada matriks di atas.
