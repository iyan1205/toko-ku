<?php

use App\Exports\Reports\CashierPerformanceExport;
use App\Exports\Reports\GrossProfitExport;
use App\Exports\Reports\InventoryValuationExport;
use App\Exports\Reports\PurchaseReportExport;
use App\Exports\Reports\SlowMovingExport;
use App\Exports\Reports\StockTurnoverExport;

/*
|--------------------------------------------------------------------------
| Laporan terjadwal (Fase 19)
|--------------------------------------------------------------------------
| reports: laporan yang bisa dijadwalkan. Pembuat jadwal wajib punya izin `permission`
| (diperiksa lagi setiap kali dikirim).
|   class   : turunan App\Exports\ListExport; null = Laporan Penjualan (Excel multi-lembar)
|   period  : range (filter dari/sampai) | as_of (filter per = tanggal akhir) | none
|   filters : filter tambahan yang boleh diisi: kelompok, gudang, kategori
|   formats : xlsx dan/atau pdf
|
| periods: rentang data relatif terhadap tanggal kirim (lihat ScheduledReportService::range()).
*/

return [
    'reports' => [
        'penjualan' => ['label' => 'Laporan Penjualan', 'class' => null, 'permission' => 'reports.sales.export',
            'period' => 'range', 'filters' => [], 'formats' => ['xlsx']],
        'laba-kotor' => ['label' => 'Laba Kotor', 'class' => GrossProfitExport::class, 'permission' => 'reports.gross-profit.export',
            'period' => 'range', 'filters' => ['kelompok', 'gudang', 'kategori'], 'formats' => ['xlsx', 'pdf']],
        'pembelian' => ['label' => 'Laporan Pembelian', 'class' => PurchaseReportExport::class, 'permission' => 'reports.purchases.export',
            'period' => 'range', 'filters' => ['kelompok', 'gudang', 'kategori'], 'formats' => ['xlsx', 'pdf']],
        'kinerja-kasir' => ['label' => 'Kinerja Kasir', 'class' => CashierPerformanceExport::class, 'permission' => 'reports.cashiers.export',
            'period' => 'range', 'filters' => ['gudang'], 'formats' => ['xlsx', 'pdf']],
        'nilai-persediaan' => ['label' => 'Nilai Persediaan', 'class' => InventoryValuationExport::class, 'permission' => 'reports.stock.export',
            'period' => 'as_of', 'filters' => ['gudang', 'kategori'], 'formats' => ['xlsx', 'pdf']],
        'perputaran-stok' => ['label' => 'Perputaran Stok', 'class' => StockTurnoverExport::class, 'permission' => 'reports.stock.export',
            'period' => 'range', 'filters' => ['gudang', 'kategori'], 'formats' => ['xlsx', 'pdf']],
        'lambat-mati' => ['label' => 'Barang Lambat & Mati', 'class' => SlowMovingExport::class, 'permission' => 'reports.stock.export',
            'period' => 'none', 'filters' => ['gudang', 'kategori'], 'formats' => ['xlsx', 'pdf']],
    ],

    'periods' => [
        'yesterday' => 'Kemarin',
        'today' => 'Hari ini (sampai jam kirim)',
        'last_7_days' => '7 hari terakhir (sampai kemarin)',
        'last_week' => 'Minggu lalu (Senin–Minggu)',
        'this_month' => 'Bulan ini (sampai kemarin)',
        'last_month' => 'Bulan lalu',
    ],
];
