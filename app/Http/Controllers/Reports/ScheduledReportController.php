<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ScheduledReportRequest;
use App\Models\Category;
use App\Models\ScheduledReport;
use App\Models\Warehouse;
use App\Services\Reports\ScheduledReportService;
use App\Support\QueueHealth;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Laporan → Laporan Terjadwal: setiap pengguna mengatur jadwal laporannya sendiri (izin
 * reports.schedules.*). Laporan yang bisa dipilih hanya yang boleh diekspor pengguna itu.
 */
class ScheduledReportController extends Controller
{
    public function __construct(private readonly ScheduledReportService $reports) {}

    public function index(Request $request): View
    {
        return view('reports.schedules.index', [
            'schedules' => ScheduledReport::query()->where('user_id', $request->user()->getKey())->orderBy('name')->get(),
            'catalog' => config('scheduled-reports.reports'),
            'periods' => config('scheduled-reports.periods'),
            'schedulerAlive' => QueueHealth::schedulerAlive(),
            'mailer' => config('mail.default'),
        ]);
    }

    public function create(Request $request): View
    {
        $schedule = new ScheduledReport([
            'report' => $this->reports->catalog($request->user())->keys()->first(),
            'period' => 'yesterday', 'frequency' => 'daily', 'day_of_week' => 1, 'day_of_month' => 1,
            'send_time' => '07:00', 'format' => 'xlsx', 'recipients' => array_filter([$request->user()->email]), 'is_active' => true,
        ]);

        return view('reports.schedules.form', $this->formData($request, $schedule));
    }

    public function store(ScheduledReportRequest $request): RedirectResponse
    {
        $schedule = $this->reports->save($request->user(), $request->scheduleData());

        return redirect()->route('reports.schedules.index')->with('success', "Jadwal \"{$schedule->name}\" disimpan. Kirim berikutnya: {$schedule->next_run_at?->format('d-m-Y H:i')}.");
    }

    public function edit(Request $request, ScheduledReport $scheduledReport): View
    {
        $this->ensureOwner($request, $scheduledReport);

        return view('reports.schedules.form', $this->formData($request, $scheduledReport));
    }

    public function update(ScheduledReportRequest $request, ScheduledReport $scheduledReport): RedirectResponse
    {
        $this->ensureOwner($request, $scheduledReport);
        $this->reports->save($request->user(), $request->scheduleData(), $scheduledReport);

        return redirect()->route('reports.schedules.index')->with('success', "Jadwal \"{$scheduledReport->name}\" diperbarui.");
    }

    public function destroy(Request $request, ScheduledReport $scheduledReport): RedirectResponse
    {
        $this->ensureOwner($request, $scheduledReport);
        $scheduledReport->delete();

        return redirect()->route('reports.schedules.index')->with('success', "Jadwal \"{$scheduledReport->name}\" dihapus.");
    }

    /** Kirim sekarang (uji jadwal): periode dihitung dari saat ini. Langsung, tanpa queue, supaya hasilnya terlihat. */
    public function send(Request $request, ScheduledReport $scheduledReport): RedirectResponse
    {
        $this->ensureOwner($request, $scheduledReport);

        try {
            $this->reports->send($scheduledReport, CarbonImmutable::now());
        } catch (Throwable $e) {
            report($e);
            $this->reports->markFailed($scheduledReport, $e->getMessage());

            return back()->with('error', "Laporan gagal dikirim: {$e->getMessage()}");
        }

        return back()->with('success', 'Laporan dikirim ke '.implode(', ', $scheduledReport->recipients).'.');
    }

    /** Jadwal hanya bisa dilihat dan diubah pembuatnya. */
    private function ensureOwner(Request $request, ScheduledReport $schedule): void
    {
        abort_unless($schedule->user_id === $request->user()->getKey(), 404);
    }

    /** @return array<string, mixed> */
    private function formData(Request $request, ScheduledReport $schedule): array
    {
        $catalog = $this->reports->catalog($request->user());

        return [
            'schedule' => $schedule,
            'catalog' => $catalog,
            'groups' => $catalog->mapWithKeys(fn (array $r, string $key) => [$key => ScheduledReportService::groups($key)])->filter()->all(),
            'periods' => config('scheduled-reports.periods'),
            'gudang' => Warehouse::query()->inCurrentBranch()->ordered()->pluck('name', 'id'),
            'kategori' => Category::query()->orderBy('name')->pluck('name', 'id'),
        ];
    }
}
