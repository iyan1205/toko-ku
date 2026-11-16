<?php

/*
|--------------------------------------------------------------------------
| Widget dashboard (Fase 19)
|--------------------------------------------------------------------------
| widgets: kunci => definisi. Datanya dihitung App\Services\Dashboard\DashboardWidgetService.
|   label, description : tampil di halaman "Atur dashboard"
|   group              : pengelompokan di halaman atur
|   size               : stat (kartu angka, 1/4) | third (1/3) | wide (2/3) | full (selebar layar)
|   permission         : izin yang dibutuhkan (salah satu cukup); null = semua pengguna login
|
| roles: susunan bawaan per peran (nama peran => daftar kunci widget, urut tampil). Widget yang
| tidak boleh dilihat pengguna dilewati. Pengguna bisa mengubah susunannya sendiri (tabel
| dashboard_layouts) dan mengembalikannya ke bawaan. Peran tanpa susunan bawaan memakai
| semua widget yang boleh dilihat, sesuai urutan di sini.
*/

return [
    'widgets' => [
        // ---- Penjualan ----
        'sales-today' => ['label' => 'Penjualan hari ini', 'group' => 'Penjualan', 'size' => 'stat',
            'description' => 'Omzet hari ini dibanding kemarin (kasir: penjualan sendiri).',
            'permission' => ['dashboard.overview.view', 'pos.transactions.view-own']],
        'transactions-today' => ['label' => 'Transaksi hari ini', 'group' => 'Penjualan', 'size' => 'stat',
            'description' => 'Jumlah transaksi dan rata-rata nilai per transaksi hari ini.',
            'permission' => ['dashboard.overview.view', 'pos.transactions.view-own']],
        'my-session' => ['label' => 'Sesi kasir saya', 'group' => 'Penjualan', 'size' => 'stat',
            'description' => 'Sesi kasir yang sedang terbuka dan uang tunai yang seharusnya ada di laci.',
            'permission' => ['pos.sessions.create']],
        'gross-profit' => ['label' => 'Laba kotor bulan ini', 'group' => 'Penjualan', 'size' => 'stat',
            'description' => 'Penjualan bersih dikurangi HPP sejak tanggal 1 bulan ini, beserta marginnya.',
            'permission' => ['reports.gross-profit.view']],
        'sales-chart' => ['label' => 'Grafik omzet harian', 'group' => 'Penjualan', 'size' => 'wide',
            'description' => 'Omzet per hari, 7 atau 30 hari terakhir.',
            'permission' => ['dashboard.overview.view']],
        'top-products' => ['label' => 'Produk terlaris', 'group' => 'Penjualan', 'size' => 'third',
            'description' => 'Lima produk dengan omzet terbesar, 7 atau 30 hari terakhir.',
            'permission' => ['dashboard.overview.view']],
        'recent-sales' => ['label' => 'Transaksi terakhir', 'group' => 'Penjualan', 'size' => 'wide',
            'description' => 'Enam transaksi terbaru (kasir: milik sendiri).',
            'permission' => ['pos.transactions.view', 'pos.transactions.view-own']],

        // ---- Keuangan ----
        'profit-month' => ['label' => 'Laba bersih bulan ini', 'group' => 'Keuangan', 'size' => 'stat',
            'description' => 'Pendapatan dikurangi HPP dan beban dari jurnal posted bulan ini.',
            'permission' => ['accounting.reports.view']],
        'receivables' => ['label' => 'Piutang jatuh tempo', 'group' => 'Keuangan', 'size' => 'stat',
            'description' => 'Sisa piutang pelanggan yang sudah jatuh tempo dan total piutang terbuka.',
            'permission' => ['pos.receivables.view']],
        'payables' => ['label' => 'Hutang jatuh tempo', 'group' => 'Keuangan', 'size' => 'stat',
            'description' => 'Sisa hutang faktur pembelian yang sudah atau segera jatuh tempo.',
            'permission' => ['purchasing.payables.view']],
        'cash-bank' => ['label' => 'Saldo kas & bank', 'group' => 'Keuangan', 'size' => 'third',
            'description' => 'Saldo setiap rekening kas dan bank dari buku besar.',
            'permission' => ['accounting.cash-bank.view']],

        // ---- Persediaan & pembelian ----
        'low-stock' => ['label' => 'Stok menipis', 'group' => 'Persediaan', 'size' => 'stat',
            'description' => 'Jumlah produk dengan stok di bawah atau sama dengan minimum.',
            'permission' => ['inventory.stock.view']],
        'inventory-value' => ['label' => 'Nilai persediaan', 'group' => 'Persediaan', 'size' => 'stat',
            'description' => 'Nilai seluruh persediaan hari ini menurut biaya lot (FIFO/rata-rata).',
            'permission' => ['reports.stock.view']],
        'expiring-lots' => ['label' => 'Batch kedaluwarsa', 'group' => 'Persediaan', 'size' => 'stat',
            'description' => 'Batch bersisa stok yang sudah atau segera kedaluwarsa.',
            'permission' => ['inventory.stock.view']],
        'incoming-transfers' => ['label' => 'Transfer dalam perjalanan', 'group' => 'Persediaan', 'size' => 'stat',
            'description' => 'Transfer stok antar cabang yang belum diterima.',
            'permission' => ['inventory.transfers.view']],
        'open-orders' => ['label' => 'Purchase order terbuka', 'group' => 'Persediaan', 'size' => 'stat',
            'description' => 'PO yang menunggu persetujuan atau belum diterima seluruhnya.',
            'permission' => ['purchasing.orders.view']],
        'restock' => ['label' => 'Perlu diisi ulang', 'group' => 'Persediaan', 'size' => 'third',
            'description' => 'Daftar produk dengan stok paling sedikit dibanding minimumnya.',
            'permission' => ['inventory.stock.view']],

        // ---- SDM ----
        'employees' => ['label' => 'Karyawan aktif', 'group' => 'SDM', 'size' => 'stat',
            'description' => 'Jumlah karyawan aktif.',
            'permission' => ['sdm.employees.view']],
        'attendance-today' => ['label' => 'Kehadiran hari ini', 'group' => 'SDM', 'size' => 'third',
            'description' => 'Hadir, terlambat, izin/sakit/cuti, dan yang belum tercatat hari ini.',
            'permission' => ['sdm.attendances.view']],
        'leaves' => ['label' => 'Cuti', 'group' => 'SDM', 'size' => 'stat',
            'description' => 'Pengajuan cuti yang menunggu keputusan Anda dan karyawan yang cuti hari ini.',
            'permission' => ['sdm.leaves.view', 'sdm.leaves.approve']],
        'contracts-expiring' => ['label' => 'Kontrak akan berakhir', 'group' => 'SDM', 'size' => 'third',
            'description' => 'Kontrak karyawan aktif yang berakhir dalam 30 hari tanpa kontrak lanjutan.',
            'permission' => ['sdm.employees.view']],

        // ---- Umum ----
        'approvals' => ['label' => 'Menunggu persetujuan saya', 'group' => 'Umum', 'size' => 'stat',
            'description' => 'Pengajuan dokumen yang menunggu tindakan Anda.',
            'permission' => null],
        'shortcuts' => ['label' => 'Pintasan modul', 'group' => 'Umum', 'size' => 'full',
            'description' => 'Tautan cepat ke modul yang boleh Anda buka.',
            'permission' => null],
    ],

    'roles' => [
        'Super Admin' => ['sales-today', 'transactions-today', 'gross-profit', 'profit-month', 'sales-chart', 'top-products',
            'receivables', 'payables', 'inventory-value', 'low-stock', 'cash-bank', 'recent-sales', 'approvals', 'restock'],
        'Pemilik' => ['sales-today', 'transactions-today', 'gross-profit', 'profit-month', 'sales-chart', 'top-products',
            'receivables', 'payables', 'inventory-value', 'low-stock', 'cash-bank', 'recent-sales', 'approvals', 'restock'],
        'Admin' => ['sales-today', 'transactions-today', 'low-stock', 'payables', 'sales-chart', 'top-products',
            'recent-sales', 'restock', 'approvals'],
        'Akuntan' => ['profit-month', 'gross-profit', 'receivables', 'payables', 'sales-chart', 'cash-bank', 'approvals'],
        'HRD' => ['employees', 'leaves', 'approvals', 'attendance-today', 'contracts-expiring', 'shortcuts'],
        // Kepala gudang memakai peran Staf Gudang.
        'Staf Gudang' => ['low-stock', 'expiring-lots', 'incoming-transfers', 'inventory-value', 'restock', 'approvals', 'shortcuts'],
        'Purchasing' => ['payables', 'open-orders', 'low-stock', 'approvals', 'restock', 'shortcuts'],
        'Kasir' => ['my-session', 'sales-today', 'transactions-today', 'recent-sales', 'shortcuts'],
    ],
];
