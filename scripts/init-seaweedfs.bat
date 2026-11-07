@echo off
setlocal enabledelayedexpansion

echo [1/4] Memeriksa file konfigurasi SeaweedFS S3...
if not exist "docker\seaweedfs\s3.json" (
    echo Menginisialisasi docker\seaweedfs\s3.json dari template...
    copy "docker\seaweedfs\s3.json.template" "docker\seaweedfs\s3.json" >nul
)

echo [2/4] Memastikan kontainer SeaweedFS berjalan...
docker compose -f docker-compose.dev.yml up seaweedfs -d

echo [3/4] Menunggu SeaweedFS siap dan berstatus healthy...
:wait_loop
for /f "tokens=*" %%i in ('docker inspect --format="{{.State.Health.Status}}" sistem-desa-cibatu-seaweedfs-1 2^>nul') do set STATUS=%%i
if not "%STATUS%"=="healthy" (
    timeout /t 2 /nobreak >nul
    goto wait_loop
)
echo Kontainer SeaweedFS sehat (healthy).

echo [4/4] Memastikan bucket desa-cibatu-public tersedia...
echo s3.bucket.create -name desa-cibatu-public | docker exec -i sistem-desa-cibatu-seaweedfs-1 weed shell >nul 2>&1
php scripts\init-seaweedfs-bucket.php

echo Selesai! SeaweedFS S3 backend lokal siap digunakan pada http://127.0.0.1:8333
