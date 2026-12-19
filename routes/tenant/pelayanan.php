<?php

use App\Http\Controllers\Tenant\Api\CheckDomisiliController;
use App\Http\Controllers\Tenant\Konten\BeritaController;
use App\Http\Controllers\Tenant\Konten\FasilitasDesaController;
use App\Http\Controllers\Tenant\Konten\MasterJabatanController;
use App\Http\Controllers\Tenant\Konten\StrukturDesaController;
use App\Http\Controllers\Tenant\Konten\TestimoniController;
use App\Http\Controllers\Tenant\Konten\UmkmController;
use App\Http\Controllers\Tenant\Pelayanan\BantuanSosialController;
use App\Http\Controllers\Tenant\Pelayanan\ContactMessageController;
use App\Http\Controllers\Tenant\Pelayanan\KontakDesaController;
use App\Http\Controllers\Tenant\Pelayanan\PengaduanController;
use App\Http\Controllers\Tenant\Pelayanan\SuratPengajuanController;
use App\Http\Controllers\Tenant\Pelayanan\SuratTypeController;
use App\Http\Controllers\Tenant\TteController;
use Illuminate\Support\Facades\Route;

// MODULE 2: Pelayanan Informasi
Route::middleware([])->group(function () {
    // Admin Surat Pengajuan routes
    Route::prefix('admin')->name('admin.')->controller(SuratPengajuanController::class)->group(function () {
        Route::get('/surat-pengajuan', 'index')->name('surat-pengajuan.index');
        Route::get('/surat-pengajuan/history', 'history')->name('surat-pengajuan.history');
        Route::get('/surat-pengajuan/search-penduduk', 'searchPenduduk')->name('surat-pengajuan.search-penduduk');
        Route::get('/surat-pengajuan/check-domisili', CheckDomisiliController::class)->name('surat-pengajuan.check-domisili');
        Route::get('/surat-pengajuan/create', 'create')->name('surat-pengajuan.create');
        Route::post('/surat-pengajuan', 'store')->name('surat-pengajuan.store');
        Route::get('/surat-pengajuan/{suratPengajuan}', 'show')->name('surat-pengajuan.show');
        Route::patch('/surat-pengajuan/{suratPengajuan}/status', 'updateStatus')->name('surat-pengajuan.update-status');
        Route::post('/surat-pengajuan/{suratPengajuan}/mark-read', 'markAsRead')->name('surat-pengajuan.mark-read');
        Route::get('/surat-pengajuan/{suratPengajuan}/preview', 'preview')->name('surat-pengajuan.preview');
        Route::get('/surat-pengajuan/{suratPengajuan}/pdf', 'generatePdf')->name('surat-pengajuan.pdf');
        Route::get('/surat-pengajuan/{suratPengajuan}/lampiran', 'downloadLampiran')->name('surat-pengajuan.lampiran');
        Route::get('/surat-pengajuan/{suratPengajuan}/balasan', 'downloadBalasan')->name('surat-pengajuan.balasan');
        Route::get('/surat-pengajuan/{suratPengajuan}/edit', 'edit')->name('surat-pengajuan.edit');
        Route::put('/surat-pengajuan/{suratPengajuan}', 'update')->name('surat-pengajuan.update');
        Route::delete('/surat-pengajuan/{id}', 'destroy')->middleware(['can:surat.delete', 'step.up:totp'])->name('surat-pengajuan.destroy');

        // Master Jenis Surat
        Route::get('surat-type/panduan', [SuratTypeController::class, 'panduan'])->name('surat-type.panduan');
        Route::get('surat-type/{surat_type}/preview-template', [SuratTypeController::class, 'previewTemplate'])->name('surat-type.preview-template');
        Route::post('surat-type/cleanup-templates', [SuratTypeController::class, 'cleanupTemplates'])->name('surat-type.cleanup-templates');
        Route::resource('surat-type', SuratTypeController::class);
        Route::post('surat-type/{surat_type}', [SuratTypeController::class, 'update'])->name('surat-type.update.post');

        // Sub-template management (JSON API)
        Route::prefix('surat-type/{surat_type}/templates')->name('surat-type.templates.')->group(function () {
            Route::get('/', [SuratTypeController::class, 'listTemplates'])->name('index');
            Route::post('/', [SuratTypeController::class, 'storeTemplate'])->name('store');
            Route::post('/{template}', [SuratTypeController::class, 'updateTemplate'])->name('update');
            Route::delete('/{template}', [SuratTypeController::class, 'destroyTemplate'])->name('destroy');
        });

        // Generate multi-dokumen (ZIP / docx)
        Route::post('/surat-pengajuan/{suratPengajuan}/generate-multi', [SuratPengajuanController::class, 'generateMultiPdf'])->name('surat-pengajuan.generate-multi');

        // Legacy Surat Routes
        Route::get('/surat-pengajuan/legacy/{id}', 'downloadLegacy')->name('surat-pengajuan.download-legacy');
        Route::delete('/surat-pengajuan/legacy/{id}', 'destroyLegacy')->middleware(['can:surat.delete', 'step.up:totp'])->name('surat-pengajuan.destroy-legacy');

        // TTE (Tanda Tangan Elektronik BSrE) Routes
        Route::prefix('tte')->name('tte.')->controller(TteController::class)->group(function () {
            Route::get('/{suratPengajuan}/status', 'checkStatus')->name('status');   // Cek status sertifikat
            Route::post('/{suratPengajuan}/sign', 'sign')->middleware('can:surat.tte')->name('sign');           // Proses TTE
            Route::get('/{suratPengajuan}/download', 'download')->name('download');   // Download PDF TTE
            Route::post('/{suratPengajuan}/verify', 'verify')->name('verify');       // Verifikasi TTE
        });
    });

    // Bantuan Sosial routes
    Route::controller(BantuanSosialController::class)->group(function () {
        Route::resource('bantuan-sosial', BantuanSosialController::class);
        Route::post('bantuan-sosial/check-nik', 'checkByNik')->name('bantuan-sosial.check-nik');
        Route::prefix('bantuan-sosial/{bantuanSosial}')->name('bantuan-sosial.penerima.')->scopeBindings()->group(function () {
            Route::get('/penerima', 'penerimaIndex')->name('index');
            Route::get('/penerima/create', 'penerimaCreate')->name('create');
            Route::post('/penerima', 'penerimaStore')->name('store');
            Route::get('/penerima/{penerima}', 'penerimaShow')->name('show');
            Route::get('/penerima/{penerima}/edit', 'penerimaEdit')->name('edit');
            Route::put('/penerima/{penerima}', 'penerimaUpdate')->name('update');
            Route::delete('/penerima/{penerima}', 'penerimaDestroy')->name('destroy');
        });
    });

    // Other Service Modules
    Route::get('pengaduan/{pengaduan}/foto/{index}', [PengaduanController::class, 'showFoto'])->name('pengaduan.foto');
    Route::resource('pengaduan', PengaduanController::class);
    Route::resource('fasilitas-desa', FasilitasDesaController::class);
    Route::resource('struktur-desa', StrukturDesaController::class);
    Route::resource('kontak-desa', KontakDesaController::class);
    Route::post('master-jabatan/reorder', [MasterJabatanController::class, 'reorder'])->name('master-jabatan.reorder');
    Route::resource('master-jabatan', MasterJabatanController::class)->parameters(['master-jabatan' => 'master_jabatan']);
    Route::resource('umkm', UmkmController::class);

    // Contact Messages
    Route::prefix('contact-messages')->controller(ContactMessageController::class)->group(function () {
        Route::get('notifications', 'notifications')->name('contact-messages.notifications');
        Route::post('bulk-action', 'bulkAction')->name('contact-messages.bulk-action');
        Route::post('{contactMessage}/mark-read', 'markAsRead')->name('contact-messages.mark-read');
        Route::post('{contactMessage}/mark-replied', 'markAsReplied')->name('contact-messages.mark-replied');
        Route::post('{contactMessage}/archive', 'archive')->name('contact-messages.archive');
        Route::resource('/', ContactMessageController::class)->names('contact-messages')->parameters(['' => 'contact_message']);
    });

    // Berita & Testimoni
    Route::post('berita/upload-image', [BeritaController::class, 'uploadImage'])
        ->middleware('throttle:30,1')
        ->name('berita.upload-image');
    Route::resource('berita', BeritaController::class)->parameters(['berita' => 'berita']);
    Route::prefix('testimoni')->name('testimoni.')->controller(TestimoniController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{testimoni}', 'show')->name('show');
        Route::delete('/{testimoni}', 'destroy')->name('destroy');
        Route::patch('/{testimoni}/status', 'updateStatus')->name('update-status');
    });
});
