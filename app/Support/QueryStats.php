<?php

namespace App\Support;

/**
 * Per-request query counters, filled by the DB listener in AppServiceProvider.
 */
final class QueryStats
{
    public int $count = 0;

    public float $totalMs = 0.0;

    public function record(float $ms): void
    {
        $this->count++;
        $this->totalMs += $ms;
    }
}
