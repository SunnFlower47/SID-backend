<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SessionRevocationService
{
    /**
     * Memutus seluruh sesi lain milik pengguna yang sedang login sambil mempertahankan sesi saat ini.
     */
    public function revokeOtherSessionsForCurrentUser(Request $request, User $user, string $plainNewPassword): void
    {
        $user->forceFill([
            'remember_token' => Str::random(60),
        ])->save();

        $guard = Auth::guard('web');
        if (method_exists($guard, 'logoutOtherDevices')) {
            $guard->logoutOtherDevices($plainNewPassword);
        }

        if ($request->hasSession()) {
            $currentSessionId = $request->session()->getId();
            $this->deleteDatabaseSessions($user->id, exceptSessionId: $currentSessionId);
        }
    }

    /**
     * Memutus seluruh sesi milik pengguna target (digunakan saat reset password atau perubahan oleh admin).
     */
    public function revokeAllSessionsForUser(User $user): void
    {
        $user->forceFill([
            'remember_token' => Str::random(60),
        ])->save();

        $this->deleteDatabaseSessions($user->id);
    }

    protected function deleteDatabaseSessions(int $userId, ?string $exceptSessionId = null): void
    {
        $table = (string) config('session.table', 'sessions');

        if (! Schema::hasTable($table)) {
            return;
        }

        $query = DB::table($table)->where('user_id', $userId);

        if ($exceptSessionId !== null && $exceptSessionId !== '') {
            $query->where('id', '!=', $exceptSessionId);
        }

        $query->delete();
    }
}
