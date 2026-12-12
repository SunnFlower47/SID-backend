<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengaduan;
use App\Models\SuratPengajuan;
use App\Models\UserNotificationRead;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class NotificationController extends Controller
{
    /**
     * Get notifications scoped to the authenticated user's module permissions and personal read state.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $since = Carbon::now()->subDays(7);

        try {
            $readMap = UserNotificationRead::where('user_id', $user->id)
                ->get(['notifiable_type', 'notifiable_id', 'read_at'])
                ->mapWithKeys(fn (UserNotificationRead $r) => [
                    "{$r->notifiable_type}:{$r->notifiable_id}" => $r->read_at?->toIso8601String(),
                ]);

            $recentSurat = collect();
            if ($user->can('surat.view')) {
                $recentSurat = SuratPengajuan::where('created_at', '>=', $since)
                    ->with(['penduduk:id,nama'])
                    ->orderBy('created_at', 'desc')
                    ->limit(10)
                    ->get()
                    ->map(function ($surat) use ($readMap) {
                        $readAt = $readMap->get("surat:{$surat->id}");

                        return [
                            'id' => $surat->id,
                            'type' => 'surat',
                            'title' => 'Pengajuan Surat Baru',
                            'message' => ($surat->penduduk?->nama ?? 'Penduduk Tidak Ditemukan').' mengajukan '.($surat->surat_type_name),
                            'time' => $surat->created_at->diffForHumans(),
                            'status' => $surat->status,
                            'read_at' => $readAt,
                            'url' => route('admin.surat-pengajuan.show', $surat->id),
                            'icon' => 'fas fa-file-alt',
                            'color' => $this->getStatusColor($surat->status),
                            'timestamp' => $surat->created_at->timestamp,
                        ];
                    });
            }

            $recentPengaduan = collect();
            if ($user->can('pengaduan.view')) {
                $recentPengaduan = Pengaduan::where('created_at', '>=', $since)
                    ->orderBy('created_at', 'desc')
                    ->limit(10)
                    ->get()
                    ->map(function ($pengaduan) use ($readMap) {
                        $readAt = $readMap->get("pengaduan:{$pengaduan->id}");

                        return [
                            'id' => $pengaduan->id,
                            'type' => 'pengaduan',
                            'title' => 'Pengaduan Warga',
                            'message' => "{$pengaduan->nama_pelapor} melaporkan: {$pengaduan->judul}",
                            'time' => $pengaduan->created_at->diffForHumans(),
                            'status' => $pengaduan->status,
                            'read_at' => $readAt,
                            'url' => route('pengaduan.show', $pengaduan->id),
                            'icon' => 'fas fa-exclamation-triangle',
                            'color' => $this->getPengaduanStatusColor($pengaduan->status),
                            'timestamp' => $pengaduan->created_at->timestamp,
                        ];
                    });
            }

            $notifications = $recentSurat->concat($recentPengaduan)
                ->sortByDesc('timestamp')
                ->values()
                ->map(function ($item) {
                    unset($item['timestamp']);

                    return $item;
                });

            $unreadCount = $notifications->whereNull('read_at')->count();

            if (! $request->wantsJson() || $request->header('X-Inertia')) {
                return Inertia::render('Tenant/Notification/Index', [
                    'notifications' => $notifications,
                    'unreadCount' => $unreadCount,
                    'totalCount' => $notifications->count(),
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'notifications' => $notifications,
                    'unread_count' => $unreadCount,
                    'total_count' => $notifications->count(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Notification Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat notifikasi',
            ], 500);
        }
    }

    /**
     * Mark a notification as read ONLY for the authenticated user without mutating business status.
     */
    public function markAsRead(Request $request)
    {
        $user = $request->user();

        // Reject attempts to act on another user's notification state
        if ($request->filled('user_id') && (int) $request->input('user_id') !== (int) $user->id) {
            abort(403, 'Tidak diizinkan mengubah status notifikasi pengguna lain.');
        }

        if ($request->filled('notification_read_id')) {
            $existingRead = UserNotificationRead::find($request->input('notification_read_id'));
            if ($existingRead && (int) $existingRead->user_id !== (int) $user->id) {
                abort(403, 'Tidak diizinkan mengakses notifikasi pengguna lain.');
            }
        }

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:surat,pengaduan'],
            'id' => ['required', 'integer', 'min:1'],
        ]);

        if ($validated['type'] === 'surat') {
            Gate::authorize('surat.view');
            SuratPengajuan::findOrFail($validated['id']);
        } else {
            Gate::authorize('pengaduan.view');
            Pengaduan::findOrFail($validated['id']);
        }

        UserNotificationRead::updateOrCreate(
            [
                'user_id' => $user->id,
                'notifiable_type' => $validated['type'],
                'notifiable_id' => $validated['id'],
            ],
            [
                'read_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi ditandai sebagai dibaca',
        ]);
    }

    /**
     * Get unread notification counts scoped to user permissions and personal read state.
     */
    public function counts(Request $request)
    {
        $user = $request->user();
        $since = Carbon::now()->subDays(7);

        try {
            $suratCount = 0;
            if ($user->can('surat.view')) {
                $readSuratIds = UserNotificationRead::where('user_id', $user->id)
                    ->where('notifiable_type', 'surat')
                    ->pluck('notifiable_id');

                $suratCount = SuratPengajuan::where('created_at', '>=', $since)
                    ->whereNotIn('id', $readSuratIds)
                    ->count();
            }

            $pengaduanCount = 0;
            if ($user->can('pengaduan.view')) {
                $readPengaduanIds = UserNotificationRead::where('user_id', $user->id)
                    ->where('notifiable_type', 'pengaduan')
                    ->pluck('notifiable_id');

                $pengaduanCount = Pengaduan::where('created_at', '>=', $since)
                    ->whereNotIn('id', $readPengaduanIds)
                    ->count();
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'surat_count' => $suratCount,
                    'pengaduan_count' => $pengaduanCount,
                    'total_count' => $suratCount + $pengaduanCount,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Notification Counts Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat jumlah notifikasi',
            ], 500);
        }
    }

    private function getStatusColor($status)
    {
        return match ($status) {
            'pending' => 'text-yellow-600',
            'diproses' => 'text-blue-600',
            'selesai' => 'text-green-600',
            'ditolak' => 'text-red-600',
            default => 'text-gray-600',
        };
    }

    private function getPengaduanStatusColor($status)
    {
        return match ($status) {
            'baru' => 'text-yellow-600',
            'diproses' => 'text-blue-600',
            'selesai' => 'text-green-600',
            'ditolak' => 'text-red-600',
            default => 'text-gray-600',
        };
    }
}
