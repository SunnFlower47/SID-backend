<?php

namespace App\Http\Middleware;

use App\Models\DesaSetting;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $request->user(),
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'status' => $request->session()->get('status'),
                'timestamp' => now()->getTimestamp(),
            ],
            'recaptcha' => [
                'enabled' => (bool) config('services.recaptcha.enabled'),
                'v2_site_key' => config('services.recaptcha.v2_site_key'),
                'v3_site_key' => config('services.recaptcha.v3_site_key'),
            ],
            'desa_settings' => DesaSetting::getAllAsArray(),
        ], $request->user() ? [
            'app_version' => config('app.version'),
        ] : []);
    }
}
