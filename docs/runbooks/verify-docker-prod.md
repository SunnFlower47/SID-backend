# Panduan Verifikasi Image Produksi Docker (`verify-docker-prod.sh`)

Skrip [verify-docker-prod.sh](../../scripts/verify-docker-prod.sh) memverifikasi bahwa `Dockerfile.prod` dapat dibangun dan menjalankan FrankenPHP **tanpa** override `FRANKENPHP_CONFIG`, Caddyfile, `command`, maupun `entrypoint`, menggunakan:

- `APP_KEY` acak sementara di memori (tidak dicetak, tidak membaca/menulis `.env`),
- `SERVER_NAME=:80`,
- database SQLite sementara (`/tmp/verify.sqlite`) di dalam container,
- pemeriksaan HTTP `200` pada `/up` dan `/login`,
- pembersihan otomatis container dan image sementara saat selesai.

## Menjalankan di VM Docker (`192.168.1.74`) Menggunakan `git archive`

Karena host pengembangan Windows tidak memiliki Docker, bawa source code bersih dari branch `feat/two-factor` (tanpa `.env`, `vendor`, atau `node_modules`) ke VM menggunakan `git archive`:

### 1. Dari host Windows (PowerShell)
```powershell
git archive --format=tar.gz -o "$env:TEMP\cibatu-verify.tar.gz" HEAD
scp "$env:TEMP\cibatu-verify.tar.gz" USER_VM@192.168.1.74:/tmp/
Remove-Item "$env:TEMP\cibatu-verify.tar.gz"
```

### 2. Di VM Docker (bash)
```bash
set -euo pipefail
WORKDIR="$(mktemp -d /tmp/cibatu-verify-XXXXXX)"
trap 'rm -rf "$WORKDIR"' EXIT

tar -xzf /tmp/cibatu-verify.tar.gz -C "$WORKDIR"
rm -f /tmp/cibatu-verify.tar.gz

cd "$WORKDIR"
chmod +x scripts/verify-docker-prod.sh
bash scripts/verify-docker-prod.sh
```

### 3. Output yang diharapkan
```text
----------------------------------------
Image      : desa-cibatu-verify:...
GET /up    : HTTP 200
GET /login : HTTP 200
----------------------------------------
[PASS] Image produksi boot tanpa override FrankenPHP (/up=200, /login=200).
```

> Catatan: Jika port lokal `18080` sedang dipakai di VM, jalankan dengan `VERIFY_HOST_PORT=18081 bash scripts/verify-docker-prod.sh`. Jika perlu mempertahankan image untuk inspeksi lanjutan, gunakan `VERIFY_KEEP_IMAGE=true`.
