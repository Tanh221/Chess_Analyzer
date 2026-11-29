<?php

namespace App\Jobs;

use App\Models\Analysis;
use App\Services\GameAnalyzer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class AnalyzeGameJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300; // Tối đa 5 phút cho 1 ván dài
    public int $tries = 2;

    public function __construct(public Analysis $analysis) {}

    public function handle(GameAnalyzer $analyzer): void
    {
        $this->analysis->update(['status' => 'running', 'progress' => 0]);
        $analyzer->analyze($this->analysis);
    }

    public function failed(Throwable $exception): void
    {
        $this->analysis->update([
            'status' => 'failed',
            'error' => $exception->getMessage(),
        ]);
    }
}