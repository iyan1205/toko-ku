<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Jobs\SendScheduledReport;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ScheduledReport;
use App\Models\User;
use App\Notifications\ScheduledReportDelivery;
use App\Notifications\ScheduledReportFailed;
use App\Services\Reports\ScheduledReportService;
use App\Services\SaleService;
use App\Support\QueueHealth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\SiapkanPeran;
use Tests\TestCase;

/** Fase 19 poin 2: laporan terjadwal dikirim lewat email harian/mingguan/bulanan dalam PDF/Excel. */
class LaporanTerjadwalTest extends TestCase
{
    use RefreshDatabase, SiapkanPeran;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPeran();
        $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00')); // Senin
        $this->admin = $this->buatPengguna(RoleName::Admin, ['email' => 'admin@toko.test']);
    }

    /** @return array<string, mixed> */
    private function isian(array $ubah = []): array
    {
        return array_merge([
            'name' => 'Laba kotor harian', 'report' => 'laba-kotor', 'groups' => ['laba-kotor' => 'kategori', 'pembelian' => 'supplier'],
            'period' => 'yesterday', 'frequency' => 'daily', 'day_of_week' => '1', 'day_of_month' => '1', 'send_time' => '07:00',
            'format' => 'xlsx', 'recipients_text' => "Pemilik@Toko.test, akuntan@toko.test\nakuntan@toko.test", 'is_active' => '1',
        ], $ubah);
    }

    private function jadwal(array $ubah = [], ?User $user = null): ScheduledReport
    {
        $this->actingAs($user ?? $this->admin)->post(route('reports.schedules.store'), $this->isian($ubah))->assertSessionHasNoErrors();

        return ScheduledReport::latest('id')->firstOrFail();
    }

    public function test_membuat_jadwal_menyimpan_filter_penerima_dan_waktu_kirim_berikutnya(): void
    {
        $this->actingAs($this->admin)->get(route('reports.schedules.create'))->assertOk()->assertSee('Laba Kotor')->assertSee('admin@toko.test');

        $jadwal = $this->jadwal();

        $this->assertSame(['kelompok' => 'kategori'], $jadwal->filters);
        $this->assertSame(['pemilik@toko.test', 'akuntan@toko.test'], $jadwal->recipients);
        $this->assertSame('2026-11-17 07:00:00', $jadwal->next_run_at->toDateTimeString()); // jam 07.00 hari ini sudah lewat
        $this->get(route('reports.schedules.index'))->assertOk()->assertSee('Laba kotor harian')->assertSee('Setiap hari pukul 07:00');
    }

    public function test_validasi_laporan_format_pengelompokan_dan_email(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('reports.schedules.store'), $this->isian(['report' => 'penjualan', 'format' => 'pdf']))->assertSessionHasErrors('format');
        $this->post(route('reports.schedules.store'), $this->isian(['groups' => ['laba-kotor' => 'supplier']]))->assertSessionHasErrors('groups');
        $this->post(route('reports.schedules.store'), $this->isian(['recipients_text' => 'bukan-email']))->assertSessionHasErrors('recipients_text');
        $this->post(route('reports.schedules.store'), $this->isian(['frequency' => 'monthly', 'day_of_month' => '31']))->assertSessionHasErrors('day_of_month');

        // Purchasing hanya boleh mengekspor laporan pembelian.
        $purchasing = $this->buatPengguna(RoleName::Purchasing);
        $purchasing->givePermissionTo('reports.schedules.view', 'reports.schedules.create');
        $this->actingAs($purchasing)->post(route('reports.schedules.store'), $this->isian())->assertSessionHasErrors('report');
        $this->assertDatabaseCount('scheduled_reports', 0);
    }

    public function test_waktu_kirim_berikutnya_dan_periode_data(): void
    {
        $service = app(ScheduledReportService::class);
        $now = CarbonImmutable::parse('2026-11-16 10:00'); // Senin
        $jadwal = fn (array $a) => new ScheduledReport($a + ['send_time' => '07:00']);

        $this->assertSame('2026-11-16 12:00:00', $service->nextRun($jadwal(['frequency' => 'daily', 'send_time' => '12:00']), $now)->toDateTimeString());
        $this->assertSame('2026-11-23 07:00:00', $service->nextRun($jadwal(['frequency' => 'weekly', 'day_of_week' => 1]), $now)->toDateTimeString());
        $this->assertSame('2026-11-20 07:00:00', $service->nextRun($jadwal(['frequency' => 'weekly', 'day_of_week' => 5]), $now)->toDateTimeString());
        $this->assertSame('2026-12-01 07:00:00', $service->nextRun($jadwal(['frequency' => 'monthly', 'day_of_month' => 1]), $now)->toDateTimeString());
        $this->assertSame('2026-11-28 07:00:00', $service->nextRun($jadwal(['frequency' => 'monthly', 'day_of_month' => 28]), $now)->toDateTimeString());

        $periode = fn (string $p, string $tanggal) => array_map(fn ($d) => $d->toDateString(), ScheduledReportService::range($p, CarbonImmutable::parse($tanggal)));
        $this->assertSame(['2026-11-15', '2026-11-15'], $periode('yesterday', '2026-11-16'));
        $this->assertSame(['2026-11-09', '2026-11-15'], $periode('last_week', '2026-11-16'));
        $this->assertSame(['2026-11-09', '2026-11-15'], $periode('last_7_days', '2026-11-16'));
        $this->assertSame(['2026-10-01', '2026-10-31'], $periode('this_month', '2026-11-01')); // tanggal 1: bulan lalu penuh
        $this->assertSame(['2026-10-01', '2026-10-31'], $periode('last_month', '2026-11-16'));
    }

    public function test_perintah_terjadwal_mengirim_lampiran_dan_memajukan_jadwal(): void
    {
        Notification::fake();
        Customer::umum();
        $produk = Product::factory()->stok(10)->create(['selling_price' => 10000]);
        $this->travelTo(CarbonImmutable::parse('2026-11-16 15:00'));
        app(SaleService::class)->buat(['items' => [['product_id' => $produk->id, 'quantity' => '2', 'discount' => '0']], 'discount' => '0', 'payment_method' => 'cash', 'paid_amount' => '20000'], $this->admin);

        $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00'));
        $excel = $this->jadwal();
        $pdf = $this->jadwal(['name' => 'Kasir PDF', 'report' => 'kinerja-kasir', 'format' => 'pdf', 'send_time' => '07:30']);
        $penjualan = $this->jadwal(['name' => 'Penjualan', 'report' => 'penjualan', 'send_time' => '08:00', 'is_active' => '0']);

        $this->travelTo(CarbonImmutable::parse('2026-11-17 07:32'));
        $this->artisan('laporan:kirim-terjadwal')->assertSuccessful();

        Notification::assertSentOnDemandTimes(ScheduledReportDelivery::class, 2);
        Notification::assertSentOnDemand(ScheduledReportDelivery::class, function (ScheduledReportDelivery $n, array $channels, AnonymousNotifiable $to) use ($excel) {
            $mail = $n->toMail($to);

            return $n->schedule->is($excel) && $to->routes['mail'] === ['pemilik@toko.test', 'akuntan@toko.test']
                && $n->period === '16-11-2026' && $n->file['rows'] === 1 && str_ends_with($n->file['name'], '.xlsx')
                && str_contains($mail->subject, 'Laba Kotor per Kategori') && count($mail->rawAttachments) === 1;
        });
        Notification::assertSentOnDemand(ScheduledReportDelivery::class, fn (ScheduledReportDelivery $n) => $n->schedule->is($pdf) && str_starts_with($n->file['content'], '%PDF'));

        $this->assertSame(ScheduledReport::SENT, $excel->fresh()->last_status);
        $this->assertSame('2026-11-18 07:00:00', $excel->fresh()->next_run_at->toDateTimeString());
        $this->assertNull($penjualan->fresh()->next_run_at); // nonaktif

        // Dijalankan lagi pada menit berikutnya: tidak terkirim dua kali.
        $this->artisan('laporan:kirim-terjadwal')->assertSuccessful();
        Notification::assertSentOnDemandTimes(ScheduledReportDelivery::class, 2);
    }

    public function test_dengan_queue_worker_hidup_pengiriman_lewat_job(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $jadwal = $this->jadwal();

        $this->travelTo(CarbonImmutable::parse('2026-11-17 07:01'));
        Cache::put(QueueHealth::WORKER_KEY, now()->toIso8601String()); // worker baru saja memberi tanda hidup
        $this->artisan('laporan:kirim-terjadwal')->assertSuccessful();

        Queue::assertPushed(SendScheduledReport::class, fn (SendScheduledReport $job) => $job->schedule->is($jadwal) && $job->runAt === '2026-11-17 07:00:00');
    }

    public function test_pembuat_tanpa_izin_ekspor_membuat_pengiriman_gagal_dan_diberi_tahu(): void
    {
        Notification::fake();
        $jadwal = $this->jadwal();
        $this->admin->syncRoles([RoleName::Kasir->value]);
        $this->admin->givePermissionTo('reports.schedules.view');

        $this->travelTo(CarbonImmutable::parse('2026-11-17 07:01'));
        $this->artisan('laporan:kirim-terjadwal')->assertSuccessful();

        Notification::assertNothingSentTo(new AnonymousNotifiable);
        Notification::assertSentTo($this->admin, ScheduledReportFailed::class);
        $this->assertSame(ScheduledReport::FAILED, $jadwal->fresh()->last_status);
        $this->assertStringContainsString('tidak lagi punya izin', $jadwal->fresh()->last_error);
    }

    public function test_hanya_pembuat_yang_bisa_mengubah_mengirim_dan_menghapus(): void
    {
        Notification::fake();
        $jadwal = $this->jadwal();
        $lain = $this->buatPengguna(RoleName::Admin);

        $this->actingAs($lain)->get(route('reports.schedules.edit', $jadwal))->assertNotFound();
        $this->actingAs($lain)->post(route('reports.schedules.send', $jadwal))->assertNotFound();
        $this->actingAs($lain)->delete(route('reports.schedules.destroy', $jadwal))->assertNotFound();
        $this->actingAs($lain)->get(route('reports.schedules.index'))->assertDontSee('Laba kotor harian');

        $this->actingAs($this->admin)->post(route('reports.schedules.send', $jadwal))->assertSessionHas('success');
        Notification::assertSentOnDemandTimes(ScheduledReportDelivery::class, 1);

        $this->put(route('reports.schedules.update', $jadwal), $this->isian(['name' => 'Mingguan', 'frequency' => 'weekly', 'day_of_week' => '5']))->assertSessionHasNoErrors();
        $this->assertSame('2026-11-20 07:00:00', $jadwal->fresh()->next_run_at->toDateTimeString());

        $this->delete(route('reports.schedules.destroy', $jadwal))->assertRedirect(route('reports.schedules.index'));
        $this->assertDatabaseCount('scheduled_reports', 0);
        $this->actingAs($this->buatPengguna(RoleName::Kasir))->get(route('reports.schedules.index'))->assertForbidden();
    }
}
