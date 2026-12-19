#!/usr/bin/env bash
set -euo pipefail

# Verifikasi build & boot image produksi Dockerfile.prod TANPA override
# konfigurasi FrankenPHP/Caddy, command, maupun entrypoint.
# - Tidak membaca, membuat, atau menulis berkas .env.
# - Menggunakan APP_KEY acak sementara dan SQLite sementara di dalam container.
# - Selalu membersihkan container dan image sementara saat skrip selesai.

TIMESTAMP="$(date +%Y%m%d%H%M%S)"
IMAGE_TAG="desa-cibatu-verify:${TIMESTAMP}-$$"
CONTAINER_NAME="desa-cibatu-verify-${TIMESTAMP}-$$"
HOST_PORT="${VERIFY_HOST_PORT:-18080}"
DOCKERFILE="${VERIFY_DOCKERFILE:-Dockerfile.prod}"
WAIT_SECONDS="${VERIFY_WAIT_SECONDS:-45}"
KEEP_IMAGE="${VERIFY_KEEP_IMAGE:-false}"

cleanup() {
    local exit_code=$?
    set +e
    echo "[cleanup] Menghentikan dan menghapus container sementara: ${CONTAINER_NAME}"
    docker rm -f "${CONTAINER_NAME}" >/dev/null 2>&1 || true
    if [[ "${KEEP_IMAGE}" != "true" ]]; then
        echo "[cleanup] Menghapus image sementara: ${IMAGE_TAG}"
        docker rmi -f "${IMAGE_TAG}" >/dev/null 2>&1 || true
    fi
    exit "${exit_code}"
}
trap cleanup EXIT INT TERM

if ! command -v docker >/dev/null 2>&1; then
    echo "[ERROR] Perintah 'docker' tidak ditemukan di host ini." >&2
    exit 1
fi

if [[ ! -f "${DOCKERFILE}" ]]; then
    echo "[ERROR] Berkas '${DOCKERFILE}' tidak ditemukan di $(pwd)." >&2
    exit 1
fi

generate_app_key() {
    if command -v openssl >/dev/null 2>&1; then
        printf 'base64:%s' "$(openssl rand -base64 32 | tr -d '\r\n')"
    elif command -v python3 >/dev/null 2>&1; then
        python3 -c 'import base64, os; print("base64:" + base64.b64encode(os.urandom(32)).decode(), end="")'
    else
        echo "[ERROR] Tidak ada openssl atau python3 untuk membuat APP_KEY acak." >&2
        exit 1
    fi
}

http_code() {
    local url="$1"
    if command -v curl >/dev/null 2>&1; then
        curl -sS -o /dev/null -w '%{http_code}' --max-time 5 "${url}" || echo "000"
    else
        docker exec "${CONTAINER_NAME}" php -r '
            $ctx = stream_context_create(["http" => ["timeout" => 5, "ignore_errors" => true]]);
            $body = @file_get_contents($argv[1], false, $ctx);
            $code = "000";
            if (isset($http_response_header[0]) && preg_match("/\\s(\\d{3})\\s/", $http_response_header[0], $m)) {
                $code = $m[1];
            }
            echo $code;
        ' "${url}" 2>/dev/null || echo "000"
    fi
}

TEMP_APP_KEY="$(generate_app_key)"
echo "[1/5] Membangun image produksi dari ${DOCKERFILE} -> ${IMAGE_TAG}"
docker build --no-cache=false -f "${DOCKERFILE}" -t "${IMAGE_TAG}" .

echo "[2/5] Menjalankan container sementara tanpa override FrankenPHP/Caddy/command/entrypoint"
docker run -d \
    --name "${CONTAINER_NAME}" \
    -p "127.0.0.1:${HOST_PORT}:80" \
    -e "SERVER_NAME=:80" \
    -e "APP_ENV=production" \
    -e "APP_DEBUG=false" \
    -e "APP_URL=http://127.0.0.1:${HOST_PORT}" \
    -e "APP_KEY=${TEMP_APP_KEY}" \
    -e "DB_CONNECTION=sqlite" \
    -e "DB_DATABASE=/tmp/verify.sqlite" \
    -e "SESSION_DRIVER=array" \
    -e "CACHE_STORE=array" \
    -e "QUEUE_CONNECTION=sync" \
    -e "LOG_CHANNEL=stderr" \
    -e "MAIL_MAILER=array" \
    "${IMAGE_TAG}" >/dev/null
unset TEMP_APP_KEY

echo "[3/5] Menunggu endpoint /up siap (maks ${WAIT_SECONDS} detik)..."
BASE_URL="http://127.0.0.1:${HOST_PORT}"
UP_URL="${BASE_URL}/up"
LOGIN_URL="${BASE_URL}/login"
if ! command -v curl >/dev/null 2>&1; then
    UP_URL="http://127.0.0.1:80/up"
    LOGIN_URL="http://127.0.0.1:80/login"
fi

UP_STATUS="000"
for ((i = 1; i <= WAIT_SECONDS; i++)); do
    if ! docker ps --format '{{.Names}}' | grep -qx "${CONTAINER_NAME}"; then
        echo "[ERROR] Container berhenti sebelum siap. Log container:" >&2
        docker logs "${CONTAINER_NAME}" >&2 || true
        exit 1
    fi
    UP_STATUS="$(http_code "${UP_URL}")"
    if [[ "${UP_STATUS}" == "200" ]]; then
        break
    fi
    sleep 1
done

echo "[4/5] Menyiapkan SQLite sementara di dalam container agar /login dapat memuat shared props..."
if docker exec "${CONTAINER_NAME}" php -m | grep -qi '^pdo_sqlite$'; then
    docker exec "${CONTAINER_NAME}" sh -c \
        'touch /tmp/verify.sqlite && chown www-data:www-data /tmp/verify.sqlite && chmod 664 /tmp/verify.sqlite && php artisan migrate --force --no-interaction'
else
    echo "[ERROR] Ekstensi pdo_sqlite tidak tersedia di dalam image; tidak bisa membuat DB SQLite sementara." >&2
    exit 1
fi

echo "[5/5] Memeriksa kode status HTTP /up dan /login..."
UP_STATUS="$(http_code "${UP_URL}")"
LOGIN_STATUS="$(http_code "${LOGIN_URL}")"

echo "----------------------------------------"
echo "Image      : ${IMAGE_TAG}"
echo "GET /up    : HTTP ${UP_STATUS}"
echo "GET /login : HTTP ${LOGIN_STATUS}"
echo "----------------------------------------"

if [[ "${UP_STATUS}" != "200" || "${LOGIN_STATUS}" != "200" ]]; then
    echo "[FAIL] Verifikasi gagal. Cuplikan log container terakhir:" >&2
    docker logs --tail 50 "${CONTAINER_NAME}" >&2 || true
    exit 1
fi

echo "[PASS] Image produksi boot tanpa override FrankenPHP (/up=200, /login=200)."
