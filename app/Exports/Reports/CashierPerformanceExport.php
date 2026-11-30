<?php

namespace App\Exports\Reports;

use App\Enums\CashSessionStatus;
use App\Enums\PurchaseStatus;
use App\Enums\SaleReturnStatus;
use App\Exports\Concerns\AppendsTotalRow;
use App\Exports\Concerns\PaginatesAggregates;
use App\Exports\ListExport;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\CurrentBranch;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithEvents;

/**
 * Kinerja kasir untuk periode dari–sampai, satu baris per pengguna yang berjualan atau membuka sesi kasir:
 *
 *   Transaksi & penjualan  = penjualan selesai (grand_total, termasuk pajak) menurut waktu transaksi.
 *   Diskon                 = diskon per item + diskon transaksi pada penjualan selesai.
 *   Dibatalkan             = penjualan kasir itu yang di-void (jumlah & nilai).
 *   Retur                  = retur yang disetujui dalam periode atas penjualan kasir itu.
 *   Sesi & selisih kas     = sesi kasir yang dibuka dalam periode; selisih = uang fisik − uang seharusnya
 *                            saat tutup sesi (minus = kurang setor).
 */
class CashierPerformanceExport extends ListExport implements WithEvents
{
    use AppendsTotalRow, PaginatesAggregates;

    /** @var array<string, float>|null */
    private ?array $totals = null;

    private const SUMS = [
        'transactions', 'sales_total', 'discount_total', 'void_count', 'void_total',
        'return_count', 'return_total', 'sessions', 'sessions_with_difference', 'cash_difference', 'cash_shortage',
    ];

    public function documentTitle(): string
    {
        return 'Kinerja Kasir';
    }

    public function from(): string
    {
        return $this->filters['dari'] ?? today()->startOfMonth()->toDateString();
    }

    public function to(): string
    {
        return $this->filters['sampai'] ?? today()->toDateString();
    }

    /** @return array{0: string, 1: string} */
    private function between(): array
    {
        return [$this->from().' 00:00:00', $this->to().' 23:59:59'];
    }

    /** Saring cabang aktif dan gudang (bila dipilih) untuk tabel dengan alias tertentu. */
    private function scoped(QueryBuilder $query, string $alias): QueryBuilder
    {
        $branches = app(CurrentBranch::class)->scopeIds();
        $warehouse = isset($this->filters['gudang']) ? (int) $this->filters['gudang'] : null;

        return $query
            ->when($branches !== null, fn (QueryBuilder $q) => $q->whereIn("{$alias}.branch_id", $branches))
            ->when($warehouse, fn (QueryBuilder $q, int $id) => $q->where("{$alias}.warehouse_id", $id));
    }

    protected function baseQuery(): Builder
    {
        $completed = PurchaseStatus::Completed->value;
        $voided = PurchaseStatus::Voided->value;

        $sales = $this->scoped(DB::table('sales as s'), 's')
            ->whereBetween('s.sold_at', $this->between())
            ->groupBy('s.user_id')
            ->select('s.user_id')
            ->selectRaw('SUM(CASE WHEN s.status = ? THEN 1 ELSE 0 END) as transactions', [$completed])
            ->selectRaw('SUM(CASE WHEN s.status = ? THEN s.grand_total ELSE 0 END) as sales_total', [$completed])
            ->selectRaw('SUM(CASE WHEN s.status = ? THEN s.item_discount + s.discount ELSE 0 END) as discount_total', [$completed])
            ->selectRaw('SUM(CASE WHEN s.status = ? THEN 1 ELSE 0 END) as void_count', [$voided])
            ->selectRaw('SUM(CASE WHEN s.status = ? THEN s.grand_total ELSE 0 END) as void_total', [$voided]);

        $returns = $this->scoped(DB::table('sale_returns as r'), 'r')
            ->join('sales as rs', 'rs.id', '=', 'r.sale_id')
            ->where('r.status', SaleReturnStatus::Approved->value)
            ->whereBetween('r.approved_at', $this->between())
            ->groupBy('rs.user_id')
            ->select('rs.user_id')
            ->selectRaw('COUNT(*) as return_count, SUM(r.total) as return_total');

        $sessions = $this->scoped(DB::table('cash_sessions as cs'), 'cs')
            ->whereBetween('cs.opened_at', $this->between())
            ->groupBy('cs.user_id')
            ->select('cs.user_id')
            ->selectRaw('COUNT(*) as sessions')
            ->selectRaw('SUM(CASE WHEN cs.status = ? AND cs.cash_difference <> 0 THEN 1 ELSE 0 END) as sessions_with_difference', [CashSessionStatus::Closed->value])
            ->selectRaw('SUM(COALESCE(cs.cash_difference, 0)) as cash_difference')
            ->selectRaw('SUM(CASE WHEN cs.cash_difference < 0 THEN cs.cash_difference ELSE 0 END) as cash_shortage');

        $cashiers = User::withTrashed()->select('users.id', 'users.name', 'users.email', 'users.deleted_at')
            ->leftJoinSub($sales, 'sa', 'sa.user_id', '=', 'users.id')
            ->leftJoinSub($returns, 're', 're.user_id', '=', 'users.id')
            ->leftJoinSub($sessions, 'se', 'se.user_id', '=', 'users.id')
            ->where(fn (Builder $q) => $q->whereNotNull('sa.user_id')->orWhereNotNull('re.user_id')->orWhereNotNull('se.user_id'));
        foreach (self::SUMS as $column) {
            $cashiers->selectRaw("COALESCE({$column}, 0) as {$column}");
        }

        $search = trim((string) ($this->filters['cari'] ?? ''));

        return User::withTrashed()->fromSub($cashiers, 'users')
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', '%'.$search.'%'));
    }

