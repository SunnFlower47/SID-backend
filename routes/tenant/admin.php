<?php

use App\Http\Controllers\Tenant\Admin\AuditLogController;
use App\Http\Controllers\Tenant\Admin\BackupController;
use App\Http\Controllers\Tenant\Admin\DesaSettingsController;
use App\Http\Controllers\Tenant\Admin\ExportController;
use App\Http\Controllers\Tenant\Admin\ImportConflictController;
use App\Http\Controllers\Tenant\Admin\ImportController;
use App\Http\Controllers\Tenant\Admin\SettingsController;
use App\Http\Controllers\Tenant\Admin\VillageProfileController;
use App\Http\Controllers\Tenant\Administrasi\BukuAdministrasiController;
use App\Http\Controllers\Tenant\Kependudukan\TrashPendudukController;
use App\Http\Controllers\Tenant\Kependudukan\WilayahController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

// MODULE 5: Admin Sistem
Route::middleware([])->group(function () {
    // Settings
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('/settings/users', [SettingsController::class, 'users'])->name('settings.users.index');
    Route::post('/settings/users', [SettingsController::class, 'createUser'])->middleware(['can:users.create', 'step.up:totp'])->name('settings.users.create');
    Route::put('/settings/users/{user}', [SettingsController::class, 'updateUser'])->middleware(['can:users.edit', 'step.up:totp'])->name('settings.users.update');
    Route::delete('/settings/users/{user}', [SettingsController::class, 'deleteUser'])->middleware(['can:users.delete', 'step.up:totp'])->name('settings.users.delete');
    Route::post('/settings/users/{user}/reset-2fa', [SettingsController::class, 'resetUserTwoFactor'])->middleware(['can:users.edit', 'step.up:strict'])->name('settings.users.reset-2fa');
    Route::post('/settings/roles', [SettingsController::class, 'createRole'])->middleware(['can:roles.create', 'step.up:totp'])->name('settings.roles.create');
    Route::put('/settings/roles/{role}', [SettingsController::class, 'updateRole'])->middleware(['can:roles.edit', 'step.up:totp'])->name('settings.roles.update');
    Route::delete('/settings/roles/{role}', [SettingsController::class, 'deleteRole'])->middleware(['can:roles.delete', 'step.up:totp'])->name('settings.roles.delete');
    Route::post('/settings/clear-cache', function () {
        Artisan::call('cache:clear');

        return redirect()->back()->with('success', 'Cache berhasil dibersihkan!');
    })->middleware('can:settings.edit')->name('settings.clear-cache');

    // Trash
    Route::prefix('settings/trash')->name('settings.trash.')->controller(TrashPendudukController::class)->group(function () {
        Route::get('/penduduk', 'index')->name('penduduk.index');
        Route::post('/penduduk/{id}/restore', 'restore')->name('penduduk.restore');
        Route::delete('/penduduk/{id}/force-delete', 'forceDelete')->name('penduduk.force-delete');
    });

    // Wilayah
    Route::prefix('settings/wilayah')->name('settings.wilayah.')->controller(WilayahController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/rt/{rt}/penduduk', 'detailRtPenduduk')->name('detail-rt');
        Route::post('/dusun', 'storeDusun')->name('dusun.store');
        Route::put('/dusun/{dusun}', 'updateDusun')->name('dusun.update');
        Route::delete('/dusun/{dusun}', 'destroyDusun')->name('dusun.destroy');
        Route::post('/dusun/{dusun}/preview-impact', 'previewImpactDusun')->name('dusun.preview-impact');
        Route::post('/rw', 'storeRw')->name('rw.store');
        Route::put('/rw/{rw}', 'updateRw')->name('rw.update');
        Route::delete('/rw/{rw}', 'destroyRw')->name('rw.destroy');
        Route::post('/rw/{rw}/preview-impact', 'previewImpactRw')->name('rw.preview-impact');
        Route::post('/rt', 'storeRt')->name('rt.store');
        Route::put('/rt/{rt}', 'updateRt')->name('rt.update');
        Route::delete('/rt/{rt}', 'destroyRt')->name('rt.destroy');
        Route::match(['post', 'put'], '/rt/{rt}/preview-impact', 'previewImpactRt')->name('rt.preview-impact');
        Route::post('/rt/{rt}/apply-update', 'applyRtUpdate')->name('rt.apply-update');
        Route::post('/change-log/{log}/rollback', 'rollbackWilayahChange')->name('change-log.rollback');
    });

    // Import Conflicts
    Route::prefix('import-conflicts')->name('import-conflicts.')->controller(ImportConflictController::class)->group(function () {
        Route::get('/', 'importConflicts')->name('index');
        Route::post('/{conflict}/resolve', 'resolveImportConflict')->name('resolve');
        Route::post('/{conflict}/reset', 'resetImportConflict')->name('reset');
        Route::post('/{conflict}/reprocess', 'reprocessImportIssue')->name('reprocess');
        Route::delete('/{conflict}', 'destroy')->name('destroy');
        Route::delete('/', 'destroyAll')->name('destroy-all');
    });

    // Import & Export Data
    Route::prefix('import')->name('import.')->controller(ImportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/template/{type}', 'downloadTemplate')->name('template');
        Route::post('/penduduk/preview', 'previewPenduduk')->name('penduduk.preview');
        Route::post('/penduduk/preview-invalid-report', 'downloadPendudukInvalidReport')->name('penduduk.preview-invalid-report');
        Route::post('/penduduk', 'importPenduduk')->name('penduduk');
        Route::post('/bantuan-sosial', 'importBantuanSosial')->name('bantuan-sosial');
        Route::post('/bantuan-sosial/preview', 'previewBantuanSosial')->name('bantuan-sosial.preview');
        Route::post('/umkm', 'importUmkm')->name('umkm');
        Route::post('/umkm/preview', 'previewUmkm')->name('umkm.preview');
        Route::post('/pajak-pbb', 'importPajakPbb')->name('pajak-pbb');
        Route::post('/pajak-pbb/preview', 'previewPajakPbb')->name('pajak-pbb.preview');
        Route::post('/pajak-pbb/preview-invalid-report', 'downloadPajakPbbInvalidReport')->name('pajak-pbb.preview-invalid-report');
    });

    Route::prefix('export')->name('export.')->controller(ExportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/penduduk', 'exportPenduduk')->name('penduduk');
        Route::get('/kartu-keluarga', 'exportKartuKeluarga')->name('kartu-keluarga');
        Route::get('/bantuan-sosial', 'exportBantuanSosial')->name('bantuan-sosial');
        Route::get('/penerima-bantuan-sosial', 'exportPenerimaBantuanSosial')->name('penerima-bantuan-sosial');
        Route::get('/pengaduan', 'exportPengaduan')->name('pengaduan');
        Route::get('/umkm', 'exportUmkm')->name('umkm');
        Route::get('/surat-pengajuan', 'exportSuratPengajuan')->name('surat-pengajuan');
        Route::get('/aset', 'exportAset')->name('aset');
    });

    Route::prefix('audit-log')->name('audit-log.')->controller(AuditLogController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/clear', 'clear')->middleware(['can:audit.manage', 'step.up:totp'])->name('clear');
        Route::get('/{activity}', 'show')->name('show');
        Route::get('/export/excel', 'export')->name('export.excel');
        Route::get('/statistics', 'statistics')->name('statistics');
    });

    Route::prefix('backup')->name('backup.')->controller(BackupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/create', 'create')->name('create');
        Route::get('/download/{filename}', 'download')->middleware(['can:backup.download', 'step.up:strict'])->name('download');
        Route::post('/restore', 'restore')->middleware(['can:backup.restore', 'step.up:strict'])->name('restore');
        Route::delete('/{filename}', 'delete')->middleware(['can:backup.delete', 'step.up:strict'])->name('delete');
        Route::get('/export/data', 'exportData')->name('export.data');
        Route::get('/statistics', 'statistics')->name('statistics');
    });

    Route::prefix('settings')->name('settings.')->controller(DesaSettingsController::class)->group(function () {
        Route::get('/desa', 'index')->name('desa');
        Route::put('/desa', 'update')->name('desa.update');
        Route::put('/desa/{key}', 'updateSetting')->name('desa.update-setting');
        Route::get('/desa/export', 'export')->name('desa.export');
        Route::post('/desa/import', 'import')->name('desa.import');
    });

    // Profil Desa Terpusat
    Route::prefix('profil-desa')->name('profil-desa.')->controller(VillageProfileController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/update', 'update')->name('update');
        Route::post('/update-logos', 'updateLogos')->name('update-logos');
    });

    // Buku Administrasi Desa
    Route::prefix('administrasi/buku')->name('administrasi.buku.')->controller(BukuAdministrasiController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{jenis_buku}', 'show')->name('show');
        Route::get('/{jenis_buku}/export/excel', 'exportExcel')->name('export.excel');
        Route::get('/{jenis_buku}/export/pdf', 'exportPdf')->name('export.pdf');
    });
});
