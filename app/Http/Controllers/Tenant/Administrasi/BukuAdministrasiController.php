<?php

namespace App\Http\Controllers\Tenant\Administrasi;

use App\Exports\Buku\AparatPemerintahExport;
use App\Exports\Buku\BukuAgendaExport;
use App\Exports\Buku\BukuApbDesaExport;
use App\Exports\Buku\BukuBankDesaExport;
use App\Exports\Buku\BukuEkspedisiExport;
use App\Exports\Buku\BukuIndukPendudukExport;
use App\Exports\Buku\BukuInventarisPembangunanExport;
use App\Exports\Buku\BukuKasPembantuKegiatanExport;
use App\Exports\Buku\BukuKasPembantuPajakExport;
use App\Exports\Buku\BukuKasUmumExport;
use App\Exports\Buku\BukuKegiatanPembangunanExport;
use App\Exports\Buku\BukuKtpKkExport;
use App\Exports\Buku\BukuMutasiPendudukExport;
use App\Exports\Buku\BukuPendudukSementaraExport;
use App\Exports\Buku\BukuRabExport;
use App\Exports\Buku\BukuRekapitulasiPendudukExport;
use App\Exports\Buku\InventarisKekayaanExport;
use App\Exports\Buku\KaderPemberdayaanExport;
use App\Exports\Buku\KeputusanKadesExport;
use App\Exports\Buku\PeraturanDesaExport;
use App\Exports\Buku\RkpDesaExport;
use App\Exports\Buku\TanahDiDesaExport;
use App\Exports\Buku\TanahKasDesaExport;
use App\Http\Controllers\Controller;
use App\Models\Apbdes;
use App\Models\Dusun;
use App\Models\Rt;
use App\Models\Rw;
use App\Services\Administrasi\BukuAdministrasiService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class BukuAdministrasiController extends Controller
{
    private const ALLOWED_BUKU = [
        'peraturan-desa',
        'keputusan-kades',
        'inventaris-kekayaan',
        'tanah-kas-desa',
        'aparat-pemerintah',
        'buku-agenda',
        'tanah-di-desa',
        'buku-ekspedisi',
        'kader-pemberdayaan',
        'buku-induk-penduduk',
        'buku-mutasi-penduduk',
        'buku-rekapitulasi-penduduk',
        'buku-penduduk-sementara',
        'buku-ktp-kk',
        'buku-apb-desa',
        'buku-rab',
        'buku-kas-pembantu-kegiatan',
        'buku-kas-umum',
        'buku-kas-pembantu-pajak',
        'buku-bank-desa',
        'rkp-desa',
        'buku-kegiatan-pembangunan',
        'buku-inventaris-pembangunan',
    ];

    private const KEPENDUDUKAN_PII_BUKU = [
        'buku-induk-penduduk',
        'buku-mutasi-penduduk',
        'buku-rekapitulasi-penduduk',
        'buku-penduduk-sementara',
        'buku-ktp-kk',
    ];

    protected $bukuService;

    public function __construct(BukuAdministrasiService $bukuService)
    {
        $this->bukuService = $bukuService;
    }

    private function assertValidBuku(string $jenisBuku): void
    {
        if (! in_array($jenisBuku, self::ALLOWED_BUKU, true)) {
            abort(404, 'Jenis buku administrasi tidak ditemukan.');
        }
    }

    private function authorizeBukuView(string $jenisBuku): void
    {
        Gate::authorize('buku_administrasi.view');

        if (in_array($jenisBuku, self::KEPENDUDUKAN_PII_BUKU, true)) {
            Gate::authorize('penduduk.view');
        }
    }

    private function authorizeBukuExport(string $jenisBuku): void
    {
        Gate::authorize('buku_administrasi.export');

        if (in_array($jenisBuku, self::KEPENDUDUKAN_PII_BUKU, true)) {
            Gate::authorize('penduduk.export');
        }
    }

    private function logBukuExport(string $jenisBuku, string $format, int $rowCount): void
    {
        activity('export')
            ->causedBy(Auth::user())
            ->withProperties([
                'export_type' => 'buku_administrasi:'.$jenisBuku,
                'format' => $format,
                'row_count' => $rowCount,
            ])
            ->log("Mengekspor buku administrasi {$jenisBuku} ({$format})");
    }

    /**
     * Menampilkan dashboard utama Buku Administrasi Desa.
     */
    public function index()
    {
        Gate::authorize('buku_administrasi.view');

        return Inertia::render('Tenant/Administrasi/Buku/Index');
    }

    /**
     * Menampilkan preview data untuk satu jenis buku.
     */
    public function show($jenis_buku, Request $request)
    {
        $this->assertValidBuku((string) $jenis_buku);
        $this->authorizeBukuView((string) $jenis_buku);
        // Inventaris kekayaan: gunakan data per-tahun yang sudah dikalkulasi
        if ($jenis_buku === 'inventaris-kekayaan') {
            $tahun = (int) $request->get('tahun', date('Y'));
            $data = $this->bukuService->getInventarisKekayaanPdf($tahun)->values();

            return Inertia::render('Tenant/Administrasi/Buku/InventarisKekayaan/Index', [
                'data' => $data,
                'filters' => ['tahun' => $tahun],
            ]);
        }

        // Tanah kas desa: pakai paginated data tapi items-nya di-map agar accessor saldo_kwantitas terkirim
        if ($jenis_buku === 'tanah-kas-desa') {
            $data = $this->bukuService->getData($jenis_buku, $request->all(), false);
            $data->through(fn ($item) => [
                'id' => $item->id,
                'nama_barang_override' => $item->nama_barang_override,
                'barang' => $item->barang ? ['nama_barang' => $item->barang->nama_barang, 'kode_barang' => $item->barang->kode_barang] : null,
                'lokasi' => $item->lokasi,
                'no_sertifikat' => $item->no_sertifikat,
                'asal_usul' => $item->asal_usul,
                'kondisi' => $item->kondisi,
                'saldo_kwantitas' => $item->saldo_kwantitas,  // computed accessor
                'keterangan' => $item->keterangan,
            ]);

            return Inertia::render('Tenant/Administrasi/Buku/TanahKasDesa/Index', [
                'data' => $data,
                'filters' => $request->only(['search']),
            ]);
        }

        if ($jenis_buku === 'buku-induk-penduduk') {
            $data = $this->bukuService->getData($jenis_buku, $request->all(), false);

            return Inertia::render('Tenant/Administrasi/Buku/BukuIndukPenduduk/Index', [
                'data' => $data,
                'filters' => $request->all(),
                'rtList' => Rt::all(),
                'rwList' => Rw::all(),
                'dusunList' => Dusun::all(),
            ]);
        }

        $filters = $request->only(['start_date', 'end_date', 'search', 'tahun', 'apbdes_id']);

        // Default tahun ke tahun berjalan jika tidak diisi
        if (empty($filters['tahun'])) {
            $filters['tahun'] = date('Y');
        }

        $data = $this->bukuService->getData($jenis_buku, $filters);

        switch ($jenis_buku) {
            case 'peraturan-desa':
                $viewName = 'Tenant/Administrasi/Buku/PeraturanDesa/Index';
                break;
            case 'keputusan-kades':
                $viewName = 'Tenant/Administrasi/Buku/KeputusanKades/Index';
                break;
            case 'buku-agenda':
                $viewName = 'Tenant/Administrasi/Buku/BukuAgenda/Index';
                break;
            case 'aparat-pemerintah':
                $viewName = 'Tenant/Administrasi/Buku/AparatPemerintah/Index';
                break;
            case 'tanah-di-desa':
                $viewName = 'Tenant/Administrasi/Buku/TanahDiDesa/Index';
                break;
            case 'buku-mutasi-penduduk':
                $viewName = 'Tenant/Administrasi/Buku/BukuMutasiPenduduk/Index';
                break;
            case 'buku-rekapitulasi-penduduk':
                $viewName = 'Tenant/Administrasi/Buku/BukuRekapitulasiPenduduk/Index';
                break;
            case 'buku-penduduk-sementara':
                $viewName = 'Tenant/Administrasi/Buku/BukuPendudukSementara/Index';
                break;
            case 'buku-ktp-kk':
                $viewName = 'Tenant/Administrasi/Buku/BukuKtpKk/Index';
                break;
            case 'rkp-desa':
                $viewName = 'Tenant/Administrasi/Buku/RkpDesa/Index';
                break;
            case 'buku-kegiatan-pembangunan':
                $viewName = 'Tenant/Administrasi/Buku/BukuKegiatanPembangunan/Index';
                break;
            case 'buku-inventaris-pembangunan':
                $viewName = 'Tenant/Administrasi/Buku/BukuInventarisPembangunan/Index';
                break;
            case 'buku-apb-desa':
                $viewName = 'Tenant/Administrasi/Buku/BukuApbdes/Index';
                break;
            case 'buku-rab':
                $viewName = 'Tenant/Administrasi/Buku/BukuRab/Index';
                break;
            case 'buku-kas-pembantu-kegiatan':
                $viewName = 'Tenant/Administrasi/Buku/BukuKasPembantuKegiatan/Index';
                break;
            case 'kader-pemberdayaan':
                $viewName = 'Tenant/Administrasi/Buku/KaderPemberdayaan/Index';
                break;
            default:
                $viewName = 'Tenant/Administrasi/Buku/BukuStandard/Index';
        }

        $viewData = [
            'jenis_buku' => $jenis_buku,
            'data' => $data,
            'filters' => $filters,
        ];

        if ($jenis_buku === 'buku-kas-pembantu-kegiatan') {
            $viewData['apbdes_list'] = Apbdes::where('jenis', 'belanja')->orderBy('kode_rekening')->get(['id', 'kode_rekening', 'nama_rekening']);
        }

        return inertia($viewName, $viewData);
    }

    public function exportExcel($jenis_buku, Request $request)
    {
        $this->assertValidBuku((string) $jenis_buku);
        $this->authorizeBukuExport((string) $jenis_buku);

        // Inventaris Kekayaan pakai kalkulasi per-tahun
        if ($jenis_buku === 'inventaris-kekayaan') {
            $tahun = (int) $request->get('tahun', date('Y'));
            $data = $this->bukuService->getInventarisKekayaanPdf($tahun);

            $viewName = 'pdf.buku-administrasi.inventaris-kekayaan';
            $viewData = [
                'data' => $data,
                'tahun' => $tahun,
            ];

            $this->logBukuExport((string) $jenis_buku, 'excel', $data->count());

            return Excel::download(
                new InventarisKekayaanExport($viewName, $viewData),
                "Buku_Inventaris_Kekayaan_{$tahun}.xlsx"
            );
        }

        $filters = $request->only(['start_date', 'end_date', 'search', 'tahun', 'apbdes_id']);
        if (empty($filters['tahun'])) {
            $filters['tahun'] = date('Y');
        }

        $data = $this->bukuService->getData($jenis_buku, $filters, true);
        $viewName = 'pdf.buku-administrasi.'.$jenis_buku;

        if (! view()->exists($viewName)) {
            abort(404, 'Template ekspor untuk buku ini belum tersedia.');
        }

        $viewData = [
            'data' => $data,
            'filters' => $filters,
            'jenis_buku' => $jenis_buku,
            'is_excel' => true,
        ];

        // Kependudukan khusus via Query Generator (Induk, Mutasi, Sementara, KTP KK) atau Rekapitulasi
        if (in_array($jenis_buku, ['buku-induk-penduduk', 'buku-mutasi-penduduk', 'buku-rekapitulasi-penduduk', 'buku-penduduk-sementara', 'buku-ktp-kk'])) {
            if ($jenis_buku === 'buku-rekapitulasi-penduduk') {
                $exportClass = BukuRekapitulasiPendudukExport::class;
                $rowCount = is_countable($data) ? count($data) : 0;
                $this->logBukuExport((string) $jenis_buku, 'excel', $rowCount);

                return Excel::download(new $exportClass($request->all()), 'Rekapitulasi_Penduduk.xlsx');
            }
            $query = $this->bukuService->getQuery($jenis_buku, $request->all());
            $rowCount = (clone $query)->count();
            $this->logBukuExport((string) $jenis_buku, 'excel', $rowCount);

            if ($jenis_buku === 'buku-induk-penduduk') {
                $exportClass = BukuIndukPendudukExport::class;
            } elseif ($jenis_buku === 'buku-mutasi-penduduk') {
                $exportClass = BukuMutasiPendudukExport::class;
            } elseif ($jenis_buku === 'buku-penduduk-sementara') {
                $exportClass = BukuPendudukSementaraExport::class;
            } else {
                $exportClass = BukuKtpKkExport::class;
            }

            if ($jenis_buku === 'buku-induk-penduduk') {
                $fileName = 'Induk_Penduduk.xlsx';
            } elseif ($jenis_buku === 'buku-mutasi-penduduk') {
                $fileName = 'Mutasi_Penduduk.xlsx';
            } elseif ($jenis_buku === 'buku-penduduk-sementara') {
                $fileName = 'Penduduk_Sementara.xlsx';
            } else {
                $fileName = 'Buku_KTP_dan_KK.xlsx';
            }

            return Excel::download(new $exportClass($query), $fileName);
        }

        // Pemetaan kelas export spesifik (Buku selain Penduduk dan Inventaris)
        $exportMap = [
            'buku-ekspedisi' => BukuEkspedisiExport::class,
            'kader-pemberdayaan' => KaderPemberdayaanExport::class,
            'peraturan-desa' => PeraturanDesaExport::class,
            'keputusan-kades' => KeputusanKadesExport::class,
            'buku-agenda' => BukuAgendaExport::class,
            'aparat-pemerintah' => AparatPemerintahExport::class,
            'tanah-kas-desa' => TanahKasDesaExport::class,
            'tanah-di-desa' => TanahDiDesaExport::class,
            'rkp-desa' => RkpDesaExport::class,
            'buku-kegiatan-pembangunan' => BukuKegiatanPembangunanExport::class,
            'buku-inventaris-pembangunan' => BukuInventarisPembangunanExport::class,
            'buku-apb-desa' => BukuApbDesaExport::class,
            'buku-rab' => BukuRabExport::class,
            'buku-kas-pembantu-kegiatan' => BukuKasPembantuKegiatanExport::class,
            'buku-kas-umum' => BukuKasUmumExport::class,
            'buku-kas-pembantu-pajak' => BukuKasPembantuPajakExport::class,
            'buku-bank-desa' => BukuBankDesaExport::class,
        ];

        // Default fallback
        $exportClass = $exportMap[$jenis_buku] ?? BukuAgendaExport::class;

        // Potong nama agar tidak lebih dari 31 karakter (limit sheet Excel)
        $shortName = substr(str_replace('-', '_', $jenis_buku), 0, 20);
        $rowCount = is_countable($data) ? count($data) : 0;
        $this->logBukuExport((string) $jenis_buku, 'excel', $rowCount);

        return Excel::download(
            new $exportClass($viewName, $viewData),
            $shortName.'_'.date('Ymd').'.xlsx'
        );
    }

    /**
     * Export data ke PDF (Landscape)
     */
    public function exportPdf($jenis_buku, Request $request)
    {
        $this->assertValidBuku((string) $jenis_buku);
        $this->authorizeBukuExport((string) $jenis_buku);

        // Inventaris Kekayaan pakai kalkulasi per-tahun (Permendagri format lengkap)
        if ($jenis_buku === 'inventaris-kekayaan') {
            $tahun = (int) $request->get('tahun', date('Y'));
            $data = $this->bukuService->getInventarisKekayaanPdf($tahun);

            // Fallback proteksi RAM
            if ($data->count() > 500) {
                $data = $data->take(500);
            }

            $this->logBukuExport((string) $jenis_buku, 'pdf', $data->count());

            $pdf = Pdf::loadView('pdf.buku-administrasi.inventaris-kekayaan', [
                'data' => $data,
                'tahun' => $tahun,
            ]);
            $pdf->setPaper('A3', 'landscape');

            return $pdf->stream("buku-inventaris-kekayaan-{$tahun}.pdf");
        }

        // Buku-buku lain: Batasi kueri untuk kependudukan agar memori tidak habis
        if (in_array($jenis_buku, ['buku-induk-penduduk', 'buku-mutasi-penduduk', 'buku-penduduk-sementara', 'buku-ktp-kk'])) {
            $data = $this->bukuService->getQuery($jenis_buku, $request->all())->limit(500)->get();
            $filters = $request->only(['start_date', 'end_date', 'search']);
        } elseif ($jenis_buku === 'buku-rekapitulasi-penduduk') {
            $data = $this->bukuService->getData($jenis_buku, $request->all(), true);
            $filters = $request->only(['start_date', 'end_date', 'search']);
        } else {
            $filters = $request->only(['start_date', 'end_date', 'search', 'tahun', 'apbdes_id']);
            if (empty($filters['tahun'])) {
                $filters['tahun'] = date('Y');
            }
            $data = $this->bukuService->getData($jenis_buku, $filters, true);
            if ($data->count() > 500) {
                $data = $data->take(500);
            }
        }

        $viewName = 'pdf.buku-administrasi.'.$jenis_buku;
        if (! view()->exists($viewName)) {
            abort(404, 'Template PDF untuk buku ini belum tersedia.');
        }

        $pdf = Pdf::loadView($viewName, [
            'data' => $data,
            'filters' => $filters,
            'jenis_buku' => $jenis_buku,
        ]);

        $paper = ['Legal', 'landscape'];
        if ($jenis_buku === 'tanah-kas-desa') {
            $paper = ['A3', 'landscape'];
        }
        if ($jenis_buku === 'buku-mutasi-penduduk') {
            $paper = ['Legal', 'landscape'];
        }

        $pdf->setPaper($paper[0], $paper[1]);
        $rowCount = is_countable($data) ? count($data) : 0;
        $this->logBukuExport((string) $jenis_buku, 'pdf', $rowCount);

        return $pdf->stream("buku-{$jenis_buku}-".date('YmdHis').'.pdf');
    }
}