    protected function defaultOrder(Builder $query): void
    {
        $query->orderByDesc('sales_total')->orderBy('name');
    }

    protected function sorts(): array
    {
        return [
            'name' => 'name',
            'transactions' => 'transactions',
            'sales' => 'sales_total',
            'average' => fn (Builder $q, string $dir) => $q->orderByRaw('sales_total * 1.0 / NULLIF(transactions, 0) '.$dir),
            'void' => 'void_count',
            'difference' => 'cash_difference',
        ];
    }

    public static function average(float $total, float $count): ?float
    {
        return $count > 0 ? round($total / $count, 2) : null;
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kasir', 'value' => fn (User $u) => $u->name.($u->deleted_at ? ' (dihapus)' : '')],
            ['label' => 'Transaksi', 'value' => fn (User $u) => (int) $u->transactions, 'type' => 'qty'],
            ['label' => 'Penjualan', 'value' => fn (User $u) => round((float) $u->sales_total, 2), 'type' => 'money'],
            ['label' => 'Rata-rata per Transaksi', 'value' => fn (User $u) => self::average((float) $u->sales_total, (float) $u->transactions), 'type' => 'money'],
            ['label' => 'Diskon', 'value' => fn (User $u) => round((float) $u->discount_total, 2), 'type' => 'money'],
            ['label' => 'Dibatalkan', 'value' => fn (User $u) => (int) $u->void_count, 'type' => 'qty'],
            ['label' => 'Nilai Dibatalkan', 'value' => fn (User $u) => round((float) $u->void_total, 2), 'type' => 'money'],
            ['label' => 'Retur', 'value' => fn (User $u) => round((float) $u->return_total, 2), 'type' => 'money'],
            ['label' => 'Penjualan Bersih', 'value' => fn (User $u) => round((float) $u->sales_total - (float) $u->return_total, 2), 'type' => 'money'],
            ['label' => 'Sesi Kasir', 'value' => fn (User $u) => (int) $u->sessions, 'type' => 'qty'],
            ['label' => 'Sesi Berselisih', 'value' => fn (User $u) => (int) $u->sessions_with_difference, 'type' => 'qty'],
            ['label' => 'Selisih Kas', 'value' => fn (User $u) => round((float) $u->cash_difference, 2), 'type' => 'money'],
            ['label' => 'Kurang Setor', 'value' => fn (User $u) => round(abs((float) $u->cash_shortage), 2), 'type' => 'money'],
        ];
    }

    /** @return array<string, float> jumlah seluruh kasir (bukan hanya halaman ini) */
    public function totals(): array
    {
        if ($this->totals !== null) {
            return $this->totals;
        }

        $sums = array_map(fn (string $c) => "COALESCE(SUM({$c}), 0) as {$c}", self::SUMS);
        $row = DB::query()->fromSub($this->baseQuery()->toBase(), 't')->selectRaw('COUNT(*) as cashiers, '.implode(', ', $sums))->first();

        $totals = ['cashiers' => (float) $row->cashiers];
        foreach (self::SUMS as $column) {
            $totals[$column] = round((float) $row->{$column}, 2);
        }

        return $this->totals = $totals;
    }

    protected function totalsFromRows(Collection $rows): array
    {
        $totals = ['cashiers' => (float) $rows->count()];
        foreach (self::SUMS as $column) {
            $totals[$column] = round((float) $rows->sum(fn ($row) => (float) $row->{$column}), 2);
        }

        return $totals;
    }

    protected function aggregateRowCountKey(): string
    {
        return 'cashiers';
    }

    public function totalRow(): array
    {
        $t = $this->totals();

        return [
            'Transaksi' => $t['transactions'], 'Penjualan' => $t['sales_total'],
            'Rata-rata per Transaksi' => self::average($t['sales_total'], $t['transactions']),
            'Diskon' => $t['discount_total'], 'Dibatalkan' => $t['void_count'], 'Nilai Dibatalkan' => $t['void_total'],
            'Retur' => $t['return_total'], 'Penjualan Bersih' => round($t['sales_total'] - $t['return_total'], 2),
            'Sesi Kasir' => $t['sessions'], 'Sesi Berselisih' => $t['sessions_with_difference'],
            'Selisih Kas' => $t['cash_difference'], 'Kurang Setor' => abs($t['cash_shortage']),
        ];
    }

    protected function filterSummary(): array
    {
        $f = $this->filters;

        return array_filter([
            'Periode' => Format::tanggal($this->from()).' s.d. '.Format::tanggal($this->to()),
            'Gudang' => isset($f['gudang']) ? Warehouse::withTrashed()->find($f['gudang'])?->name : null,
            'Pencarian' => $f['cari'] ?? null,
            'Penjualan' => Format::rupiah($this->totals()['sales_total']),
        ]);
    }
}
