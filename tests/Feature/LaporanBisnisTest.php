<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Pos\CashSessionService;
use App\Services\Pos\SaleReturnService;
use App\Services\PurchaseService;
use App\Services\Purchasing\PurchaseReturnService;
use App\Services\SaleService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\SiapkanPeran;
use Tests\TestCase;

/** Fase 19: Laporan Pembelian, Laba Kotor, dan Kinerja Kasir. */
class LaporanBisnisTest extends TestCase
{
    use RefreshDatabase, SiapkanPeran;

    private User $admin;

    private User $kasir;

    private Product $ayam;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPeran();
        $this->travelTo(CarbonImmutable::parse('2026-11-10 09:00'));
        $this->admin = $this->buatPengguna(RoleName::Admin);
        $this->kasir = $this->buatPengguna(RoleName::Kasir);
        $makanan = Category::factory()->create(['name' => 'Makanan']);
        $minuman = Category::factory()->create(['name' => 'Minuman']);
        $this->ayam = Product::factory()->stok(20)->create(['name' => 'Ayam Geprek', 'sku' => 'AYM', 'selling_price' => 10000, 'purchase_price' => 6000, 'category_id' => $makanan->id]);
        $this->teh = Product::factory()->stok(20)->create(['name' => 'Es Teh', 'sku' => 'TEH', 'selling_price' => 5000, 'purchase_price' => 1000, 'category_id' => $minuman->id]);
        Customer::umum();
    }

    /** 2 Ayam (20.000) + 1 Teh (5.000), diskon transaksi 2.500 -> 22.500: bagian ayam 18.000, teh 4.500. */
    private function jual(?User $kasir = null): Sale
    {
        $this->actingAs($kasir ?? $this->kasir)->postJson(route('sales.store'), [
            'customer_id' => null,
            'items' => [
                ['product_id' => $this->ayam->id, 'quantity' => '2', 'discount' => '0'],
                ['product_id' => $this->teh->id, 'quantity' => '1', 'discount' => '0'],
            ],
            'discount' => '2500',
            'payments' => [['method' => 'cash', 'amount' => '22500']],
        ])->assertCreated();

        return Sale::with('items')->latest('id')->firstOrFail();
    }

    private function returAyam(Sale $sale, string $jumlah = '1'): void
    {
        $item = $sale->items->firstWhere('product_id', $this->ayam->id);
        app(SaleReturnService::class)->create($sale, ['reason' => 'Kurang matang', 'items' => [$item->id => $jumlah]], $this->admin, approve: true);
    }

    /** @return Collection<string, mixed> baris laporan: label => baris */
    private function baris(string $route, array $query = [], ?User $user = null): Collection
    {
        $response = $this->actingAs($user ?? $this->admin)->get(route($route, $query))->assertOk();
        $list = $response->viewData('list');

        return collect($response->viewData('rows')->items())->keyBy(fn ($row) => method_exists($list, 'label') ? $list->label($row) : $row->name);
    }

    public function test_laba_kotor_membagi_diskon_transaksi_dan_mengurangi_retur_serta_penjualan_batal(): void
    {
        $sale = $this->jual();
        $this->returAyam($sale);
        app(SaleService::class)->batalkan($this->jual(), 'Salah input', $this->admin);

        $ayam = $sale->items->firstWhere('product_id', $this->ayam->id);
        $teh = $sale->items->firstWhere('product_id', $this->teh->id);
        $hppAyam = (float) $ayam->cost_price;
        $this->assertGreaterThan(0, $hppAyam);

        $rows = $this->baris('reports.gross-profit');
        $this->assertEquals([18000.0, 9000.0, 9000.0, 1.0], [(float) $rows['Ayam Geprek']->sales_value, (float) $rows['Ayam Geprek']->return_value, (float) $rows['Ayam Geprek']->net_sales, (float) $rows['Ayam Geprek']->qty]);
        $this->assertEqualsWithDelta($hppAyam, (float) $rows['Ayam Geprek']->cost, 0.01); // 2 terjual - 1 retur
        $this->assertEqualsWithDelta(4500 - (float) $teh->cost_price, (float) $rows['Es Teh']->gross_profit, 0.01);

        // Pengelompokan lain menghasilkan total yang sama.
        $total = $this->get(route('reports.gross-profit'))->viewData('totals');
        $this->assertSame(13500.0, $total['net_sales']);
        foreach (['kategori' => 'Makanan', 'kasir' => $this->kasir->name, 'tanggal' => Format::tanggal('2026-11-10'), 'bulan' => 'November 2026'] as $kelompok => $label) {
            $response = $this->get(route('reports.gross-profit', ['kelompok' => $kelompok]))->assertOk()->assertSee($label);
            $this->assertSame(array_diff_key($total, ['rows' => 0]), array_diff_key($response->viewData('totals'), ['rows' => 0]), $kelompok);
        }

        // Saringan kategori & periode di luar transaksi.
        $this->assertSame(['Es Teh'], $this->baris('reports.gross-profit', ['kategori' => $this->teh->category_id])->keys()->all());
        $this->assertCount(0, $this->baris('reports.gross-profit', ['dari' => '2026-10-01', 'sampai' => '2026-10-31']));
    }

    public function test_retur_dihitung_pada_tanggal_disetujui_dan_pajak_tidak_masuk_penjualan(): void
    {
        setting(['tax.enabled' => true, 'tax.rate' => 11, 'tax.inclusive' => true]);
        $sale = $this->jual();
        $this->assertGreaterThan(0, (float) $sale->tax);

        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00'));
        $this->returAyam($sale);

        $november = $this->baris('reports.gross-profit', ['dari' => '2026-11-01', 'sampai' => '2026-11-30']);
        $this->assertEqualsWithDelta(18000 * (22500 - (float) $sale->tax) / 22500, (float) $november['Ayam Geprek']->sales_value, 0.01);
        $this->assertSame(0.0, (float) $november['Ayam Geprek']->return_value);

        $desember = $this->baris('reports.gross-profit', ['dari' => '2026-12-01', 'sampai' => '2026-12-31']);
        $this->assertEqualsWithDelta(-9000 * (22500 - (float) $sale->tax) / 22500, (float) $desember['Ayam Geprek']->net_sales, 0.01);
    }

    public function test_laporan_pembelian_membagi_diskon_dan_biaya_lain_per_baris_dan_mengurangi_retur(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'PT Sumber Rejeki']);
        $beli = fn (array $ubah = []) => app(PurchaseService::class)->buat(array_merge([
            'supplier_id' => $supplier->id, 'supplier_invoice_number' => 'INV-'.fake()->unique()->numerify('###'), 'purchase_date' => '2026-11-10', 'due_date' => '2026-12-10',
            'items' => [
                ['product_id' => $this->ayam->id, 'quantity' => '10', 'unit_price' => '8000', 'discount' => '0'],
                ['product_id' => $this->teh->id, 'quantity' => '5', 'unit_price' => '3000', 'discount' => '500'],
            ],
            'discount' => '1000', 'tax' => '0', 'other_cost' => '2000', 'paid_amount' => '0', 'payment_method' => 'cash', 'update_cost' => '0',
        ], $ubah), $this->admin);

        // Subtotal baris 80.000 + 14.500 = 94.500; total 95.500 dibagi sebanding nilai baris.
        $faktur = $beli();
        app(PurchaseReturnService::class)->create($faktur, [
            'warehouse_id' => Warehouse::default()->id, 'return_date' => '2026-11-12', 'reason' => 'Rusak',
            'items' => [$faktur->items->firstWhere('product_id', $this->ayam->id)->id => '2'],
        ], $this->admin, approve: true);
        app(PurchaseService::class)->batalkan($beli(), 'Faktur dobel', $this->admin);

        $perSupplier = $this->baris('reports.purchases');
        $baris = $perSupplier['PT Sumber Rejeki'];
        $this->assertEquals([95500.0, 16000.0, 79500.0, 1], [round((float) $baris->purchase_value, 2), (float) $baris->return_value, round((float) $baris->net_value, 2), (int) $baris->documents]);

        $perProduk = $this->baris('reports.purchases', ['kelompok' => 'produk']);
        $this->assertEqualsWithDelta(80000 * 95500 / 94500, (float) $perProduk['Ayam Geprek']->purchase_value, 0.01);
        $this->assertEquals([10.0, 2.0], [(float) $perProduk['Ayam Geprek']->qty, (float) $perProduk['Ayam Geprek']->returned_qty]);
        $this->assertEqualsWithDelta(14500 * 95500 / 94500, (float) $perProduk['Es Teh']->purchase_value, 0.01);

        $totals = $this->get(route('reports.purchases', ['kelompok' => 'bulan']))->assertSee('November 2026')->viewData('totals');
        $this->assertEquals(79500.0, $totals['net_value']);

        // Faktur di hari terakhir periode ikut terhitung.
        $this->assertCount(1, $this->baris('reports.purchases', ['dari' => '2026-11-10', 'sampai' => '2026-11-10']));
    }

    public function test_kinerja_kasir_menghitung_transaksi_batal_retur_dan_selisih_kas(): void
    {
        $sessions = app(CashSessionService::class);
        $sesi = $sessions->open($this->kasir, Warehouse::default(), 10000000); // modal Rp 100.000
        $sale = $this->jual();
        $this->jual();
        app(SaleService::class)->batalkan($this->jual(), 'Salah input', $this->admin);
        $this->returAyam($sale);
        $sessions->close($sesi->fresh(), 14250000, null, $this->kasir); // seharusnya 145.000, kurang 2.500

        $rows = $this->baris('reports.cashiers');
        $kasir = $rows[$this->kasir->name];
        $this->assertEquals([2, 45000.0, 5000.0, 1, 22500.0, 9000.0, 1, 1, -2500.0], [
            (int) $kasir->transactions, (float) $kasir->sales_total, (float) $kasir->discount_total, (int) $kasir->void_count,
            (float) $kasir->void_total, (float) $kasir->return_total, (int) $kasir->sessions, (int) $kasir->sessions_with_difference, (float) $kasir->cash_difference,
        ]);
        $this->assertArrayNotHasKey($this->admin->name, $rows->all()); // admin tidak berjualan

        $this->get(route('reports.cashiers', ['dari' => '2026-11-11']))->assertOk()->assertSee('Tidak ada aktivitas kasir');
    }

    public function test_ekspor_excel_memuat_baris_total(): void
    {
        $this->jual();

        $response = $this->actingAs($this->admin)->get(route('reports.gross-profit.export', ['kelompok' => 'kategori']))->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $data = $sheet->toArray();
        $this->assertSame(['Kategori', 'Penjualan', 'Retur', 'Penjualan Bersih', 'HPP', 'Laba Kotor', 'Margin (%)'], $data[0]);
        $this->assertSame('Total', end($data)[0]);
        $this->assertEquals(22500, end($data)[1]);

        $this->get(route('reports.cashiers.export', ['format' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('reports.purchases.export'))->assertOk();
    }

    public function test_hak_akses_per_laporan(): void
    {
        $this->actingAs($this->kasir)->get(route('reports.gross-profit'))->assertForbidden();
        $this->actingAs($this->kasir)->get(route('reports.cashiers.export'))->assertForbidden();

        $purchasing = $this->buatPengguna(RoleName::Purchasing);
        $this->actingAs($purchasing)->get(route('reports.purchases'))->assertOk();
        $this->actingAs($purchasing)->get(route('reports.gross-profit'))->assertForbidden();

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertSee(route('reports.purchases'))->assertSee(route('reports.gross-profit'))->assertSee(route('reports.cashiers'));
    }
}
