#!/usr/bin/env bash
set -e

echo "[1/4] Memeriksa file konfigurasi SeaweedFS S3..."
if [ ! -f "docker/seaweedfs/s3.json" ]; then
    echo "Menginisialisasi docker/seaweedfs/s3.json dari template..."
    cp "docker/seaweedfs/s3.json.template" "docker/seaweedfs/s3.json"
fi

echo "[2/4] Memastikan kontainer SeaweedFS berjalan..."
docker compose -f docker-compose.dev.yml up seaweedfs -d

echo "[3/4] Menunggu SeaweedFS siap dan berstatus healthy..."
until [ "$(docker inspect --format='{{.State.Health.Status}}' sistem-desa-cibatu-seaweedfs-1 2>/dev/null)" = "healthy" ]; do
    sleep 2
done
echo "Kontainer SeaweedFS sehat (healthy)."

echo "[4/4] Memastikan bucket desa-cibatu-public tersedia..."
printf "s3.bucket.create -name desa-cibatu-public\n" | docker exec -i sistem-desa-cibatu-seaweedfs-1 weed shell >/dev/null 2>&1 || true
php scripts/init-seaweedfs-bucket.php

echo "Selesai! SeaweedFS S3 backend lokal siap digunakan pada http://127.0.0.1:8333"
