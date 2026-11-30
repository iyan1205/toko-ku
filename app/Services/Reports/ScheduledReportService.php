<?php

namespace App\Services\Reports;

use App\Exports\LaporanPenjualanExport;
use App\Exports\ListExport;
use App\Models\ScheduledReport;
use App\Models\User;
use App\Notifications\ScheduledReportDelivery;
use App\Reports\LaporanPenjualan;
use App\Support\CurrentBranch;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;

/**
 * Laporan terjadwal: simpan jadwal, hitung waktu kirim berikutnya, buat lampiran dari laporan
 * yang sama dengan menu Laporan (ListExport atau Laporan Penjualan), dan kirim lewat email.
 * Pengiriman dijalankan job SendScheduledReport (perintah laporan:kirim-terjadwal).
 */
class ScheduledReportService
{
    public function __construct(private readonly CurrentBranch $branches) {}

    /**
     * Laporan yang boleh dijadwalkan pengguna ini (punya izin ekspornya).
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function catalog(User $user): Collection
    {
        return collect(config('scheduled-reports.reports'))->filter(fn (array $r) => $user->can($r['permission']));
    }

    /** @return array<string, mixed> */
    public static function definition(string $report): array
    {
        return config("scheduled-reports.reports.{$report}") ?? throw new RuntimeException("Laporan terjadwal tidak dikenal: {$report}");
    }

    /**
     * Pilihan pengelompokan sebuah laporan (kosong bila tidak bisa dikelompokkan).
     *
     * @return array<string, string>
     */
    public static function groups(string $report): array
    {
        $class = self::definition($report)['class'];

        return $class !== null && method_exists($class, 'groups') ? $class::groups() : [];
    }

