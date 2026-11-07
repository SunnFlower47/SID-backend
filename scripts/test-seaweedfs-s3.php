<?php

require __DIR__.'/../vendor/autoload.php';

use Aws\S3\S3Client;

$s3 = new S3Client([
    'version' => 'latest',
    'region' => 'us-east-1',
    'endpoint' => 'http://127.0.0.1:8333',
    'use_path_style_endpoint' => true,
    'credentials' => [
        'key' => 'seaweed_dev_key',
        'secret' => 'seaweed_dev_secret_change_me',
    ],
]);

$key = 'test-public/sample.txt';
$content = 'Hello from SeaweedFS S3 Local for Desa Cibatu!';

echo "1. Uploading file using laravel-app credentials...\n";
$s3->putObject([
    'Bucket' => 'desa-cibatu-public',
    'Key' => $key,
    'Body' => $content,
    'ContentType' => 'text/plain',
]);
echo "✓ Uploaded successfully.\n";

echo "2. Reading object back...\n";
$result = $s3->getObject([
    'Bucket' => 'desa-cibatu-public',
    'Key' => $key,
]);
$readBody = (string) $result['Body'];
if ($readBody === $content) {
    echo "✓ Content verified: '{$readBody}'\n";
} else {
    echo "✗ Content mismatch!\n";
    exit(1);
}

echo "3. Anonymous HTTP GET verification...\n";
$anonUrl = "http://127.0.0.1:8333/desa-cibatu-public/{$key}";
$anonContent = @file_get_contents($anonUrl);
if ($anonContent === $content) {
    echo "✓ Anonymous public read verified successfully from: {$anonUrl}\n";
} else {
    echo "✗ Anonymous read failed or content mismatch.\n";
    exit(1);
}

echo "All SeaweedFS S3 tests passed successfully!\n";
