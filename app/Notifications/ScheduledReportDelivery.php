<?php

namespace App\Notifications;

use App\Models\ScheduledReport;
use App\Services\Settings\StoreProfileService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email laporan terjadwal ke daftar penerima (alamat email bebas, bukan hanya pengguna).
 * Dikirim langsung (notifyNow) dari job SendScheduledReport, jadi tidak diantrekan lagi.
 */
class ScheduledReportDelivery extends Notification
{
    /** @param array{name: string, content: string, mime: string, title: string, rows: int|null} $file */
    public function __construct(
        public ScheduledReport $schedule,
        public array $file,
        public string $period,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $store = app(StoreProfileService::class)->ambil()['nama_toko'];

        return (new MailMessage)
            ->subject("{$this->file['title']} · {$this->period}")
            ->greeting('Halo,')
            ->line("Terlampir {$this->file['title']} {$store} untuk {$this->period}.")
            ->when($this->file['rows'] !== null, fn (MailMessage $m) => $m->line('Jumlah baris: '.number_format($this->file['rows'], 0, ',', '.').'.'))
            ->line("Laporan terjadwal \"{$this->schedule->name}\" ({$this->schedule->scheduleLabel()}), dibuat oleh {$this->schedule->user?->name}.")
            ->attachData($this->file['content'], $this->file['name'], ['mime' => $this->file['mime']])
            ->salutation('Salam, '.config('app.name'));
    }
}
