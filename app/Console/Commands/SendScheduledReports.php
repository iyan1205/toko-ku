<?php

namespace App\Console\Commands;

use App\Jobs\SendScheduledReport;
use App\Models\ScheduledReport;
use App\Services\Reports\ScheduledReportService;
use App\Support\QueueHealth;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Kirim laporan terjadwal yang sudah waktunya (routes/console.php, tiap 5 menit). Jadwal berikutnya
 * dihitung lebih dulu supaya tidak terkirim dua kali. Dengan queue worker hidup, pembuatan berkas
 * dan email dikerjakan di latar belakang; tanpa worker, langsung di perintah ini.
 */
class SendScheduledReports extends Command
{
    protected $signature = 'laporan:kirim-terjadwal';

    protected $description = 'Kirim laporan terjadwal (email PDF/Excel) yang sudah waktunya.';

    public function handle(ScheduledReportService $reports): int
    {
        $now = CarbonImmutable::now();
        $queue = QueueHealth::canQueue();
        $count = 0;

        ScheduledReport::query()->with('user')->due($now)->orderBy('next_run_at')->each(function (ScheduledReport $schedule) use ($reports, $now, $queue, &$count) {
            $runAt = CarbonImmutable::parse($schedule->next_run_at);
            $schedule->forceFill(['next_run_at' => $reports->nextRun($schedule, $now)])->save();
            $job = new SendScheduledReport($schedule, $runAt->toDateTimeString());

            if ($queue) {
                dispatch($job);
            } else {
                try {
                    $job->handle($reports);
                } catch (Throwable $e) {
                    $job->failed($e);
                    $this->error("{$schedule->name}: {$e->getMessage()}");
                }
            }
            $count++;
        });

        $this->info("{$count} laporan terjadwal diproses".($queue ? ' lewat queue.' : '.'));

        return self::SUCCESS;
    }
}
