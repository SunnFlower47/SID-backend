<?php

namespace App\Providers;

use App\Models\ContactMessage;
use App\Models\Dusun;
use App\Models\KartuKeluarga;
use App\Models\Mutasi;
use App\Models\Penduduk;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\SuratPengajuan;
use App\Models\WilayahChangeLog;
use App\Observers\ActivityLogObserver;
use App\Observers\MutasiObserver;
use App\Observers\PendudukObserver;
use App\Observers\VillageDataObserver;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Register Activity Log Observer
        Activity::observe(ActivityLogObserver::class);

        // Register KK Sync Observers
        Penduduk::observe(PendudukObserver::class);
        Mutasi::observe(MutasiObserver::class);
        KartuKeluarga::observe(VillageDataObserver::class);
        SuratPengajuan::observe(VillageDataObserver::class);
        Dusun::observe(VillageDataObserver::class);
        Rw::observe(VillageDataObserver::class);
        Rt::observe(VillageDataObserver::class);
        WilayahChangeLog::observe(VillageDataObserver::class);

        // View Composer for sidebar unread count (cached)
        View::composer('layouts.components.sidebar', function ($view) {
            $unreadCount = Cache::remember('sidebar_unread_contact_count', 60, function () {
                return ContactMessage::unread()->count();
            });
            $view->with('unreadContactCount', $unreadCount);
        });

        // ============================================================
        // Blade directive: @noncescript / @endnoncescript
        // Otomatis inject CSP nonce ke setiap <script> block inline
        // Pengganti untuk semua <script> di views yang tidak punya nonce.
        // Usage: @noncescript ... @endnoncescript
        // ============================================================
        Blade::directive('noncescript', function () {
            return '<?php echo "<script nonce=\"" . ($csp_nonce ?? "") . "\">"; ?>';
        });

        Blade::directive('endnoncescript', function () {
            return '<?php echo "</script>"; ?>';
        });

        // Rate Limiter per IP untuk AI Chat (Mendukung X-Client-Ip via Proxy)
        RateLimiter::for('chat_ip', function (Request $request) {
            $clientIp = $request->attributes->get('proxy_client_ip') ?? $request->ip();
            $maxAttempts = (int) env('RATE_LIMIT_CHAT_IP_MAX', 30);

            return Limit::perMinute($maxAttempts)->by($clientIp);
        });

        // Customize Password Reset URL (Support both Legacy Laravel & New Next.js)
        ResetPassword::createUrlUsing(function ($user, string $token) {
            // Jika request datang dari API Next.js
            if (request()->wantsJson() || str_contains(request()->header('Referer') ?? '', 'localhost:3000')) {
                return config('app.frontend_url').'/reset-password/'.$token.'?email='.$user->email;
            }

            // Jika request dari Laravel lama (default behavior)
            return url(route('password.reset', [
                'token' => $token,
                'email' => $user->email,
            ], false));
        });
    }
}
