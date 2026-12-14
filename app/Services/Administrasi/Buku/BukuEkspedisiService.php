<?php

namespace App\Services\Administrasi\Buku;

use App\Contracts\BukuAdministrasiInterface;
use App\Models\BukuEkspedisi;
use Carbon\Carbon;

class BukuEkspedisiService implements BukuAdministrasiInterface
{
    public function getData(array $filters, bool $isExport)
    {
        $query = BukuEkspedisi::query()->orderBy('tanggal_pengiriman', 'desc');

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $startDate = Carbon::parse($filters['start_date'])->startOfDay();
            $endDate = Carbon::parse($filters['end_date'])->endOfDay();
            $query->whereBetween('tanggal_pengiriman', [$startDate, $endDate]);
        }

        return $isExport ? $query->get() : $query->paginate(50)->withQueryString();
    }

    public function getQuery(array $filters)
    {
        throw new \Exception('Method getQuery() not implemented for BukuEkspedisiService.');
    }
}
