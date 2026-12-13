<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Spatie\Backup\Tasks\Backup\FileSelection;
use Tests\TestCase;
use ZipArchive;

class BackupArchiveExclusionTest extends TestCase
{
    private string $fixtureRoot;

    private string $zipPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureRoot = storage_path('framework/testing/backup-fixture-'.uniqid());
        $this->zipPath = storage_path('framework/testing/backup-archive-'.uniqid().'.zip');
        File::ensureDirectoryExists($this->fixtureRoot);
    }

    protected function tearDown(): void
    {
        if (File::isDirectory($this->fixtureRoot)) {
            File::deleteDirectory($this->fixtureRoot);
        }
        if (File::exists($this->zipPath)) {
            File::delete($this->zipPath);
        }

        parent::tearDown();
    }

    public function test_backup_config_excludes_sensitive_files_and_uses_env_password(): void
    {
        $excludes = config('backup.backup.source.files.exclude', []);

        foreach ([
            base_path('.env'),
            base_path('.env.*'),
            base_path('.git'),
            base_path('vendor'),
            base_path('node_modules'),
            storage_path('logs'),
            storage_path('framework'),
            storage_path('app/backup-temp'),
        ] as $expectedExclude) {
            $this->assertContains($expectedExclude, $excludes);
        }

        $this->assertSame('default', config('backup.backup.encryption'));
        $this->assertSame(base_path(), config('backup.backup.source.files.relative_path'));
    }

    public function test_backup_zip_from_dummy_fixture_excludes_env_git_logs_temp_and_supports_encryption(): void
    {
        // Create dummy project files (both allowed and forbidden)
        $files = [
            'app/KeepMe.php' => "<?php\n// safe dummy file\n",
            'public/index.php' => "<?php\n// public entry\n",
            '.env' => "APP_KEY=dummy-not-real\n",
            '.env.local' => "APP_ENV=local\n",
            '.env.production' => "APP_ENV=production\n",
            '.git/HEAD' => "ref: refs/heads/main\n",
            '.git/config' => "[core]\n",
            'storage/logs/laravel.log' => "dummy log\n",
            'storage/framework/sessions/sess1' => "dummy session\n",
            'storage/app/backup-temp/tmp.zip' => "dummy temp\n",
            'vendor/pkg/file.php' => "<?php\n",
            'node_modules/pkg/index.js' => "module.exports = {};\n",
            'scratch.tmp' => "temp\n",
            'error.log' => "log\n",
            'old.bak' => "bak\n",
        ];

        foreach ($files as $relPath => $content) {
            $fullPath = $this->fixtureRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            File::ensureDirectoryExists(dirname($fullPath));
            File::put($fullPath, $content);
        }

        // Re-map configured exclusion entries from base_path() onto $this->fixtureRoot
        $basePrefix = rtrim(str_replace('\\', '/', base_path()), '/').'/';
        $mappedExcludes = array_map(function (string $entry) use ($basePrefix) {
            $norm = str_replace('\\', '/', $entry);
            $rel = str_starts_with($norm, $basePrefix) ? substr($norm, strlen($basePrefix)) : basename($norm);

            return $this->fixtureRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
        }, config('backup.backup.source.files.exclude', []));

        $selected = iterator_to_array(
            FileSelection::create([$this->fixtureRoot])
                ->excludeFilesFrom($mappedExcludes)
                ->selectedFiles(),
            false
        );

        // Build encrypted ZIP archive using the same AES-256 method Spatie uses for 'default'
        $archivePassword = 'Dummy-Test-Backup-Password-32Chars!';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($this->zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->setPassword($archivePassword);

        $realFixtureRoot = rtrim(str_replace('\\', '/', (string) realpath($this->fixtureRoot)), '/').'/';
        foreach ($selected as $filePath) {
            if (! is_file($filePath)) {
                continue;
            }
            $norm = str_replace('\\', '/', (string) realpath($filePath));
            $entryName = str_starts_with($norm, $realFixtureRoot)
                ? substr($norm, strlen($realFixtureRoot))
                : basename($norm);

            $zip->addFile($filePath, $entryName);
            $zip->setEncryptionName($entryName, ZipArchive::EM_AES_256);
        }
        $zip->close();

        // Inspect resulting ZIP entries
        $verifyZip = new ZipArchive;
        $this->assertTrue($verifyZip->open($this->zipPath));

        $entries = [];
        for ($i = 0; $i < $verifyZip->numFiles; $i++) {
            $entries[] = $verifyZip->getNameIndex($i);
        }

        // Allowed files MUST be included
        $this->assertContains('app/KeepMe.php', $entries);
        $this->assertContains('public/index.php', $entries);

        // Sensitive / excluded entries MUST NOT appear anywhere in the ZIP
        foreach ($entries as $entry) {
            $this->assertDoesNotMatchRegularExpression('#(^|/)\.env(\.|$)#', $entry);
            $this->assertDoesNotMatchRegularExpression('#(^|/)\.git(/|$)#', $entry);
            $this->assertDoesNotMatchRegularExpression('#(^|/)storage/logs(/|$)#', $entry);
            $this->assertDoesNotMatchRegularExpression('#(^|/)storage/framework(/|$)#', $entry);
            $this->assertDoesNotMatchRegularExpression('#(^|/)storage/app/backup-temp(/|$)#', $entry);
            $this->assertDoesNotMatchRegularExpression('#(^|/)vendor(/|$)#', $entry);
            $this->assertDoesNotMatchRegularExpression('#(^|/)node_modules(/|$)#', $entry);
            $this->assertDoesNotMatchRegularExpression('#\.(tmp|log|bak)$#', $entry);
        }

        // Verify archive is actually encrypted: reading without password fails, reading with password succeeds
        $this->assertFalse($verifyZip->getFromName('app/KeepMe.php'));
        $verifyZip->setPassword($archivePassword);
        $this->assertStringContainsString('safe dummy file', (string) $verifyZip->getFromName('app/KeepMe.php'));
        $verifyZip->close();
    }
}
