<?php

namespace App\Exports\Reports;

use App\Enums\PurchaseReturnStatus;
use App\Enums\PurchaseStatus;
use App\Models\ReportRow;
use App\Models\Supplier;
use App\Support\Format;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Pembelian per supplier, produk, kategori, tanggal, atau bulan untuk periode dari–sampai.
 *
 *   Pembelian = bagian baris dari total faktur di luar PPN:
 *               line_total × (grand_total − tax) ÷ jumlah line_total faktur itu,
 *               jadi diskon faktur dan biaya lain ikut terbagi, sama dengan nilai yang masuk persediaan.
 *   PPN       = bagian baris dari PPN faktur (line_total × tax ÷ jumlah line_total).
 *   Retur     = retur pembelian yang DISETUJUI dalam periode (tanggal persetujuan, seperti jurnalnya),
 *               senilai line_total retur (harga bersih per unit di faktur).
 *   Bersih    = pembelian − retur.
 *
 * Hanya faktur berstatus selesai (completed) berdasarkan tanggal faktur; faktur yang dibatalkan tidak dihitung.
 */
class PurchaseReportExport extends GroupedReport
{
    public static function groups(): array
    {
        return ['supplier' => 'Supplier', 'produk' => 'Produk', 'kategori' => 'Kategori', 'tanggal' => 'Tanggal', 'bulan' => 'Bulan'];
    }

    public function documentTitle(): string
    {
        return 'Laporan Pembelian per '.$this->groupLabel();
    }

    protected function extraGroups(): array
    {
        return ['supplier' => ['supplier_id', 'suppliers']];
    }

    protected function lines(): QueryBuilder
    {
        $branches = $this->branchIds();
        $warehouse = $this->warehouseId();
        $supplier = $this->filters['supplier'] ?? null;
        $share = 'NULLIF(SUM(pi.line_total) OVER (PARTITION BY pi.purchase_id), 0)';

        $purchases = DB::table('purchase_items as pi')
            ->join('purchases as b', 'b.id', '=', 'pi.purchase_id')
            ->where('b.status', PurchaseStatus::Completed->value)
            ->whereBetween('b.purchase_date', [$this->from(), $this->to().' 23:59:59'])
            ->when($branches !== null, fn (QueryBuilder $q) => $q->whereIn('b.branch_id', $branches))
            ->when($warehouse, fn (QueryBuilder $q, int $id) => $q->where('b.warehouse_id', $id))
            ->when($supplier, fn (QueryBuilder $q, $id) => $q->where('b.supplier_id', $id))
            ->selectRaw('pi.product_id, b.supplier_id, b.purchase_date as happened_at, pi.purchase_id as document_id')
            ->selectRaw('pi.quantity as qty, 0 as returned_qty')
            ->selectRaw("COALESCE(pi.line_total * 1.0 * (b.grand_total - b.tax) / {$share}, 0) as purchase_value")
            ->selectRaw("COALESCE(pi.line_total * 1.0 * b.tax / {$share}, 0) as tax_value")
            ->selectRaw('0 as return_value');

        $returns = DB::table('purchase_return_items as ri')
            ->join('purchase_returns as r', 'r.id', '=', 'ri.purchase_return_id')
            ->where('r.status', PurchaseReturnStatus::Approved->value)
            ->whereBetween('r.approved_at', $this->between())
            ->when($branches !== null, fn (QueryBuilder $q) => $q->whereIn('r.branch_id', $branches))
            ->when($warehouse, fn (QueryBuilder $q, int $id) => $q->where('r.warehouse_id', $id))
            ->when($supplier, fn (QueryBuilder $q, $id) => $q->where('r.supplier_id', $id))
            ->selectRaw('ri.product_id, r.supplier_id, r.approved_at as happened_at, NULL as document_id')
            ->selectRaw('0 as qty, ri.quantity as returned_qty, 0 as purchase_value, 0 as tax_value')
            ->selectRaw('ri.line_total as return_value');

        return $purchases->unionAll($returns);
    }

