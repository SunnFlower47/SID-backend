<?php

require __DIR__.'/../vendor/autoload.php';

use Aws\S3\S3Client;

$endpoint = getenv('AWS_ENDPOINT') ?: 'http://127.0.0.1:8333';
$key = getenv('AWS_ACCESS_KEY_ID') ?: 'seaweed_dev_key';
$secret = getenv('AWS_SECRET_ACCESS_KEY') ?: 'seaweed_dev_secret_change_me';
$bucket = getenv('AWS_BUCKET') ?: 'desa-cibatu-public';
$region = getenv('AWS_DEFAULT_REGION') ?: 'us-east-1';

echo "Menghubungi SeaweedFS S3 pada {$endpoint}...\n";

$s3 = new S3Client([
    'version' => 'latest',
    'region' => $region,
    'endpoint' => $endpoint,
    'use_path_style_endpoint' => true,
    'credentials' => [
        'key' => $key,
        'secret' => $secret,
    ],
]);

try {
    if ($s3->doesBucketExist($bucket)) {
        echo "✓ Bucket '{$bucket}' sudah ada.\n";
    } else {
        echo "Membuat bucket '{$bucket}'...\n";
        $s3->createBucket(['Bucket' => $bucket]);
        echo "✓ Bucket '{$bucket}' berhasil dibuat.\n";
    }
} catch (Throwable $e) {
    echo '✗ Gagal menginisialisasi bucket: '.$e->getMessage()."\n";
    exit(1);
}
