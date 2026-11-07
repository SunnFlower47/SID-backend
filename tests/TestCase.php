<?php

namespace Tests;

use DateTime;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use PDO;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        try {
            if (DB::connection()->getDriverName() === 'sqlite') {
                $pdo = DB::connection()->getPdo();
                if ($pdo instanceof PDO && method_exists($pdo, 'sqliteCreateFunction')) {
                    $pdo->sqliteCreateFunction('TIMESTAMPDIFF', function ($unit, $date1, $date2) {
                        if (! $date1 || ! $date2) {
                            return 0;
                        }
                        try {
                            $d1 = new DateTime($date1);
                            $d2 = new DateTime($date2);
                            $diff = $d1->diff($d2);

                            return match (strtoupper((string) $unit)) {
                                'YEAR' => $diff->y,
                                'MONTH' => ($diff->y * 12) + $diff->m,
                                'DAY' => (int) $diff->days,
                                default => $diff->y,
                            };
                        } catch (\Throwable $e) {
                            return 0;
                        }
                    });
                }
            }
        } catch (\Throwable $e) {
            // Ignore if DB connection not yet initialized
        }
    }
}
