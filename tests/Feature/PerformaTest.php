<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Exports\Pos\SalesExport;
use App\Models\Customer;
use App\Models\Product;
use App\Services\SaleService;
use App\Services\StockService;
use App\Support\Menu;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\SiapkanPeran;
use Tests\TestCase;

/** Fase 19 poin 4: menu tanpa pengecekan Gate per item, pagination cursor, data dummy, index. */
class PerformaTest extends TestCase
{
    use RefreshDatabase, SiapkanPeran;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPeran();
    }

    public function test_menu_dengan_himpunan_izin_sama_dengan_pengecekan_gate(): void
    {
        foreach (RoleName::cases() as $peran) {
            $user = $this->buatPengguna($peran);
            $this->actingAs($user)->get(route('profile.edit'))->assertOk();

            $harapan = [];
            foreach (config('menu') as $group) {
                foreach ($group['items'] as $item) {
                    $induk = ! isset($item['permission']) || $user->canAny((array) $item['permission']);
                    foreach ($item['children'] ?? [$item] as $leaf) {
                        if ($induk && (! isset($leaf['permission']) || $user->canAny((array) $leaf['permission'])) && ($leaf['status'] ?? 'enabled') === 'enabled'
                            && Route::has($leaf['route'] ?? '')) {
                            $harapan[] = $leaf['key'];
                        }
                    }
                }
            }

            $this->assertSame($harapan, Menu::links($user->fresh())->pluck('key')->all(), $peran->value);
        }
    }

    public function test_perubahan_peran_langsung_terbaca_menu(): void
    {
        $user = $this->buatPengguna(RoleName::Kasir);
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertDontSee(route('journals.index'));

        $user->syncRoles([RoleName::Akuntan->value]);
        $this->get(route('profile.edit'))->assertOk()->assertSee(route('journals.index'));
    }

    public function test_mutasi_stok_memakai_pagination_cursor(): void
    {
        $admin = $this->buatPengguna(RoleName::Admin);
        $produk = Product::factory()->create();
        foreach (range(1, 25) as $i) {
            app(StockService::class)->catat($produk, StockMovementType::Adjustment, 1, null, "Uji {$i}", $admin);
        }

        $halaman1 = $this->actingAs($admin)->get(route('stock.movements'))->assertOk();
        $mutasi = $halaman1->viewData('mutasi');
        $this->assertInstanceOf(CursorPaginator::class, $mutasi);
        $this->assertCount(20, $mutasi->items());
        $this->assertSame('Uji 25', $mutasi->items()[0]->note);

        $halaman2 = $this->get($mutasi->nextPageUrl())->assertOk()->viewData('mutasi');
        $this->assertSame(['Uji 5', 'Uji 4', 'Uji 3', 'Uji 2', 'Uji 1'], collect($halaman2->items())->pluck('note')->all());

        $pemilik = $this->buatPengguna(RoleName::Pemilik);
        $this->actingAs($pemilik)->get(route('activity-log.index'))->assertOk();
        $this->assertInstanceOf(CursorPaginator::class, $this->get(route('journals.index'))->assertOk()->viewData('journals'));
    }

    public function test_cursor_kembali_ke_pagination_biasa_untuk_urutan_closure(): void
    {
        $this->assertInstanceOf(CursorPaginator::class, (new SalesExport(['sort' => 'date']))->cursorPaginate());
        $this->assertInstanceOf(LengthAwarePaginator::class, (new SalesExport(['sort' => 'customer']))->cursorPaginate());
    }

    public function test_data_dummy_dibuat_dan_dihapus_tetapi_ditolak_di_production(): void
    {
        $this->artisan('dev:data-dummy', ['--transaksi' => 30, '--produk' => 5, '--mutasi' => true])->assertSuccessful();
        $this->assertDatabaseCount('sales', 30);
        $this->assertDatabaseCount('payments', 30);
        $this->assertGreaterThanOrEqual(30, DB::table('sale_items')->count());
        $this->assertSame(5, Product::query()->where('sku', 'like', 'DUMMY-%')->count());
        $waktu = DB::table('sales')->orderBy('id')->pluck('sold_at')->all();
        $this->assertSame($waktu, collect($waktu)->sort()->values()->all()); // berurutan waktu seperti data nyata

        $this->artisan('dev:data-dummy', ['--hapus' => true])->assertSuccessful();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertDatabaseCount('stock_movements', 0);

        $this->app['env'] = 'production';
        $this->artisan('dev:data-dummy', ['--transaksi' => 1])->assertFailed();
        $this->artisan('dev:benchmark')->assertFailed();
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_laporan_agregat_lebih_dari_satu_halaman_tetap_benar(): void
    {
        $admin = $this->buatPengguna(RoleName::Admin);
        Customer::umum();
        foreach (range(1, 27) as $i) {
            $produk = Product::factory()->stok(5)->create(['name' => sprintf('Produk %02d', $i), 'selling_price' => 1000 * $i]);
            app(SaleService::class)->buat(['items' => [['product_id' => $produk->id, 'quantity' => '1', 'discount' => '0']], 'discount' => '0', 'payment_method' => 'cash', 'paid_amount' => '1000000'], $admin);
        }

        $halaman1 = $this->actingAs($admin)->get(route('reports.gross-profit'))->assertOk();
        $this->assertSame([25, 27], [count($halaman1->viewData('rows')->items()), $halaman1->viewData('rows')->total()]);
        $this->assertSame(378000.0, $halaman1->viewData('totals')['net_sales']); // 1.000 + 2.000 + ... + 27.000

        $halaman2 = $this->get(route('reports.gross-profit', ['page' => 2]))->assertOk()->viewData('rows');
        $this->assertSame(['Produk 02', 'Produk 01'], collect($halaman2->items())->pluck('label')->all());

        // Satu halaman: total dari baris yang sama dengan total dari SQL.
        $perBulan = $this->get(route('reports.gross-profit', ['kelompok' => 'bulan']))->viewData('totals');
        $this->assertEquals(array_diff_key($halaman1->viewData('totals'), ['rows' => 0]), array_diff_key($perBulan, ['rows' => 0]));
    }

    public function test_index_performa_terpasang(): void
    {
        $this->assertTrue(Schema::hasIndex('sales', 'sales_status_sold_at_index'));
        $this->assertTrue(Schema::hasIndex('stock_movements', 'stock_movements_warehouse_id_created_at_index'));
        $this->assertTrue(Schema::hasIndex('journals', 'journals_status_journal_date_index'));
    }
}
