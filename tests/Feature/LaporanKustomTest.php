<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SavedReport;
use App\Models\User;
use App\Services\SaleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\SiapkanPeran;
use Tests\TestCase;

/** Fase 19 poin 3: report builder (sumber data, kolom, filter, pengelompokan, favorit). */
class LaporanKustomTest extends TestCase
{
    use RefreshDatabase, SiapkanPeran;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPeran();
        $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00'));
        $this->admin = $this->buatPengguna(RoleName::Admin, ['name' => 'Admin Toko']);
        $kasir = $this->buatPengguna(RoleName::Kasir, ['name' => 'Kasir Budi']);
        Customer::umum();
        $ayam = Product::factory()->stok(50)->create(['name' => 'Ayam Geprek', 'selling_price' => 10000]);
        $teh = Product::factory()->stok(50)->create(['name' => 'Es Teh', 'selling_price' => 5000]);

        $jual = fn (User $u, Product $p, int $n) => app(SaleService::class)->buat([
            'items' => [['product_id' => $p->id, 'quantity' => (string) $n, 'discount' => '0']], 'discount' => '0', 'payment_method' => 'cash', 'paid_amount' => '1000000',
        ], $u);
        $jual($kasir, $ayam, 3);   // 30.000
        $jual($kasir, $teh, 2);    // 10.000
        $jual($this->admin, $ayam, 1); // 10.000
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00'));
        $jual($kasir, $ayam, 5);   // bulan lalu
        $this->travelTo(CarbonImmutable::parse('2026-11-16 12:00'));
    }

    /** @return Collection<int, array<string, mixed>> baris hasil: label kolom => nilai */
    private function hasil(array $query): Collection
    {
        $response = $this->actingAs($this->admin)->get(route('reports.builder', $query))->assertOk();
        $columns = $response->viewData('columns');

        return collect($response->viewData('rows')->items())->map(fn ($row) => collect($columns)->mapWithKeys(fn ($c) => [$c['label'] => ($c['value'])($row)])->all());
    }

    public function test_kolom_bawaan_periode_dan_filter(): void
    {
        $rows = $this->hasil(['sumber' => 'penjualan']);
        $this->assertCount(3, $rows); // bulan ini saja
        $this->assertSame(['Nomor', 'Waktu', 'Pelanggan', 'Kasir', 'Metode bayar', 'Total'], array_keys($rows[0]));
        $this->assertSame('Tunai', $rows[0]['Metode bayar']);

        $mahal = $this->hasil(['sumber' => 'penjualan', 'kolom' => ['kasir', 'total'], 'kondisi' => [['kolom' => 'total', 'op' => 'gte', 'nilai' => '20000']]]);
        $this->assertSame([['Kasir' => 'Kasir Budi', 'Total' => 30000.0]], $mahal->all());

        $budi = $this->hasil(['sumber' => 'penjualan', 'kolom' => ['kasir'], 'kondisi' => [['kolom' => 'kasir', 'op' => 'like', 'nilai' => 'bud'], ['kolom' => 'kasir', 'op' => 'eq', 'nilai' => '']]]);
        $this->assertCount(2, $budi); // filter tanpa nilai diabaikan
        $this->assertCount(0, $this->hasil(['sumber' => 'penjualan', 'kondisi' => [['kolom' => 'kasir', 'op' => 'like', 'nilai' => 'K%']]])); // % dicari apa adanya

        $this->assertCount(4, $this->hasil(['sumber' => 'penjualan', 'dari' => '2026-10-01', 'sampai' => '2026-11-30']));
    }

    public function test_pengelompokan_menjumlahkan_kolom_angka(): void
    {
        $perKasir = $this->hasil(['sumber' => 'penjualan-item', 'kolom' => ['produk', 'jumlah', 'nilai', 'harga'], 'kelompok' => 'kasir', 'sort' => 'nilai', 'dir' => 'desc']);
        $this->assertSame([
            ['Kasir' => 'Kasir Budi', 'Jumlah baris' => 2, 'Jumlah' => 5.0, 'Rata-rata Harga satuan' => 7500.0, 'Nilai baris' => 40000.0],
            ['Kasir' => 'Admin Toko', 'Jumlah baris' => 1, 'Jumlah' => 1.0, 'Rata-rata Harga satuan' => 10000.0, 'Nilai baris' => 10000.0],
        ], $perKasir->all());

        $perBulan = $this->hasil(['sumber' => 'penjualan', 'kolom' => ['total'], 'kelompok' => '@bulan', 'dari' => '2026-10-01', 'sampai' => '2026-11-30']);
        $this->assertSame(['Oktober 2026', 'November 2026'], $perBulan->pluck('Bulan')->all());
        $this->assertSame([50000.0, 50000.0], $perBulan->pluck('Total')->all());
    }

    public function test_masukan_tidak_valid_dan_sumber_tanpa_izin(): void
    {
        $this->actingAs($this->admin)->get(route('reports.builder', ['sumber' => 'penjualan', 'kolom' => ['tidak_ada']]))
            ->assertRedirect(route('reports.builder', ['sumber' => 'penjualan']))->assertSessionHasErrors('kolom.0');
        $this->get(route('reports.builder', ['sumber' => 'penjualan', 'kondisi' => [['kolom' => 'total', 'op' => 'like', 'nilai' => '5']]]))->assertSessionHasErrors('kondisi.0.op');
        $this->get(route('reports.builder', ['sumber' => 'penjualan', 'kondisi' => [['kolom' => 'total', 'op' => 'gte', 'nilai' => 'abc']]]))->assertSessionHasErrors('kondisi.0.nilai');

        // Akuntan tidak punya izin produk/mutasi stok.
        $akuntan = $this->buatPengguna(RoleName::Akuntan);
        $this->actingAs($akuntan)->get(route('reports.builder', ['sumber' => 'produk']))->assertRedirect(route('reports.builder'))->assertSessionHasErrors('sumber');
        $this->get(route('reports.builder'))->assertOk()->assertDontSee('Produk &amp; stok', false);

        $this->actingAs($this->buatPengguna(RoleName::Kasir))->get(route('reports.builder'))->assertForbidden();
    }

    public function test_favorit_disimpan_dibuka_dan_diekspor_dengan_judulnya(): void
    {
        $definisi = ['sumber' => 'penjualan-item', 'kolom' => ['nilai'], 'kelompok' => 'produk', 'kondisi' => [], 'dari' => '2026-11-01', 'sampai' => '2026-11-16'];
        $this->actingAs($this->admin)->post(route('reports.builder.saved.store'), ['name' => 'Omzet per produk', 'definition' => json_encode($definisi)])->assertRedirect();

        $favorit = SavedReport::sole();
        $this->assertSame(['sumber' => 'penjualan-item', 'kolom' => ['nilai'], 'kelompok' => 'produk', 'kondisi' => []], $favorit->definition);
        $this->get(route('reports.builder.saved.show', $favorit))->assertRedirect(route('reports.builder', $favorit->definition + ['favorit' => $favorit->id]));
        $this->get(route('reports.builder', $favorit->definition + ['favorit' => $favorit->id]))->assertOk()->assertSee('Omzet per produk');

        $response = $this->get(route('reports.builder.export', $favorit->definition + ['favorit' => $favorit->id]))->assertOk();
        $this->assertStringContainsString('omzet-per-produk', $response->headers->get('content-disposition'));
        $data = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $this->assertSame(['Produk', 'Jumlah baris', 'Nilai baris'], $data[0]);
        $this->assertEquals(['Total', 3, 50000], [end($data)[0], end($data)[1], end($data)[2]]);

        $this->actingAs($this->buatPengguna(RoleName::Admin))->get(route('reports.builder.saved.show', $favorit))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('reports.builder.saved.destroy', $favorit))->assertRedirect(route('reports.builder'));
        $this->assertDatabaseCount('saved_reports', 0);
    }
}
