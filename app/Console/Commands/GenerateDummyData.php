<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\PurchaseStatus;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Data dummy besar untuk uji performa (Fase 19): penjualan + baris + pembayaran (+ mutasi stok)
 * dengan insert massal, tanpa jurnal dan tanpa mengubah stok. Semua nomor berawalan DUMMY-
 * supaya bisa dihapus lagi dengan --hapus. Ditolak di APP_ENV=production.
 *
 *   php artisan dev:data-dummy --transaksi=1000000 --mutasi
 *   php artisan dev:data-dummy --hapus
 */
class GenerateDummyData extends Command
{
    protected $signature = 'dev:data-dummy
        {--transaksi=100000 : Jumlah transaksi penjualan}
        {--hari=365 : Rentang hari ke belakang dari hari ini}
        {--produk=300 : Jumlah produk dummy}
        {--mutasi : Buat juga baris mutasi stok (sale) untuk setiap baris penjualan}
        {--hapus : Hapus semua data dummy}';

    protected $description = 'Buat (atau hapus) data dummy besar untuk uji performa. Tidak bisa dijalankan di production.';

    private const PREFIX = 'DUMMY-';

    private const CHUNK = 1000;

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Data dummy tidak boleh dibuat di production.');

            return self::FAILURE;
        }

        DB::connection()->disableQueryLog();

        return $this->option('hapus') ? $this->purge() : $this->generate();
    }

    private function generate(): int
    {
        $total = max(1, (int) $this->option('transaksi'));
        $days = max(1, (int) $this->option('hari'));
        $warehouse = Warehouse::default();
        $customer = Customer::umum();
        $cashiers = $this->cashiers();
        $products = $this->products((int) $this->option('produk'));
        $withMovements = (bool) $this->option('mutasi');
        $start = (int) (DB::table('sales')->where('number', 'like', self::PREFIX.'%')->count());
        $from = now()->subDays($days)->getTimestamp();
        $span = max(1, now()->getTimestamp() - $from);

        $this->info("Membuat {$total} transaksi dummy ({$products->count()} produk, {$cashiers->count()} kasir)...");
        $bar = $this->output->createProgressBar($total);
        $started = microtime(true);

        for ($done = 0; $done < $total; $done += self::CHUNK) {
            $size = min(self::CHUNK, $total - $done);
            DB::transaction(function () use ($size, $start, $done, $total, $from, $span, $products, $cashiers, $customer, $warehouse, $withMovements) {
                $sales = [];
                $lines = [];
                for ($i = 0; $i < $size; $i++) {
                    $number = self::PREFIX.str_pad((string) ($start + $done + $i + 1), 8, '0', STR_PAD_LEFT);
                    // Berurutan waktu seperti data nyata (id naik = waktu naik), dengan sedikit acak.
                    $soldAt = date('Y-m-d H:i:s', $from + intdiv($span * ($done + $i), $total) + random_int(0, 59));
                    $items = [];
                    $subtotal = 0;
                    foreach ((array) array_rand($products->all(), random_int(1, 3)) as $index) {
                        $p = $products[$index];
                        $qty = random_int(1, 3);
                        $items[] = ['p' => $p, 'qty' => $qty];
                        $subtotal += $qty * (int) $p->selling_price;
                    }
                    $voided = random_int(1, 100) <= 3;
                    $method = random_int(1, 100) <= 70 ? PaymentMethod::Cash->value : PaymentMethod::Qris->value;
                    $sales[$number] = [
                        'number' => $number, 'customer_id' => $customer->id, 'user_id' => $cashiers->random()->id, 'sold_at' => $soldAt,
                        'subtotal' => $subtotal, 'item_discount' => 0, 'discount' => 0, 'grand_total' => $subtotal, 'paid_amount' => $subtotal,
                        'initial_paid_amount' => $subtotal, 'balance' => 0, 'tendered_amount' => $subtotal, 'change_amount' => 0,
                        'payment_method' => $method, 'payment_status' => 'paid',
                        'status' => $voided ? PurchaseStatus::Voided->value : PurchaseStatus::Completed->value, 'voided_at' => $voided ? $soldAt : null,
                        'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id, 'tax_rate' => 0, 'tax_inclusive' => false, 'tax' => 0,
                        'returned_amount' => 0, 'created_at' => $soldAt, 'updated_at' => $soldAt,
                    ];
                    $lines[$number] = $items;
                }

                foreach (array_chunk(array_values($sales), 500) as $chunk) {
                    DB::table('sales')->insert($chunk);
                }
                $ids = DB::table('sales')->whereIn('number', array_keys($sales))->pluck('id', 'number');

                $items = [];
                $payments = [];
                $movements = [];
                foreach ($lines as $number => $saleItems) {
                    $sale = $sales[$number];
                    foreach ($saleItems as $line) {
                        $p = $line['p'];
                        $items[] = [
                            'sale_id' => $ids[$number], 'product_id' => $p->id, 'product_name' => $p->name, 'sku' => $p->sku, 'unit_name' => 'pcs',
                            'quantity' => $line['qty'], 'unit_price' => $p->selling_price, 'cost_price' => $p->purchase_price, 'discount' => 0,
                            'line_total' => $line['qty'] * (int) $p->selling_price, 'returned_quantity' => 0,
                            'created_at' => $sale['sold_at'], 'updated_at' => $sale['sold_at'],
                        ];
                        if ($withMovements && $sale['status'] === PurchaseStatus::Completed->value) {
                            $movements[] = [
                                'product_id' => $p->id, 'warehouse_id' => $sale['warehouse_id'], 'branch_id' => $sale['branch_id'],
                                'type' => StockMovementType::Sale->value, 'reference_type' => 'sale', 'reference_id' => $ids[$number],
                                'quantity' => -$line['qty'], 'stock_before' => 0, 'stock_after' => 0, 'unit_cost' => $p->purchase_price,
                                'total_cost' => -$line['qty'] * (int) $p->purchase_price, 'user_id' => $sale['user_id'], 'created_at' => $sale['sold_at'],
                            ];
                        }
                    }
                    $payments[] = [
                        'number' => 'DUMMY-PAY-'.substr($number, strlen(self::PREFIX)), 'payable_type' => 'sale', 'payable_id' => $ids[$number],
                        'amount' => $sale['grand_total'], 'method' => $sale['payment_method'], 'paid_at' => $sale['sold_at'], 'user_id' => $sale['user_id'],
                        'branch_id' => $sale['branch_id'], 'voided_at' => $sale['voided_at'], 'created_at' => $sale['sold_at'], 'updated_at' => $sale['sold_at'],
                    ];
                }
                foreach (array_chunk($items, 500) as $chunk) {
                    DB::table('sale_items')->insert($chunk);
                }
                foreach (array_chunk($payments, 500) as $chunk) {
                    DB::table('payments')->insert($chunk);
                }
                foreach (array_chunk($movements, 500) as $chunk) {
                    DB::table('stock_movements')->insert($chunk);
                }
            });
            $bar->advance($size);
        }

        $bar->finish();
        $this->newLine();
        $this->info(sprintf('Selesai dalam %.1f detik. Hapus lagi dengan: php artisan dev:data-dummy --hapus', microtime(true) - $started));

        return self::SUCCESS;
    }

    private function purge(): int
    {
        $count = 0;
        DB::table('sales')->where('number', 'like', self::PREFIX.'%')->select('id')->orderBy('id')->chunkById(5000, function ($rows) use (&$count) {
            $ids = $rows->pluck('id')->all();
            DB::transaction(function () use ($ids) {
                DB::table('stock_movements')->where('reference_type', 'sale')->whereIn('reference_id', $ids)->where('stock_before', 0)->where('stock_after', 0)->delete();
                DB::table('payments')->where('payable_type', 'sale')->whereIn('payable_id', $ids)->where('number', 'like', 'DUMMY-PAY-%')->delete();
                DB::table('sale_items')->whereIn('sale_id', $ids)->delete();
                DB::table('sales')->whereIn('id', $ids)->delete();
            });
            $count += count($ids);
        });
        $this->info("{$count} transaksi dummy dihapus. Produk & kasir dummy (berawalan DUMMY-/Kasir Dummy) tetap ada.");

        return self::SUCCESS;
    }

    /** @return Collection<int, User> */
    private function cashiers(): Collection
    {
        $cashiers = User::role(RoleName::Kasir->value)->get(['id']);
        for ($i = $cashiers->count(); $i < 5; $i++) {
            $user = User::query()->forceCreate([
                'name' => 'Kasir Dummy '.($i + 1), 'email' => 'kasir-dummy-'.($i + 1).'@contoh.test',
                'password' => Hash::make(str()->random(32)), 'is_active' => true,
            ]);
            $user->assignRole(RoleName::Kasir->value);
            $cashiers->push($user);
        }

        return $cashiers;
    }

    /** @return Collection<int, Product> */
    private function products(int $count): Collection
    {
        $existing = Product::query()->where('sku', 'like', self::PREFIX.'%')->get(['id', 'name', 'sku', 'selling_price', 'purchase_price']);
        if ($existing->count() >= $count) {
            return $existing->values();
        }

        $unit = Unit::query()->firstOrCreate(['name' => 'pcs']);
        $categories = collect(range(1, 10))->map(fn (int $i) => Category::query()->firstOrCreate(['name' => "Dummy Kategori {$i}"]));
        for ($i = $existing->count(); $i < $count; $i++) {
            $price = random_int(5, 100) * 1000;
            $existing->push(Product::query()->forceCreate([
                'sku' => self::PREFIX.'P'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'name' => 'Produk Dummy '.($i + 1),
                'category_id' => $categories->random()->id, 'unit_id' => $unit->id, 'selling_price' => $price,
                'purchase_price' => (int) round($price * random_int(55, 80) / 100), 'stock' => 0, 'min_stock' => 0, 'is_active' => true,
            ]));
        }

        return $existing->values();
    }
}
