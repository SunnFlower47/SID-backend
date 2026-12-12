<?php

namespace App\Exports\Buku;

use App\Models\DesaSetting;
use App\Models\StrukturDesa;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BukuInventarisPembangunanExport implements FromView, ShouldAutoSize, WithEvents, WithStyles, WithTitle
{
    protected $viewName;

    protected $viewData;

    public function __construct(string $viewName, array $viewData)
    {
        $this->viewName = $viewName;
        $this->viewData = $viewData;
    }

    public function view(): View
    {
        return view($this->viewName, $this->viewData);
    }

    public function title(): string
    {
        return 'Inventaris Pembangunan';
    }

    public function styles(Worksheet $sheet)
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $namaDesa = strtoupper(DesaSetting::getValue('nama_desa', 'CIBATU'));
                $kecamatan = strtoupper(DesaSetting::getValue('kecamatan', 'CIBATU'));
                $kabupaten = strtoupper(DesaSetting::getValue('kabupaten', 'PURWAKARTA'));
                $namaDesaCamel = DesaSetting::getValue('nama_desa', 'Cibatu');
                $tahun = $this->viewData['filters']['tahun'] ?? date('Y');

                $sheet->insertNewRowBefore(1, 6);

                $sheet->mergeCells('A1:F1');
                $sheet->setCellValue('A1', 'BUKU INVENTARIS HASIL PEMBANGUNAN');
                $sheet->mergeCells('A2:F2');
                $sheet->setCellValue('A2', 'TAHUN '.$tahun);
                $sheet->mergeCells('A3:F3');
                $sheet->setCellValue('A3', "DESA {$namaDesa}, KECAMATAN {$kecamatan}, KABUPATEN {$kabupaten}");

                $sheet->getStyle('A1:F3')->getFont()->setBold(true);
                $sheet->getStyle('A1:F3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                $highestRow = $sheet->getHighestRow();
                $highestColumn = $sheet->getHighestColumn();

                $sheet->getColumnDimension('A')->setAutoSize(false)->setWidth(5);
                $sheet->getColumnDimension('B')->setAutoSize(false)->setWidth(30);
                $sheet->getColumnDimension('C')->setAutoSize(false)->setWidth(20);
                $sheet->getColumnDimension('D')->setAutoSize(false)->setWidth(25);
                $sheet->getColumnDimension('E')->setAutoSize(false)->setWidth(20);
                $sheet->getColumnDimension('F')->setAutoSize(false)->setWidth(25);

                if ($highestRow >= 8) {
                    $range = 'A7:'.$highestColumn.$highestRow;
                    $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                    $sheet->getStyle($range)->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
                }

                $sheet->getStyle('A7:F8')->getFont()->setBold(true);
                $sheet->getStyle('A7:F8')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('A7:F8')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF3F4F6');

                $ttdRow = $highestRow + 3;
                $sheet->setCellValue('E'.$ttdRow, $namaDesaCamel.', '.Carbon::now()->translatedFormat('d F Y'));

                $sheet->setCellValue('B'.($ttdRow + 1), 'MENGETAHUI,');
                $sheet->setCellValue('B'.($ttdRow + 2), 'SEKRETARIS DESA');
                $sheet->setCellValue('E'.($ttdRow + 1), "KEPALA DESA {$namaDesa}");

                $kades = StrukturDesa::where('kategori', 'kepala_desa')->where('status_aktif', true)->first();
                $sekdes = StrukturDesa::where('kategori', 'sekretaris')->where('status_aktif', true)->first();
                $namaKades = $kades ? $kades->nama : '..........................................';
                $namaSekdes = $sekdes ? $sekdes->nama : '..........................................';

                $ttdRowEnd = $ttdRow + 6;
                $sheet->setCellValue('B'.$ttdRowEnd, $namaSekdes);
                $sheet->setCellValue('E'.$ttdRowEnd, $namaKades);

                $sheet->getStyle('B'.$ttdRowEnd)->getFont()->setBold(true)->setUnderline(true);
                $sheet->getStyle('E'.$ttdRowEnd)->getFont()->setBold(true)->setUnderline(true);

                $sheet->getStyle('B'.$ttdRow.':B'.$ttdRowEnd)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('E'.$ttdRow.':F'.$ttdRowEnd)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->mergeCells('E'.$ttdRow.':F'.$ttdRow);
                $sheet->mergeCells('E'.($ttdRow + 1).':F'.($ttdRow + 1));
                $sheet->mergeCells('E'.$ttdRowEnd.':F'.$ttdRowEnd);
            },
        ];
    }
}