    protected function aggregates(): array
    {
        return [
            'purchase_value' => 'SUM(l.purchase_value)',
            'return_value' => 'SUM(l.return_value)',
            'net_value' => 'SUM(l.purchase_value - l.return_value)',
            'tax_value' => 'SUM(l.tax_value)',
            'qty' => 'SUM(l.qty)',
            'returned_qty' => 'SUM(l.returned_qty)',
            // Satu faktur hanya punya satu supplier dan satu tanggal, jadi jumlah per kelompok bisa dijumlahkan.
            'documents' => 'COUNT(DISTINCT l.document_id)',
        ];
    }

    /** Jumlah faktur hanya bermakna bila satu faktur masuk tepat satu kelompok (bukan per produk/kategori). */
    public function showsDocumentCount(): bool
    {
        return in_array($this->group(), ['supplier', 'tanggal', 'bulan'], true);
    }

    protected function sorts(): array
    {
        return [
            'label' => 'label',
            'purchase' => 'purchase_value',
            'return' => 'return_value',
            'net' => 'net_value',
        ];
    }

    /** Harga rata-rata per satuan dasar (nilai pembelian ÷ jumlah dibeli). */
    public static function averagePrice(ReportRow $row): ?float
    {
        return (float) $row->qty > 0 ? round((float) $row->purchase_value / (float) $row->qty, 2) : null;
    }

    protected function columns(): array
    {
        $columns = [['label' => $this->groupLabel(), 'value' => fn (ReportRow $r) => $this->label($r)]];
        if ($this->group() === 'produk') {
            $columns[] = ['label' => 'SKU', 'value' => fn (ReportRow $r) => $r->sku];
            $columns[] = ['label' => 'Kategori', 'value' => fn (ReportRow $r) => $r->category_name];
            $columns[] = ['label' => 'Jumlah Dibeli', 'value' => fn (ReportRow $r) => round((float) $r->qty, 3), 'type' => 'qty'];
            $columns[] = ['label' => 'Jumlah Diretur', 'value' => fn (ReportRow $r) => round((float) $r->returned_qty, 3), 'type' => 'qty'];
            $columns[] = ['label' => 'Satuan', 'value' => fn (ReportRow $r) => $r->unit_name];
            $columns[] = ['label' => 'Harga Rata-rata', 'value' => fn (ReportRow $r) => self::averagePrice($r), 'type' => 'money'];
        }

        if ($this->showsDocumentCount()) {
            $columns[] = ['label' => 'Faktur', 'value' => fn (ReportRow $r) => (int) $r->documents, 'type' => 'qty'];
        }

        return [...$columns,
            ['label' => 'Pembelian', 'value' => fn (ReportRow $r) => round((float) $r->purchase_value, 2), 'type' => 'money'],
            ['label' => 'Retur', 'value' => fn (ReportRow $r) => round((float) $r->return_value, 2), 'type' => 'money'],
            ['label' => 'Pembelian Bersih', 'value' => fn (ReportRow $r) => round((float) $r->net_value, 2), 'type' => 'money'],
            ['label' => 'PPN Masukan', 'value' => fn (ReportRow $r) => round((float) $r->tax_value, 2), 'type' => 'money'],
        ];
    }

    public function totalRow(): array
    {
        $t = $this->totals();

        return ($this->showsDocumentCount() ? ['Faktur' => $t['documents']] : []) + ['Pembelian' => $t['purchase_value'], 'Retur' => $t['return_value'], 'Pembelian Bersih' => $t['net_value'], 'PPN Masukan' => $t['tax_value']];
    }

    protected function filterSummary(): array
    {
        $t = $this->totals();

        return $this->commonFilterSummary() + array_filter([
            'Supplier' => isset($this->filters['supplier']) ? Supplier::withTrashed()->find($this->filters['supplier'])?->name : null,
            'Pembelian bersih' => Format::rupiah($t['net_value']),
        ]);
    }
}
