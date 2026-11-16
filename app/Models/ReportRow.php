<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris hasil agregasi laporan (tidak punya tabel sendiri). Laporan yang mengelompokkan data
 * (per produk, kategori, tanggal, ...) membungkus subquery-nya dengan
 * ReportRow::query()->fromSub($sub, 'report_rows'), sehingga tetap bisa memakai ListExport
 * (paginate, urutan, ekspor Excel/PDF). Subquery wajib punya kolom `id` sebagai kunci baris.
 */
class ReportRow extends Model
{
    protected $table = 'report_rows';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];
}
