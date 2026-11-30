<?php

namespace App\Exports\Reports;

use App\Enums\PurchaseStatus;
use App\Enums\SaleReturnStatus;
use App\Models\ReportRow;
use App\Models\User;
use App\Support\Format;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Laba kotor per produk, kategori, kasir, tanggal, atau bulan untuk periode dari–sampai.
 *
 *   Penjualan = bagian baris dari total transaksi di luar pajak:
 *               line_total × (grand_total − tax) ÷ jumlah line_total transaksi itu,
 *               jadi diskon transaksi ikut terbagi dan angkanya sama dengan akun Penjualan (bersih diskon).
 *   Retur     = retur penjualan yang DISETUJUI dalam periode (tanggal persetujuan, seperti jurnalnya),
 *               di luar bagian pajaknya: line_total retur × (grand_total − tax) ÷ grand_total.
 *   HPP       = cost_price × jumlah (biaya mutasi yang disalin saat transaksi), dikurangi HPP barang retur.
 *   Laba kotor = penjualan − retur − HPP bersih.
 *
 * Hanya penjualan berstatus selesai (completed); penjualan yang dibatalkan tidak dihitung.
 */
class GrossProfitExport extends GroupedReport
{
    public static function groups(): array
    {
        return ['produk' => 'Produk', 'kategori' => 'Kategori', 'kasir' => 'Kasir', 'tanggal' => 'Tanggal', 'bulan' => 'Bulan'];
    }

    public function documentTitle(): string
    {
        return 'Laba Kotor per '.$this->groupLabel();
    }

    protected function extraGroups(): array
    {
        return ['kasir' => ['user_id', 'users']];
    }

    protected function lines(): QueryBuilder
    {
        $branches = $this->branchIds();
        $warehouse = $this->warehouseId();
        $cashier = $this->filters['kasir'] ?? null;

        $sales = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->where('s.status', PurchaseStatus::Completed->value)
            ->whereBetween('s.sold_at', $this->between())
            ->when($branches !== null, fn (QueryBuilder $q) => $q->whereIn('s.branch_id', $branches))
            ->when($warehouse, fn (QueryBuilder $q, int $id) => $q->where('s.warehouse_id', $id))
            ->when($cashier, fn (QueryBuilder $q, $id) => $q->where('s.user_id', $id))
            ->selectRaw('si.product_id, s.user_id, s.sold_at as happened_at, si.quantity as qty')
            ->selectRaw('COALESCE(si.line_total * 1.0 * (s.grand_total - s.tax) / NULLIF(SUM(si.line_total) OVER (PARTITION BY si.sale_id), 0), 0) as sales_value')
            ->selectRaw('0 as return_value')
            ->selectRaw('si.cost_price * si.quantity as cost');

        $returns = DB::table('sale_return_items as ri')
            ->join('sale_returns as r', 'r.id', '=', 'ri.sale_return_id')
            ->join('sale_items as si', 'si.id', '=', 'ri.sale_item_id')
            ->join('sales as s', 's.id', '=', 'r.sale_id')
            ->where('r.status', SaleReturnStatus::Approved->value)
            ->whereBetween('r.approved_at', $this->between())
            ->when($branches !== null, fn (QueryBuilder $q) => $q->whereIn('r.branch_id', $branches))
            ->when($warehouse, fn (QueryBuilder $q, int $id) => $q->where('r.warehouse_id', $id))
            ->when($cashier, fn (QueryBuilder $q, $id) => $q->where('s.user_id', $id))
            ->selectRaw('ri.product_id, s.user_id, r.approved_at as happened_at, -ri.quantity as qty')
            ->selectRaw('0 as sales_value')
            ->selectRaw('COALESCE(ri.line_total * 1.0 * (s.grand_total - s.tax) / NULLIF(s.grand_total, 0), 0) as return_value')
            ->selectRaw('-(si.cost_price * ri.quantity) as cost');

        return $sales->unionAll($returns);
    }

    protected function aggregates(): array
    {
        return [
            'net_sales' => 'SUM(l.sales_value - l.return_value)',
            'sales_value' => 'SUM(l.sales_value)',
            'return_value' => 'SUM(l.return_value)',
            'cost' => 'SUM(l.cost)',
            'gross_profit' => 'SUM(l.sales_value - l.return_value - l.cost)',
            'qty' => 'SUM(l.qty)',
        ];
    }

    protected function sorts(): array
    {
        return [
            'label' => 'label',
            'net_sales' => 'net_sales',
            'cost' => 'cost',
            'profit' => 'gross_profit',
            'margin' => fn ($q, string $dir) => $q->orderByRaw('gross_profit * 1.0 / NULLIF(net_sales, 0) '.$dir),
        ];
    }

    protected function columns(): array
    {
        $columns = [['label' => $this->groupLabel(), 'value' => fn (ReportRow $r) => $this->label($r)]];
        if ($this->group() === 'produk') {
            $columns[] = ['label' => 'SKU', 'value' => fn (ReportRow $r) => $r->sku];
            $columns[] = ['label' => 'Kategori', 'value' => fn (ReportRow $r) => $r->category_name];
            $columns[] = ['label' => 'Terjual Bersih', 'value' => fn (ReportRow $r) => round((float) $r->qty, 3), 'type' => 'qty'];
            $columns[] = ['label' => 'Satuan', 'value' => fn (ReportRow $r) => $r->unit_name];
        }

        return [...$columns,
            ['label' => 'Penjualan', 'value' => fn (ReportRow $r) => round((float) $r->sales_value, 2), 'type' => 'money'],
            ['label' => 'Retur', 'value' => fn (ReportRow $r) => round((float) $r->return_value, 2), 'type' => 'money'],
            ['label' => 'Penjualan Bersih', 'value' => fn (ReportRow $r) => round((float) $r->net_sales, 2), 'type' => 'money'],
            ['label' => 'HPP', 'value' => fn (ReportRow $r) => round((float) $r->cost, 2), 'type' => 'money'],
            ['label' => 'Laba Kotor', 'value' => fn (ReportRow $r) => round((float) $r->gross_profit, 2), 'type' => 'money'],
            ['label' => 'Margin (%)', 'value' => fn (ReportRow $r) => self::percent((float) $r->gross_profit, (float) $r->net_sales), 'type' => 'qty'],
        ];
    }

    public function totalRow(): array
    {
        $t = $this->totals();

        return [
            'Penjualan' => $t['sales_value'], 'Retur' => $t['return_value'], 'Penjualan Bersih' => $t['net_sales'],
            'HPP' => $t['cost'], 'Laba Kotor' => $t['gross_profit'], 'Margin (%)' => self::percent($t['gross_profit'], $t['net_sales']),
        ];
    }

    protected function filterSummary(): array
    {
        $t = $this->totals();

        return $this->commonFilterSummary() + array_filter([
            'Kasir' => isset($this->filters['kasir']) ? User::withTrashed()->find($this->filters['kasir'])?->name : null,
            'Laba kotor' => Format::rupiah($t['gross_profit']),
            'Margin' => ($m = self::percent($t['gross_profit'], $t['net_sales'])) !== null ? Format::jumlah($m).'%' : null,
        ]);
    }
}
