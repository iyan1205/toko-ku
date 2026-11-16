<?php

/*
|--------------------------------------------------------------------------
| Jenis notifikasi dan kanal bawaannya
|--------------------------------------------------------------------------
| database = lonceng di topbar (langsung), mail = email (lewat queue).
| Pengguna bisa mengubahnya sendiri di Profil Saya → Notifikasi; tanpa pilihan, dipakai bawaan di sini.
| Kunci = App\Notifications\AppNotification::type().
*/

return [
    'approval.requested' => [
        'label' => 'Permintaan persetujuan',
        'description' => 'Ada dokumen yang menunggu persetujuan Anda.',
        'database' => true,
        'mail' => true,
    ],
    'approval.decided' => [
        'label' => 'Hasil persetujuan',
        'description' => 'Dokumen yang Anda ajukan disetujui atau ditolak.',
        'database' => true,
        'mail' => true,
    ],
    'finance.due' => [
        'label' => 'Piutang & hutang jatuh tempo',
        'description' => 'Ringkasan harian tagihan yang jatuh tempo dalam beberapa hari atau sudah lewat.',
        'database' => true,
        'mail' => true,
    ],
    'sdm.expiry' => [
        'label' => 'Kontrak & dokumen karyawan',
        'description' => 'Ringkasan harian kontrak kerja dan dokumen karyawan yang akan atau sudah berakhir.',
        'database' => true,
        'mail' => true,
    ],
    'inventory.expiry' => [
        'label' => 'Barang mendekati kedaluwarsa',
        'description' => 'Ringkasan harian batch stok yang akan atau sudah kedaluwarsa.',
        'database' => true,
        'mail' => false,
    ],
    'reports.scheduled' => [
        'label' => 'Laporan terjadwal gagal',
        'description' => 'Laporan terjadwal yang Anda buat gagal dibuat atau dikirim.',
        'database' => true,
        'mail' => true,
    ],
    'export.ready' => [
        'label' => 'Ekspor selesai',
        'description' => 'File ekspor data besar siap diunduh, atau gagal dibuat.',
        'database' => true,
        'mail' => false,
    ],
];
