<?php

namespace App\Services\Administrasi\Buku;

use App\Contracts\BukuAdministrasiInterface;
use App\Models\TanahDiDesa;

class BukuTanahDiDesaService implements BukuAdministrasiInterface
{
    /**
     * Buku Tanah di Desa (A7)
     */
    public function getData(array $filters, bool $isExport)
    {
        $query = TanahDiDesa::query()->orderBy('created_at', 'desc');

        if (! empty($filters['tahun'])) {
            $query->whereYear('created_at', $filters['tahun']);
        }

        if (! empty($filters['search'])) {
            $query->where('nama_pemilik', 'like', "%{$filters['search']}%")
                ->orWhere('keterangan', 'like', "%{$filters['search']}%");
        }

        return $isExport ? $query->get() : $query->paginate(20)->withQueryString();
    }

    public function getQuery(array $filters)
    {
        throw new \Exception('Method getQuery() not implemented for BukuTanahDiDesaService.');
    }
}
