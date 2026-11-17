<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;

/*
|--------------------------------------------------------------------------
| Report builder (Fase 19): sumber data yang bisa disusun pengguna
|--------------------------------------------------------------------------
| Semua ekspresi SQL ada di sini (daftar putih); pengguna hanya memilih kunci kolom, dan nilai
| filternya selalu di-bind sebagai parameter. Lihat App\Exports\Reports\ReportBuilderExport.
|
|   permission : izin untuk memakai sumber ini (selain reports.builder.view)
|   table      : tabel utama + alias; joins: [tabel, alias, kolom kiri, kolom kanan, 'inner'?] (bawaan left join)
|   key        : kunci baris (pemutus urutan); branch: kolom cabang (disaring cabang aktif)
|   date       : kolom tanggal untuk periode dari–sampai dan pengelompokan per hari/bulan
|   where      : syarat tetap (SQL tanpa input pengguna)
|   columns    : kunci => [label, sql, type, group?, aggregate?, enum?|options?]
|                type: text | date | datetime | money | qty | number | bool
|                group: boleh dipakai untuk mengelompokkan; aggregate: sum | avg (saat dikelompokkan)
|   default    : kolom yang tercentang saat sumber dipilih pertama kali
*/

return [
    'max_columns' => 15,
    'max_conditions' => 5,

    'sources' => [
        'penjualan' => [
            'label' => 'Penjualan (per transaksi)', 'permission' => 'pos.transactions.view',
            'table' => ['sales', 's'], 'key' => 's.id', 'branch' => 's.branch_id', 'date' => 's.sold_at',
            'joins' => [['customers', 'c', 's.customer_id', 'c.id'], ['users', 'u', 's.user_id', 'u.id'], ['warehouses', 'w', 's.warehouse_id', 'w.id']],
            'columns' => [
                'nomor' => ['label' => 'Nomor', 'sql' => 's.number', 'type' => 'text'],
                'waktu' => ['label' => 'Waktu', 'sql' => 's.sold_at', 'type' => 'datetime'],
                'pelanggan' => ['label' => 'Pelanggan', 'sql' => 'c.name', 'type' => 'text', 'group' => true],
                'kasir' => ['label' => 'Kasir', 'sql' => 'u.name', 'type' => 'text', 'group' => true],
                'gudang' => ['label' => 'Gudang', 'sql' => 'w.name', 'type' => 'text', 'group' => true],
                'metode' => ['label' => 'Metode bayar', 'sql' => 's.payment_method', 'type' => 'text', 'group' => true, 'enum' => PaymentMethod::class],
                'status' => ['label' => 'Status', 'sql' => 's.status', 'type' => 'text', 'group' => true, 'enum' => PurchaseStatus::class],
                'status_bayar' => ['label' => 'Status bayar', 'sql' => 's.payment_status', 'type' => 'text', 'group' => true, 'enum' => PaymentStatus::class],
                'subtotal' => ['label' => 'Subtotal', 'sql' => 's.subtotal', 'type' => 'money', 'aggregate' => 'sum'],
                'diskon' => ['label' => 'Diskon', 'sql' => '(s.item_discount + s.discount)', 'type' => 'money', 'aggregate' => 'sum'],
                'pajak' => ['label' => 'Pajak', 'sql' => 's.tax', 'type' => 'money', 'aggregate' => 'sum'],
                'total' => ['label' => 'Total', 'sql' => 's.grand_total', 'type' => 'money', 'aggregate' => 'sum'],
                'dibayar' => ['label' => 'Dibayar', 'sql' => 's.paid_amount', 'type' => 'money', 'aggregate' => 'sum'],
                'sisa' => ['label' => 'Sisa piutang', 'sql' => 's.balance', 'type' => 'money', 'aggregate' => 'sum'],
                'retur' => ['label' => 'Nilai retur', 'sql' => 's.returned_amount', 'type' => 'money', 'aggregate' => 'sum'],
            ],
            'default' => ['nomor', 'waktu', 'pelanggan', 'kasir', 'metode', 'total'],
        ],

        'penjualan-item' => [
            'label' => 'Penjualan (per produk terjual)', 'permission' => 'reports.sales.view',
            'table' => ['sale_items', 'si'], 'key' => 'si.id', 'branch' => 's.branch_id', 'date' => 's.sold_at',
            'joins' => [['sales', 's', 'si.sale_id', 's.id', 'inner'], ['products', 'p', 'si.product_id', 'p.id'], ['categories', 'cat', 'p.category_id', 'cat.id'],
                ['users', 'u', 's.user_id', 'u.id'], ['warehouses', 'w', 's.warehouse_id', 'w.id']],
            'columns' => [
                'nomor' => ['label' => 'Nomor transaksi', 'sql' => 's.number', 'type' => 'text'],
                'waktu' => ['label' => 'Waktu', 'sql' => 's.sold_at', 'type' => 'datetime'],
                'produk' => ['label' => 'Produk', 'sql' => 'si.product_name', 'type' => 'text', 'group' => true],
                'sku' => ['label' => 'SKU', 'sql' => 'si.sku', 'type' => 'text', 'group' => true],
                'kategori' => ['label' => 'Kategori', 'sql' => 'cat.name', 'type' => 'text', 'group' => true],
                'kasir' => ['label' => 'Kasir', 'sql' => 'u.name', 'type' => 'text', 'group' => true],
                'gudang' => ['label' => 'Gudang', 'sql' => 'w.name', 'type' => 'text', 'group' => true],
                'status' => ['label' => 'Status transaksi', 'sql' => 's.status', 'type' => 'text', 'group' => true, 'enum' => PurchaseStatus::class],
                'jumlah' => ['label' => 'Jumlah', 'sql' => 'si.quantity', 'type' => 'qty', 'aggregate' => 'sum'],
                'satuan' => ['label' => 'Satuan', 'sql' => 'si.unit_name', 'type' => 'text', 'group' => true],
                'harga' => ['label' => 'Harga satuan', 'sql' => 'si.unit_price', 'type' => 'money', 'aggregate' => 'avg'],
                'diskon' => ['label' => 'Diskon baris', 'sql' => 'si.discount', 'type' => 'money', 'aggregate' => 'sum'],
                'nilai' => ['label' => 'Nilai baris', 'sql' => 'si.line_total', 'type' => 'money', 'aggregate' => 'sum'],
                'hpp' => ['label' => 'HPP', 'sql' => '(si.cost_price * si.quantity)', 'type' => 'money', 'aggregate' => 'sum'],
                'laba' => ['label' => 'Laba kotor baris', 'sql' => '(si.line_total - si.cost_price * si.quantity)', 'type' => 'money', 'aggregate' => 'sum'],
            ],
            'default' => ['waktu', 'produk', 'kategori', 'jumlah', 'nilai', 'laba'],
        ],

        'pembelian' => [
            'label' => 'Pembelian (per faktur)', 'permission' => 'purchasing.invoices.view',
            'table' => ['purchases', 'b'], 'key' => 'b.id', 'branch' => 'b.branch_id', 'date' => 'b.purchase_date',
            'joins' => [['suppliers', 'sp', 'b.supplier_id', 'sp.id'], ['warehouses', 'w', 'b.warehouse_id', 'w.id']],
            'columns' => [
                'nomor' => ['label' => 'Nomor', 'sql' => 'b.number', 'type' => 'text'],
                'faktur_supplier' => ['label' => 'No. faktur supplier', 'sql' => 'b.supplier_invoice_number', 'type' => 'text'],
                'tanggal' => ['label' => 'Tanggal', 'sql' => 'b.purchase_date', 'type' => 'date'],
                'jatuh_tempo' => ['label' => 'Jatuh tempo', 'sql' => 'b.due_date', 'type' => 'date'],
                'supplier' => ['label' => 'Supplier', 'sql' => 'sp.name', 'type' => 'text', 'group' => true],
                'gudang' => ['label' => 'Gudang', 'sql' => 'w.name', 'type' => 'text', 'group' => true],
                'status' => ['label' => 'Status', 'sql' => 'b.status', 'type' => 'text', 'group' => true, 'enum' => PurchaseStatus::class],
                'status_bayar' => ['label' => 'Status bayar', 'sql' => 'b.payment_status', 'type' => 'text', 'group' => true, 'enum' => PaymentStatus::class],
                'subtotal' => ['label' => 'Subtotal', 'sql' => 'b.subtotal', 'type' => 'money', 'aggregate' => 'sum'],
                'diskon' => ['label' => 'Diskon', 'sql' => '(b.item_discount + b.discount)', 'type' => 'money', 'aggregate' => 'sum'],
                'pajak' => ['label' => 'PPN', 'sql' => 'b.tax', 'type' => 'money', 'aggregate' => 'sum'],
                'biaya_lain' => ['label' => 'Biaya lain', 'sql' => 'b.other_cost', 'type' => 'money', 'aggregate' => 'sum'],
                'total' => ['label' => 'Total', 'sql' => 'b.grand_total', 'type' => 'money', 'aggregate' => 'sum'],
                'dibayar' => ['label' => 'Dibayar', 'sql' => 'b.paid_amount', 'type' => 'money', 'aggregate' => 'sum'],
                'sisa' => ['label' => 'Sisa hutang', 'sql' => 'b.balance', 'type' => 'money', 'aggregate' => 'sum'],
                'retur' => ['label' => 'Nilai retur', 'sql' => 'b.returned_amount', 'type' => 'money', 'aggregate' => 'sum'],
            ],
            'default' => ['nomor', 'tanggal', 'supplier', 'status_bayar', 'total', 'sisa'],
        ],

        'produk' => [
            'label' => 'Produk & stok', 'permission' => 'inventory.products.view',
            'table' => ['products', 'p'], 'key' => 'p.id', 'branch' => null, 'date' => null, 'where' => ['p.deleted_at IS NULL'],
            'joins' => [['categories', 'c', 'p.category_id', 'c.id'], ['units', 'un', 'p.unit_id', 'un.id']],
            'columns' => [
                'sku' => ['label' => 'SKU', 'sql' => 'p.sku', 'type' => 'text'],
                'nama' => ['label' => 'Nama produk', 'sql' => 'p.name', 'type' => 'text'],
                'kategori' => ['label' => 'Kategori', 'sql' => 'c.name', 'type' => 'text', 'group' => true],
                'satuan' => ['label' => 'Satuan', 'sql' => 'un.name', 'type' => 'text', 'group' => true],
                'jenis' => ['label' => 'Jenis', 'sql' => 'p.type', 'type' => 'text', 'group' => true, 'options' => ['jual' => 'Produk jual', 'bahan_baku' => 'Bahan baku']],
                'aktif' => ['label' => 'Aktif', 'sql' => 'p.is_active', 'type' => 'bool', 'group' => true],
                'stok' => ['label' => 'Stok (semua gudang)', 'sql' => 'p.stock', 'type' => 'qty', 'aggregate' => 'sum'],
                'stok_min' => ['label' => 'Stok minimum', 'sql' => 'p.min_stock', 'type' => 'qty', 'aggregate' => 'sum'],
                'harga_jual' => ['label' => 'Harga jual', 'sql' => 'p.selling_price', 'type' => 'money', 'aggregate' => 'avg'],
                'harga_beli' => ['label' => 'Harga beli terakhir', 'sql' => 'p.purchase_price', 'type' => 'money', 'aggregate' => 'avg'],
            ],
            'default' => ['sku', 'nama', 'kategori', 'stok', 'harga_jual'],
        ],

        'mutasi-stok' => [
            'label' => 'Mutasi stok', 'permission' => 'inventory.stock-card.view',
            'table' => ['stock_movements', 'm'], 'key' => 'm.id', 'branch' => 'm.branch_id', 'date' => 'm.created_at',
            'joins' => [['products', 'p', 'm.product_id', 'p.id', 'inner'], ['warehouses', 'w', 'm.warehouse_id', 'w.id'], ['users', 'u', 'm.user_id', 'u.id']],
            'columns' => [
                'waktu' => ['label' => 'Waktu', 'sql' => 'm.created_at', 'type' => 'datetime'],
                'jenis' => ['label' => 'Jenis mutasi', 'sql' => 'm.type', 'type' => 'text', 'group' => true, 'enum' => StockMovementType::class],
                'produk' => ['label' => 'Produk', 'sql' => 'p.name', 'type' => 'text', 'group' => true],
                'sku' => ['label' => 'SKU', 'sql' => 'p.sku', 'type' => 'text', 'group' => true],
                'gudang' => ['label' => 'Gudang', 'sql' => 'w.name', 'type' => 'text', 'group' => true],
                'jumlah' => ['label' => 'Jumlah (+ masuk / − keluar)', 'sql' => 'm.quantity', 'type' => 'qty', 'aggregate' => 'sum'],
                'biaya' => ['label' => 'Nilai biaya', 'sql' => 'm.total_cost', 'type' => 'money', 'aggregate' => 'sum'],
                'oleh' => ['label' => 'Dicatat oleh', 'sql' => 'u.name', 'type' => 'text', 'group' => true],
                'catatan' => ['label' => 'Catatan', 'sql' => 'm.note', 'type' => 'text'],
            ],
            'default' => ['waktu', 'jenis', 'produk', 'gudang', 'jumlah', 'biaya'],
        ],
    ],
];
