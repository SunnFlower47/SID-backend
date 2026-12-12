<?php

namespace App\Observers;

use App\Models\Dusun;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\WilayahChangeLog;
use App\Services\Kependudukan\VillageStatisticsService;

class VillageDataObserver
{
    protected $statsService;

    public function __construct(VillageStatisticsService $statsService)
    {
        $this->statsService = $statsService;
    }

    /**
     * Clear statistics when data changes
     */
    public function saved($model)
    {
        $this->statsService->clearStats();

        // If it's a wilayah-related model, clear wilayah cache too
        if (in_array(get_class($model), [
            Dusun::class,
            Rw::class,
            Rt::class,
            WilayahChangeLog::class,
        ])) {
            $this->statsService->clearWilayah();
        }
    }

    public function deleted($model)
    {
        $this->saved($model);
    }

    public function restored($model)
    {
        $this->saved($model);
    }
}
