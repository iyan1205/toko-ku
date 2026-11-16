<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\StatusAbsensi;
use App\Models\Absensi;
use App\Models\Employee;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Dashboard\DashboardLayoutService;
use App\Services\Dashboard\DashboardWidgetService;
use App\Services\Pos\CashSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SiapkanPeran;
use Tests\TestCase;

/** Fase 19 poin 1: dashboard per peran dengan widget yang bisa diatur pengguna. */
class DashboardWidgetTest extends TestCase
{
    use RefreshDatabase, SiapkanPeran;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPeran();
    }

    /** @return list<string> kunci widget yang tampil, urut */
    private function widgetDi(TestResponse $response): array
    {
        preg_match_all('/data-widget="([^"]+)"/', $response->assertOk()->getContent(), $m);

        return $m[1];
    }

    public function test_setiap_peran_mendapat_susunan_bawaannya(): void
    {
        $harapan = [
            RoleName::Pemilik->value => ['sales-today', 'gross-profit', 'profit-month', 'cash-bank', 'inventory-value'],
            RoleName::Akuntan->value => ['profit-month', 'receivables', 'payables', 'cash-bank'],
            RoleName::Hrd->value => ['employees', 'leaves', 'attendance-today', 'contracts-expiring'],
            RoleName::StafGudang->value => ['low-stock', 'expiring-lots', 'incoming-transfers', 'inventory-value', 'restock'],
            RoleName::Kasir->value => ['my-session', 'sales-today', 'recent-sales'],
        ];

        foreach ($harapan as $peran => $widget) {
            $user = $this->buatPengguna(RoleName::from($peran));
            $tampil = $this->widgetDi($this->actingAs($user)->get(route('dashboard')));

            $this->assertSame($tampil, app(DashboardLayoutService::class)->defaultFor($user), $peran);
            $this->assertEmpty(array_diff($widget, $tampil), $peran.': '.implode(',', $tampil));
        }

        $kasir = $this->widgetDi($this->actingAs($this->buatPengguna(RoleName::Kasir))->get(route('dashboard')));
        $this->assertNotContains('sales-chart', $kasir);
        $this->assertNotContains('profit-month', $kasir);
    }

    public function test_semua_widget_bisa_ditampilkan_sekaligus(): void
    {
        $owner = $this->buatPengguna(RoleName::Pemilik);
        $semua = array_keys(config('dashboard.widgets'));

        $this->actingAs($owner)->put(route('dashboard.customize.update'), ['widgets' => $semua])->assertRedirect(route('dashboard'));

        $this->assertSame($semua, $this->widgetDi($this->get(route('dashboard'))));
    }

    public function test_pengguna_memilih_dan_mengurutkan_widget_lalu_kembali_ke_bawaan(): void
    {
        $admin = $this->buatPengguna(RoleName::Admin);
        $this->actingAs($admin)->get(route('dashboard.customize'))->assertOk()->assertSee('Produk terlaris')->assertDontSee('Laba bersih bulan ini');

        $this->put(route('dashboard.customize.update'), ['widgets' => ['restock', 'sales-today']])->assertSessionHasNoErrors();
        $this->assertSame(['restock', 'sales-today'], $this->widgetDi($this->get(route('dashboard'))));

        // Widget yang tidak boleh dilihat ditolak.
        $this->put(route('dashboard.customize.update'), ['widgets' => ['sales-today', 'profit-month']])->assertSessionHasErrors('widgets');
        $this->assertSame(['restock', 'sales-today'], app(DashboardLayoutService::class)->layout($admin));

        // Semua dimatikan: pintasan modul.
        $this->put(route('dashboard.customize.update'), ['widgets' => []]);
        $this->get(route('dashboard'))->assertSee('Belum ada widget yang ditampilkan')->assertSee('Absensi');

        $this->delete(route('dashboard.customize.reset'))->assertRedirect(route('dashboard'));
        $this->assertSame(app(DashboardLayoutService::class)->defaultFor($admin), $this->widgetDi($this->get(route('dashboard'))));
    }

    public function test_widget_tersimpan_hilang_bila_hak_aksesnya_dicabut(): void
    {
        $user = $this->buatPengguna(RoleName::Akuntan);
        app(DashboardLayoutService::class)->save($user, ['profit-month', 'cash-bank']);

        $user->syncRoles([RoleName::Kasir->value]);

        $this->assertSame([], app(DashboardLayoutService::class)->layout($user->fresh()));
    }

    public function test_kehadiran_hari_ini_dan_sesi_kasir(): void
    {
        $this->travelTo('2026-11-16 10:00:00');
        $karyawan = Employee::factory()->count(4)->create()->each(function (Employee $e) {
            $e->forceFill(['user_id' => User::factory()->create()->id])->save();
        });
        Employee::factory()->nonaktif()->create();
        Absensi::factory()->create(['user_id' => $karyawan[0]->user_id, 'employee_id' => $karyawan[0]->id]);
        Absensi::factory()->create(['user_id' => $karyawan[1]->user_id, 'employee_id' => $karyawan[1]->id, 'status' => StatusAbsensi::Terlambat]);
        Absensi::factory()->tanpaJam(StatusAbsensi::Sakit)->create(['user_id' => $karyawan[2]->user_id, 'employee_id' => $karyawan[2]->id]);

        $hrd = $this->buatPengguna(RoleName::Hrd);
        $data = app(DashboardWidgetService::class)->data($hrd, 'attendance-today');
        $this->assertSame(4, $data['total']);
        $this->assertSame([1, 1, 1, 0, 1], array_column($data['rows'], 'count'));

        $kasir = $this->buatPengguna(RoleName::Kasir);
        $this->assertSame('Belum dibuka', app(DashboardWidgetService::class)->data($kasir, 'my-session')['value']);
        app(CashSessionService::class)->open($kasir, Warehouse::default(), 5000000);
        $this->actingAs($kasir)->get(route('dashboard'))->assertSee('Uang tunai di laci')->assertSee('Rp 50.000');
    }
}
