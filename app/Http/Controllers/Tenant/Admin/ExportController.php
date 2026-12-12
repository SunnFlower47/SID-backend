<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Exports\AsetExport;
use App\Exports\BantuanSosialExport;
use App\Exports\KartuKeluargaExport;
use App\Exports\PendudukExport;
use App\Exports\PenerimaBantuanSosialExport;
use App\Exports\PengaduanExport;
use App\Exports\SuratPengajuanExport;
use App\Exports\UmkmExport;
use App\Http\Controllers\Controller;
use App\Models\AsetInventaris;
use App\Models\BantuanSosial;
use App\Models\KartuKeluarga;
use App\Models\Penduduk;
use App\Models\PenerimaBantuanSosial;
use App\Models\Pengaduan;
use App\Models\SuratPengajuan;
use App\Models\Umkm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class ExportController extends Controller
{
    private const ANY_EXPORT_PERMISSIONS = [
        'penduduk.export',
        'kartu_keluarga.export',
        'bantuan_sosial.export',
        'pengaduan.export',
        'umkm.export',
        'surat.export',
        'aset_inventaris.export',
        'laporan.export',
    ];

    public function __construct()
    {
        $this->middleware('auth');
    }

    private function logExport(string $exportType, int $rowCount, string $format = 'excel'): void
    {
        activity('export')
            ->causedBy(Auth::user())
            ->withProperties([
                'export_type' => $exportType,
                'format' => $format,
                'row_count' => $rowCount,
            ])
            ->log("Mengekspor data {$exportType} ({$format})");
    }

    /**
     * Export Bantuan Sosial
     */
    public function exportBantuanSosial(Request $request)
    {
        Gate::authorize('bantuan_sosial.export');

        $filters = $request->only(['program', 'jenis', 'tahun']);
        $filename = 'bantuan_sosial_'.date('Y-m-d_H-i-s').'.xlsx';
        $this->logExport('bantuan_sosial', BantuanSosial::count());

        return Excel::download(new BantuanSosialExport($filters), $filename);
    }

    /**
     * Export Penerima Bantuan Sosial
     */
    public function exportPenerimaBantuanSosial(Request $request)
    {
        Gate::authorize('bantuan_sosial.export');

        $filters = $request->only(['program', 'tahun', 'dusun']);
        $filename = 'penerima_bantuan_sosial_'.date('Y-m-d_H-i-s').'.xlsx';
        $this->logExport('penerima_bantuan_sosial', PenerimaBantuanSosial::count());

        return Excel::download(new PenerimaBantuanSosialExport($filters), $filename);
    }

    /**
     * Export Pengaduan
     */
    public function exportPengaduan(Request $request)
    {
        Gate::authorize('pengaduan.export');

        $filters = $request->only(['status', 'kategori', 'tahun', 'bulan']);
        $filename = 'pengaduan_'.date('Y-m-d_H-i-s').'.xlsx';
        $this->logExport('pengaduan', Pengaduan::count());

        return Excel::download(new PengaduanExport($filters), $filename);
    }

    /**
     * Export UMKM
     */
    public function exportUmkm(Request $request)
    {
        Gate::authorize('umkm.export');

        $filters = $request->only(['jenis_usaha', 'status_usaha', 'is_unggulan', 'is_verified']);
        $filename = 'umkm_'.date('Y-m-d_H-i-s').'.xlsx';
        $this->logExport('umkm', Umkm::count());

        return Excel::download(new UmkmExport($filters), $filename);
    }

    /**
     * Export Surat Pengajuan
     */
    public function exportSuratPengajuan(Request $request)
    {
        Gate::authorize('surat.export');

        $filters = $request->only(['jenis_surat', 'status', 'tahun', 'bulan']);
        $filename = 'surat_pengajuan_'.date('Y-m-d_H-i-s').'.xlsx';
        $this->logExport('surat_pengajuan', SuratPengajuan::count());

        return Excel::download(new SuratPengajuanExport($filters), $filename);
    }

    /**
     * Export Penduduk
     */
    public function exportPenduduk(Request $request)
    {
        Gate::authorize('penduduk.export');

        $filename = 'penduduk_'.date('Y-m-d_H-i-s').'.xlsx';
        $this->logExport('penduduk', Penduduk::count());

        return Excel::download(new PendudukExport($request), $filename);
    }

    /**
     * Export Kartu Keluarga
     */
    public function exportKartuKeluarga(Request $request)
    {
        Gate::authorize('kartu_keluarga.export');

        $filters = $request->only(['dusun', 'rt', 'rw']);
        $filename = 'kartu_keluarga_'.date('Y-m-d_H-i-s').'.xlsx';
        $this->logExport('kartu_keluarga', KartuKeluarga::count());

        return Excel::download(new KartuKeluargaExport($filters), $filename);
    }

    /**
     * Export Aset Inventaris
     */
    public function exportAset(Request $request)
    {
        Gate::authorize('aset_inventaris.export');

        $filename = 'aset_inventaris_'.date('Y-m-d_H-i-s').'.xlsx';
        $this->logExport('aset_inventaris', AsetInventaris::count());

        return Excel::download(new AsetExport($request), $filename);
    }

    /**
     * Show Export Page
     */
    public function index()
    {
        if (! Gate::any(self::ANY_EXPORT_PERMISSIONS)) {
            abort(403, 'Anda tidak memiliki izin ekspor data.');
        }

        return Inertia::render('Tenant/Export/Index');
    }
}
