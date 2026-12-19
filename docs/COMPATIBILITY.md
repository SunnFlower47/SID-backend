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
| `2.5.x` (saat ini: `2.5.0`) | `2.0.x` (saat ini: `2.0.4`) | `CIBATU-PROXY-V2` | **Kompatibel (Direkomendasikan)** | Autentikasi dua faktor TOTP (`RFC 6238`), step-up dua tingkat, CLI `user:reset-2fa`, dan penutupan bypass panel admin. Tidak mengubah kontrak proxy/API publik. |
| `2.4.x` (`2.4.0` – `2.4.1`) | `2.0.x` (saat ini: `2.0.4`) | `CIBATU-PROXY-V2` | **Kompatibel** | Patch 32 advisory Symfony (`7.4.27`, `composer audit` = 0) di atas hardening autentikasi pra-2FA & `SURAT_VERIFIKASI_URL` (`2.4.0`). |
| `2.3.x` (`2.3.0` – `2.3.1`) | `2.0.x` (saat ini: `2.0.4`) | `CIBATU-PROXY-V2` | **Kompatibel** | Patch advisory Composer (`composer audit` = 0), hardening XSS/SSRF/CSP/TLS, dan penjelasan kasus ke-21 korpus XSS. |
| `2.2.x` (`2.2.0` – `2.2.1`) | `2.0.x` (`2.0.1` – `2.0.2`) | `CIBATU-PROXY-V2` | **Kompatibel** | Hardening otorisasi/RBAC menyeluruh, role `Kepala Desa`, eksklusi backup terenkripsi, header Gemini API, dan cleanup MinIO. |
| `2.1.x` (`2.1.0`) | `2.0.x` (`2.0.1`) | `CIBATU-PROXY-V2` | **Kompatibel** | Baseline manajemen versi SemVer, tampilan versi khusus footer admin, dan seluruh hardening fase 1–2. |
| `2.0.x` (`2.0.0` – `2.0.3`) | `2.0.x` (`2.0.0` – `2.0.1`) | `CIBATU-PROXY-V2` | **Kompatibel** | Seluruh seri `2.x` berbagi kontrak `CIBATU-PROXY-V2` dan endpoint `POST /api/v1/surat-pengajuan/status`. |
| `1.14.x` – `1.16.x` | `1.0.x` – `1.2.x` | Legacy Proxy | **Tidak Didukung / Tidak Kompatibel dengan `2.x`** | Jangan mencampur backend `2.x` dengan frontend `1.x` (atau sebaliknya); permintaan proxy akan ditolak `401`/`403`. |

---

## 3. Aturan Pembaruan Matriks

1. Setiap perubahan pada kontrak `CIBATU-PROXY-V2`, endpoint API publik `/api/v1/*`, atau variabel lingkungan wajib proxy **harus** diterapkan pada kedua repositori di branch bernama sama.
2. Perbarui tabel di `docs/COMPATIBILITY.md` pada kedua repositori pada commit yang sama atau commit `chore(release): vX.Y.Z`.
3. Jika perubahan bersifat *breaking*, naikkan versi **MAJOR** pada kedua repositori dan tambahkan baris baru pada matriks di atas.
