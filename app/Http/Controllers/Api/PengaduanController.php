<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengaduan;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PengaduanController extends Controller
{
    /**
     * Explicit whitelist of fields that public citizens are permitted to submit.
     * Excludes admin-only fields: tanggapan, tanggal_tanggapan, user_id, and status.
     */
    private const PUBLIC_ALLOWED_FIELDS = [
        'nama_pelapor',
        'nik_pelapor',
        'telepon',
        'email',
        'alamat',
        'kategori',
        'judul',
        'deskripsi',
        'lokasi',
        'prioritas',
    ];

    /**
     * Get list of pengaduan (public)
     */
    public function index()
    {
        $pengaduans = Pengaduan::select('id', 'judul', 'kategori', 'status', 'created_at')
            ->where('status', '!=', 'draft')
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $pengaduans,
        ]);
    }

    /**
     * Submit pengaduan from web desa
     */
    public function submit(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama_pelapor' => 'required|string|max:255',
            'nik_pelapor' => 'nullable|string|size:16',
            'telepon' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'alamat' => 'required|string|max:500',
            'kategori' => 'required|string|in:infrastruktur,keamanan,kebersihan,administrasi,lainnya',
            'judul' => 'required|string|max:255',
            'deskripsi' => 'required|string',
            'lokasi' => 'nullable|string|max:255',
            'foto' => 'nullable|array|max:5',
            'foto.*' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'prioritas' => 'required|in:rendah,sedang,tinggi,darurat',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data tidak valid',
                'errors' => $validator->errors(),
            ], 400);
        }

        try {
            DB::beginTransaction();

            $data = Arr::only($validator->validated(), self::PUBLIC_ALLOWED_FIELDS);
            $data['status'] = 'baru';

            // Handle photo uploads (stored on explicit private disk with UUID + MIME-derived extension)
            if ($request->hasFile('foto')) {
                $photos = [];
                $files = is_array($request->file('foto')) ? $request->file('foto') : [$request->file('foto')];
                foreach ($files as $photo) {
                    $ext = $photo->extension() ?: 'jpg';
                    $filename = (string) Str::uuid().'.'.$ext;
                    $path = $photo->storeAs('pengaduan', $filename, 'local');
                    $photos[] = $path;
                }
                $data['foto'] = $photos;
            }

            $pengaduan = Pengaduan::create($data);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pengaduan berhasil dikirim',
                'data' => [
                    'id' => $pengaduan->id,
                    'nomor_pengaduan' => 'PENG-'.str_pad($pengaduan->id, 6, '0', STR_PAD_LEFT),
                    'status' => $pengaduan->status,
                ],
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengirim pengaduan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
