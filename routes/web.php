<?php

use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Tenant\Admin\ManifestController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\ProfileController;
use App\Http\Controllers\Tenant\Sekretariat\PeraturanDesaController;
use App\Http\Controllers\VerifikasiSuratWebController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// ─── Public Routes ────────────────────────────────────────────────────────────

Route::get('/', fn () => Inertia::render('Welcome'))->name('welcome');
Route::get('/kebijakan-privasi', fn () => Inertia::render('PrivacyPolicy'))->name('privacy-policy');
Route::get('/ketentuan-layanan', fn () => Inertia::render('TermsOfService'))->name('terms-of-service');
Route::get('/verifikasi/surat/{token}', [VerifikasiSuratWebController::class, 'show'])->name('verifikasi.surat');
Route::get('/peraturan-desa/{peraturanDesa}/download', [PeraturanDesaController::class, 'downloadPublik'])->middleware('throttle:60,1')->name('peraturan-desa.download');

// PWA Manifest
Route::get('/manifest.json', [ManifestController::class, 'manifest']);

// Clear session flash message (AJAX)
Route::post('/clear-session-message', function (Request $request) {
    $type = $request->input('type');
    if (in_array($type, ['success', 'error', 'warning', 'info'])) {
        $request->session()->forget($type);
    }

    return response()->json(['status' => 'success']);
})->name('clear-session-message');

// ─── Authenticated Routes ─────────────────────────────────────────────────────

Route::middleware('auth')->group(function () {

    // Logout
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Dashboard
    Route::controller(DashboardController::class)->group(function () {
        Route::get('/dashboard', 'index')->middleware(['verified'])->name('dashboard');
        Route::post('/dashboard/refresh', 'refresh')->name('dashboard.refresh');
    });

    // Cache Management
    Route::post('/clear-cache', function () {
        Artisan::call('cache:clear');
        Artisan::call('config:clear');
        Artisan::call('route:clear');
        Artisan::call('view:clear');

        return redirect()->back()->with('success', 'Cache berhasil dibersihkan!');
    })->name('clear-cache');

    Route::post('/clear-optimization-cache', function () {
        Artisan::call('cache:optimization');

        return redirect()->back()->with('success', 'Optimization cache berhasil dibersihkan!');
    })->name('clear-optimization-cache');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Notifications
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/mark-read', [NotificationController::class, 'markAsRead'])->name('mark-read');
        Route::get('/counts', [NotificationController::class, 'counts'])->name('counts');
    });

    // ─── Feature Modules ───────────────────────────────────────────────────────
    require __DIR__.'/tenant/kependudukan.php';
    require __DIR__.'/tenant/pelayanan.php';
    require __DIR__.'/tenant/keuangan.php';
    require __DIR__.'/tenant/pajak_pbb.php';
    require __DIR__.'/tenant/laporan.php';
    require __DIR__.'/tenant/admin.php';
    require __DIR__.'/tenant/aset.php';
    require __DIR__.'/tenant/sekretariat.php';

    // Web Desa redirect shortcut
    Route::prefix('web-desa')->name('web-desa.')->group(function () {
        Route::get('settings', fn () => redirect()->route('settings.desa'))->name('settings');
    });
});

// ─── Auth Routes ──────────────────────────────────────────────────────────────
require __DIR__.'/auth.php';
