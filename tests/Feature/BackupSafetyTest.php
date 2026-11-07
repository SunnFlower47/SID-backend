<?php

namespace Tests\Feature;

use App\Services\System\BackupService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class BackupSafetyTest extends TestCase
{
    protected string $backupDir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->backupDir = config('backup.backup.name') ?? 'admin-panel-desa-cibatu';
    }

    public function test_restore_rejects_path_traversal_or_non_zip_filename()
    {
        $service = new BackupService;

        $this->expectException(\InvalidArgumentException::class);
        $service->restoreBackup('../traversal.zip');
    }

    public function test_restore_rejects_non_zip_file()
    {
        $service = new BackupService;

        $this->expectException(\InvalidArgumentException::class);
        $service->restoreBackup('backup.sql');
    }

    public function test_restore_rejects_non_existent_file()
    {
        $service = new BackupService;

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('File backup tidak ditemukan');
        $service->restoreBackup('non_existent_backup.zip');
    }

    public function test_restore_rejects_zip_without_sql_file()
    {
        $filename = 'backup_no_sql.zip';
        $fullPath = Storage::disk('local')->path($this->backupDir.'/'.$filename);

        if (! is_dir(dirname($fullPath))) {
            mkdir(dirname($fullPath), 0777, true);
        }

        $zip = new ZipArchive;
        $zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('dummy.txt', 'This is a text file without SQL content');
        $zip->close();

        $service = new BackupService;

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('File backup zip tidak mengandung berkas SQL');
        $service->restoreBackup($filename);
    }

    public function test_restore_aborts_when_pre_restore_safety_backup_fails()
    {
        $filename = 'valid_backup.zip';
        $fullPath = Storage::disk('local')->path($this->backupDir.'/'.$filename);

        if (! is_dir(dirname($fullPath))) {
            mkdir(dirname($fullPath), 0777, true);
        }

        $zip = new ZipArchive;
        $zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('database.sql', 'CREATE TABLE dummy (id INT);');
        $zip->close();

        // Create partial mock to simulate safety backup failure
        $mock = $this->getMockBuilder(BackupService::class)
            ->onlyMethods(['createBackup'])
            ->getMock();

        $mock->expects($this->once())
            ->method('createBackup')
            ->willThrowException(new \RuntimeException('Disk storage full for safety backup'));

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Gagal membuat backup pengaman sebelum restore');

        $mock->restoreBackup($filename);
    }
}
