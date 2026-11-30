<?php

namespace App\Jobs;

use App\Models\ScheduledReport;
use App\Notifications\ScheduledReportFailed;
use App\Services\Reports\ScheduledReportService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Buat dan kirim satu laporan terjadwal. $runAt = waktu jadwal (bukan waktu job berjalan), supaya
 * periode datanya tetap benar walau antrean terlambat. Gagal: dicatat di jadwal dan pembuat diberi tahu.
 */
class SendScheduledReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public ScheduledReport $schedule, public string $runAt) {}

    public function handle(ScheduledReportService $reports): void
    {
        $reports->send($this->schedule, CarbonImmutable::parse($this->runAt));
    }

    public function failed(?Throwable $e): void
    {
        app(ScheduledReportService::class)->markFailed($this->schedule, (string) $e?->getMessage());
        $this->schedule->user?->notify(new ScheduledReportFailed($this->schedule->fresh()));
    }
}
