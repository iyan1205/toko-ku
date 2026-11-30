<?php

/*
| Laporan. Ekspor Excel memakai filter periode yang sama dengan halaman laporan.
| Di-include dari routes/web.php di dalam grup middleware auth.
*/

use App\Http\Controllers\LaporanController;
use App\Http\Controllers\Reports\BusinessReportController;
use App\Http\Controllers\Reports\ReportBuilderController;
use App\Http\Controllers\Reports\ScheduledReportController;
use App\Http\Controllers\Reports\StockReportController;
use Illuminate\Support\Facades\Route;

Route::get('laporan', [LaporanController::class, 'index'])->middleware('permission:reports.sales.view')->name('reports.index');
Route::get('laporan/penjualan/ekspor', [LaporanController::class, 'export'])->middleware('permission:reports.sales.export')->name('reports.sales.export');

// ---- Laporan stok: nilai persediaan per tanggal, perputaran, barang lambat & mati, kartu stok per batch ----
Route::middleware('permission:reports.stock.view')->group(function () {
    Route::get('laporan/stok/nilai-persediaan', [StockReportController::class, 'valuation'])->name('reports.stock.valuation');
    Route::get('laporan/stok/perputaran', [StockReportController::class, 'turnover'])->name('reports.stock.turnover');
    Route::get('laporan/stok/lambat-mati', [StockReportController::class, 'slowMoving'])->name('reports.stock.slow-moving');
    Route::get('laporan/stok/kartu-batch', [StockReportController::class, 'batchCard'])->name('reports.stock.batch-card');
});
Route::get('laporan/stok/{report}/ekspor', [StockReportController::class, 'export'])
    ->whereIn('report', ['nilai-persediaan', 'perputaran', 'lambat-mati', 'kartu-batch'])
    ->middleware('permission:reports.stock.export')->name('reports.stock.export');

// ---- Laporan pembelian, laba kotor, kinerja kasir (Fase 19). Ekspor: satu route per laporan supaya izinnya terpisah. ----
Route::get('laporan/pembelian', [BusinessReportController::class, 'purchases'])->middleware('permission:reports.purchases.view')->name('reports.purchases');
Route::get('laporan/pembelian/ekspor', [BusinessReportController::class, 'export'])->defaults('report', 'pembelian')
    ->middleware('permission:reports.purchases.export')->name('reports.purchases.export');
Route::get('laporan/laba-kotor', [BusinessReportController::class, 'grossProfit'])->middleware('permission:reports.gross-profit.view')->name('reports.gross-profit');
Route::get('laporan/laba-kotor/ekspor', [BusinessReportController::class, 'export'])->defaults('report', 'laba-kotor')
    ->middleware('permission:reports.gross-profit.export')->name('reports.gross-profit.export');
Route::get('laporan/kinerja-kasir', [BusinessReportController::class, 'cashiers'])->middleware('permission:reports.cashiers.view')->name('reports.cashiers');
Route::get('laporan/kinerja-kasir/ekspor', [BusinessReportController::class, 'export'])->defaults('report', 'kinerja-kasir')
    ->middleware('permission:reports.cashiers.export')->name('reports.cashiers.export');

// ---- Laporan terjadwal: dikirim lewat email oleh perintah laporan:kirim-terjadwal (scheduler). Milik pembuatnya. ----
Route::prefix('laporan/terjadwal')->name('reports.schedules.')->group(function () {
    Route::get('/', [ScheduledReportController::class, 'index'])->middleware('permission:reports.schedules.view')->name('index');
    Route::get('buat', [ScheduledReportController::class, 'create'])->middleware('permission:reports.schedules.create')->name('create');
    Route::post('/', [ScheduledReportController::class, 'store'])->middleware('permission:reports.schedules.create')->name('store');
    Route::get('{scheduledReport}/ubah', [ScheduledReportController::class, 'edit'])->middleware('permission:reports.schedules.update')->name('edit');
    Route::put('{scheduledReport}', [ScheduledReportController::class, 'update'])->middleware('permission:reports.schedules.update')->name('update');
    Route::delete('{scheduledReport}', [ScheduledReportController::class, 'destroy'])->middleware('permission:reports.schedules.delete')->name('destroy');
    Route::post('{scheduledReport}/kirim', [ScheduledReportController::class, 'send'])
        ->middleware(['permission:reports.schedules.view', 'throttle:10,1'])->name('send');
});

// ---- Laporan kustom (report builder): sumber & kolom dari config/report-builder.php; favorit milik sendiri. ----
Route::get('laporan/kustom', [ReportBuilderController::class, 'index'])->middleware('permission:reports.builder.view')->name('reports.builder');
Route::get('laporan/kustom/ekspor', [ReportBuilderController::class, 'export'])->middleware('permission:reports.builder.export')->name('reports.builder.export');
Route::post('laporan/kustom/favorit', [ReportBuilderController::class, 'store'])->middleware('permission:reports.builder.create')->name('reports.builder.saved.store');
Route::get('laporan/kustom/favorit/{savedReport}', [ReportBuilderController::class, 'show'])->middleware('permission:reports.builder.view')->name('reports.builder.saved.show');
Route::delete('laporan/kustom/favorit/{savedReport}', [ReportBuilderController::class, 'destroy'])->middleware('permission:reports.builder.create')->name('reports.builder.saved.destroy');
