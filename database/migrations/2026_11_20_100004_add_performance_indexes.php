<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index komposit untuk tabel besar (Fase 19 poin 4), dari uji 1 juta transaksi (php artisan dev:benchmark):
 *
 *   sales (status, sold_at)                 laporan penjualan/laba kotor/dashboard: status selesai + rentang tanggal
 *                                           (index status saja tidak selektif, index sold_at saja tidak menyaring status)
 *   stock_movements (warehouse_id, created_at)  laporan stok: mutasi per gudang sesudah/sejak tanggal tertentu
 *   purchases (status, purchase_date)       laporan pembelian
 *   sale_returns / purchase_returns (status, approved_at)  retur yang disetujui dalam periode
 *   journals (status, journal_date)         buku besar & laporan keuangan (jurnal posted per periode)
 *   activity_log (created_at)               halaman log aktivitas & pembersihan harian activitylog:clean
 *
 * Aditif saja; index yang sudah ada dilewati.
 */
return new class extends Migration
{
    /** @var array<string, array<string, list<string>>> tabel => nama index => kolom */
    private const INDEXES = [
        'sales' => ['sales_status_sold_at_index' => ['status', 'sold_at']],
        'stock_movements' => ['stock_movements_warehouse_id_created_at_index' => ['warehouse_id', 'created_at']],
        'purchases' => ['purchases_status_purchase_date_index' => ['status', 'purchase_date']],
        'sale_returns' => ['sale_returns_status_approved_at_index' => ['status', 'approved_at']],
        'purchase_returns' => ['purchase_returns_status_approved_at_index' => ['status', 'approved_at']],
        'journals' => ['journals_status_journal_date_index' => ['status', 'journal_date']],
        'activity_log' => ['activity_log_created_at_index' => ['created_at']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                if (! Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach (array_keys($indexes) as $name) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
