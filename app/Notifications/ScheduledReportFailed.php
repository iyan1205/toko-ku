<?php

namespace App\Notifications;

use App\Models\ScheduledReport;

/** Ke pembuat laporan terjadwal: laporan gagal dibuat atau dikirim. */
class ScheduledReportFailed extends AppNotification
{
    public function __construct(public ScheduledReport $schedule) {}

    public static function type(): string
    {
        return 'reports.scheduled';
    }

    public function title(): string
    {
        return "Laporan terjadwal gagal dikirim: {$this->schedule->name}";
    }

    public function body(): string
    {
        return 'Penyebab: '.($this->schedule->last_error ?: 'tidak diketahui').'. Periksa pengaturan jadwal dan email, lalu coba Kirim sekarang.';
    }

    public function url(): ?string
    {
        return route('reports.schedules.index');
    }

    public function icon(): string
    {
        return 'exclamation-triangle';
    }
}