    /**
     * Rentang data untuk tanggal kirim tertentu.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function range(string $period, CarbonImmutable $runDate): array
    {
        $day = $runDate->startOfDay();
        $yesterday = $day->subDay();

        return match ($period) {
            'today' => [$day, $day],
            'last_7_days' => [$day->subDays(7), $yesterday],
            'last_week' => [$day->subWeek()->startOfWeek(CarbonImmutable::MONDAY), $day->subWeek()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()],
            'this_month' => [$yesterday->startOfMonth(), $yesterday],
            'last_month' => [$day->subMonthNoOverflow()->startOfMonth(), $day->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default => [$yesterday, $yesterday],
        };
    }

    /** Waktu kirim berikutnya setelah $after (zona waktu aplikasi). */
    public function nextRun(ScheduledReport $schedule, CarbonImmutable $after): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $schedule->send_time));
        $at = fn (CarbonImmutable $date) => $date->setTime($hour, $minute);

        $candidate = match ($schedule->frequency) {
            'weekly' => $at($after->startOfDay()->addDays(((int) $schedule->day_of_week - $after->dayOfWeekIso + 7) % 7)),
            'monthly' => $at($after->startOfMonth()->setDay((int) $schedule->day_of_month)),
            default => $at($after->startOfDay()),
        };

        if ($candidate->gt($after)) {
            return $candidate;
        }

        return match ($schedule->frequency) {
            'weekly' => $candidate->addWeek(),
            'monthly' => $at($after->startOfMonth()->addMonthNoOverflow()->setDay((int) $schedule->day_of_month)),
            default => $candidate->addDay(),
        };
    }

    /** @param array<string, mixed> $data data tervalidasi dari ScheduledReportRequest */
    public function save(User $user, array $data, ?ScheduledReport $schedule = null): ScheduledReport
    {
        $schedule ??= new ScheduledReport;
        $schedule->fill(Arr::only($data, ['name', 'report', 'filters', 'period', 'frequency', 'day_of_week', 'day_of_month', 'send_time', 'format', 'recipients', 'is_active']));
        if (! $schedule->exists) {
            $schedule->user_id = $user->getKey();
            // Cabang yang dilihat pembuat saat ini (pilihan topbar) menjadi saringan laporannya.
            $schedule->branch_ids = $this->branches->scopeIds();
        }
        $schedule->next_run_at = $schedule->is_active ? $this->nextRun($schedule, CarbonImmutable::now()) : null;
        $schedule->save();

        return $schedule;
    }

    /**
     * Filter laporan untuk satu pengiriman: filter tersimpan + tanggal dari periode.
     *
     * @return array<string, mixed>
     */
    public function filtersFor(ScheduledReport $schedule, CarbonImmutable $runDate): array
    {
        $definition = self::definition($schedule->report);
        [$from, $to] = self::range($schedule->period, $runDate);
        $filters = array_filter(Arr::only($schedule->filters ?? [], $definition['filters']), fn ($v) => $v !== null && $v !== '');

        return $filters + match ($definition['period']) {
            'range' => ['dari' => $from->toDateString(), 'sampai' => $to->toDateString()],
            'as_of' => ['per' => $to->toDateString()],
            default => [],
        };
    }

    /** Teks periode untuk email, misal "15-11-2026" atau "01-11-2026 s.d. 15-11-2026". */
    public function periodLabel(ScheduledReport $schedule, CarbonImmutable $runDate): string
    {
        $definition = self::definition($schedule->report);
        [$from, $to] = self::range($schedule->period, $runDate);

        return match ($definition['period']) {
            'none' => 'per '.Format::tanggal($runDate),
            'as_of' => 'per '.Format::tanggal($to),
            default => $from->equalTo($to) ? Format::tanggal($from) : Format::tanggal($from).' s.d. '.Format::tanggal($to),
        };
    }

    /**
     * Isi lampiran. Dijalankan dengan saringan cabang jadwal (lihat send()).
     *
     * @return array{name: string, content: string, mime: string, title: string, rows: int|null}
     */
    public function build(ScheduledReport $schedule, CarbonImmutable $runDate): array
    {
        $definition = self::definition($schedule->report);
        $filters = $this->filtersFor($schedule, $runDate);
        $format = in_array($schedule->format, $definition['formats'], true) ? $schedule->format : $definition['formats'][0];
        $mime = $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        if ($definition['class'] === null) {
            [$from, $to] = self::range($schedule->period, $runDate);
            $content = Excel::raw(new LaporanPenjualanExport(new LaporanPenjualan($from->startOfDay(), $to->endOfDay())), ExcelFormat::XLSX);

            return ['name' => 'laporan-penjualan-'.$from->format('Ymd').'-'.$to->format('Ymd').'.xlsx', 'content' => $content,
                'mime' => $mime, 'title' => $definition['label'], 'rows' => null];
        }

        /** @var ListExport $list */
        $list = new ($definition['class'])($filters);
        $content = $format === 'pdf' ? $list->renderPdf()->output() : Excel::raw($list, ExcelFormat::XLSX);

        return ['name' => Str::slug($list->documentTitle()).'-'.$runDate->format('Ymd').'.'.$format, 'content' => $content,
            'mime' => $mime, 'title' => $list->documentTitle(), 'rows' => $list->query()->count()];
    }

    /** Buat lampiran dan kirim ke semua penerima. Gagal = exception (dicatat job). */
    public function send(ScheduledReport $schedule, ?CarbonImmutable $runDate = null): void
    {
        $runDate ??= CarbonImmutable::now();
        $owner = $schedule->user;
        $definition = self::definition($schedule->report);

        if ($owner === null || $owner->trashed() || ! $owner->is_active || ! $owner->can($definition['permission'])) {
            throw new RuntimeException('Pembuat jadwal tidak aktif atau tidak lagi punya izin ekspor laporan ini.');
        }

        $this->branches->restrictTo($schedule->branch_ids);
        try {
            $file = $this->build($schedule, $runDate);
        } finally {
            $this->branches->forgetRestriction();
        }

        Notification::route('mail', $schedule->recipients)
            ->notifyNow(new ScheduledReportDelivery($schedule, $file, $this->periodLabel($schedule, $runDate)));

        $schedule->forceFill(['last_sent_at' => now(), 'last_status' => ScheduledReport::SENT, 'last_error' => null])->save();
    }

    public function markFailed(ScheduledReport $schedule, string $error): void
    {
        $schedule->forceFill(['last_status' => ScheduledReport::FAILED, 'last_error' => mb_substr($error, 0, 1000)])->save();
    }
}
