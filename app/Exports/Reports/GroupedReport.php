<?php

namespace App\Exports\Reports;

use App\Exports\Concerns\AppendsTotalRow;
use App\Exports\Concerns\PaginatesAggregates;
use App\Exports\ListExport;
use App\Models\Category;
use App\Models\ReportRow;
use App\Models\Warehouse;
use App\Support\CurrentBranch;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithEvents;

/**
 * Dasar laporan periode yang dikelompokkan (Laporan Pembelian, Laba Kotor). Subkelas menyusun
 * lines(): satu baris per baris dokumen (dan baris retur bernilai negatif) dengan kolom
 * product_id, category_id, happened_at, plus kolom kunci kelompok lain dan kolom nilai.
 * Kelas ini menjumlahkan lines() per kelompok yang dipilih (?kelompok=) dan memberi label.
 *
 * Filter: dari, sampai (bawaan bulan berjalan), kelompok, gudang, kategori, cari (nama/SKU produk).
 */
abstract class GroupedReport extends ListExport implements WithEvents
{
    use AppendsTotalRow, PaginatesAggregates;

    /** @var array<string, float>|null */
    protected ?array $totals = null;

    /**
     * Pilihan pengelompokan: kunci => label. Kunci pertama adalah bawaan.
     *
     * @return array<string, string>
     */
    abstract public static function groups(): array;

    /** Baris dokumen dalam periode (sudah disaring cabang, gudang, status). */
    abstract protected function lines(): QueryBuilder;

    /**
     * Kolom nilai per kelompok: alias => ekspresi agregat SQL (SUM/COUNT) atas alias `l` (baris) dan `p` (produk).
     * Kolom pertama dipakai sebagai urutan bawaan (terbesar dulu).
     *
     * @return array<string, string>
     */
    abstract protected function aggregates(): array;

    /**
     * Kelompok selain produk/kategori/tanggal/bulan: kunci => [kolom di lines(), tabel yang punya kolom name].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    protected function extraGroups(): array
    {
        return [];
    }

    public function group(): string
    {
        $group = $this->filters['kelompok'] ?? null;

        return is_string($group) && array_key_exists($group, static::groups()) ? $group : array_key_first(static::groups());
    }

    public function groupLabel(): string
    {
        return static::groups()[$this->group()];
    }

    public function from(): string
    {
        return $this->filters['dari'] ?? today()->startOfMonth()->toDateString();
    }

    public function to(): string
    {
        return $this->filters['sampai'] ?? today()->toDateString();
    }

    /** Batas waktu untuk kolom datetime (sold_at, approved_at). @return array{0: string, 1: string} */
    protected function between(): array
    {
        return [$this->from().' 00:00:00', $this->to().' 23:59:59'];
    }

    /** @return list<int>|null cabang yang boleh dilihat; null = semua */
    protected function branchIds(): ?array
    {
        return app(CurrentBranch::class)->scopeIds();
    }

    protected function warehouseId(): ?int
    {
        return isset($this->filters['gudang']) ? (int) $this->filters['gudang'] : null;
    }

    /** Ekspresi bulan "YYYY-MM" sesuai driver basis data. */
    public static function monthSql(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$column})"
            : "DATE_FORMAT({$column}, '%Y-%m')";
    }

    private function keySql(): string
    {
        return match ($this->group()) {
            'produk' => 'l.product_id',
            'kategori' => 'COALESCE(p.category_id, 0)',
            'tanggal' => 'DATE(l.happened_at)',
            'bulan' => self::monthSql('l.happened_at'),
            default => 'l.'.$this->extraGroups()[$this->group()][0],
        };
    }

    protected function baseQuery(): Builder
    {
        $f = $this->filters;
        $grouped = DB::query()->fromSub($this->lines(), 'l')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->when($f['kategori'] ?? null, fn (QueryBuilder $q, $v) => $q->where('p.category_id', $v))
            ->when(trim((string) ($f['cari'] ?? '')) !== '', function (QueryBuilder $q) use ($f) {
                $kata = '%'.trim((string) $f['cari']).'%';
                $q->where(fn (QueryBuilder $w) => $w->where('p.name', 'like', $kata)->orWhere('p.sku', 'like', $kata));
            })
            ->selectRaw($this->keySql().' as id')
            ->groupByRaw($this->keySql());
        foreach ($this->aggregates() as $alias => $sql) {
            $grouped->selectRaw("COALESCE({$sql}, 0) as {$alias}");
        }

        $rows = DB::query()->fromSub($grouped, 'g')->select('g.*');
        match ($this->group()) {
            'produk' => $rows->leftJoin('products as pr', 'pr.id', '=', 'g.id')
                ->leftJoin('categories as c', 'c.id', '=', 'pr.category_id')
                ->leftJoin('units as u', 'u.id', '=', 'pr.unit_id')
                ->addSelect('pr.name as label', 'pr.sku as sku', 'c.name as category_name', 'u.name as unit_name'),
            'kategori' => $rows->leftJoin('categories as c', 'c.id', '=', 'g.id')->addSelect('c.name as label'),
            'tanggal', 'bulan' => $rows->addSelect('g.id as label'),
            default => $rows->leftJoin($this->extraGroups()[$this->group()][1].' as x', 'x.id', '=', 'g.id')->addSelect('x.name as label'),
        };

        return ReportRow::query()->fromSub($rows, 'report_rows');
    }

    /** Label baris yang siap tampil (tanggal/bulan diformat, kategori/nama kosong diberi keterangan). */
    public function label(ReportRow $row): string
    {
        return match ($this->group()) {
            'tanggal' => Format::tanggal((string) $row->id),
            'bulan' => Format::bulan($row->id.'-01'),
            'kategori' => $row->label ?? 'Tanpa kategori',
            default => (string) ($row->label ?? 'Data dihapus'),
        };
    }

    protected function defaultOrder(Builder $query): void
    {
        in_array($this->group(), ['tanggal', 'bulan'], true) ? $query->orderBy('id') : $query->orderByDesc(array_key_first($this->aggregates()));
    }

    /** @return array<string, float> jumlah seluruh baris (bukan hanya halaman ini) */
    public function totals(): array
    {
        if ($this->totals !== null) {
            return $this->totals;
        }

        $sums = array_map(fn (string $alias) => "COALESCE(SUM({$alias}), 0) as {$alias}", array_keys($this->aggregates()));
        $row = DB::query()->fromSub($this->baseQuery()->toBase(), 't')->selectRaw('COUNT(*) as row_count, '.implode(', ', $sums))->first();

        $totals = ['rows' => (float) $row->row_count];
        foreach (array_keys($this->aggregates()) as $alias) {
            $totals[$alias] = round((float) $row->{$alias}, 2);
        }

        return $this->totals = $totals;
    }

    protected function totalsFromRows(Collection $rows): array
    {
        $totals = ['rows' => (float) $rows->count()];
        foreach (array_keys($this->aggregates()) as $alias) {
            $totals[$alias] = round((float) $rows->sum(fn ($row) => (float) $row->{$alias}), 2);
        }

        return $totals;
    }

    protected function aggregateRowCountKey(): string
    {
        return 'rows';
    }

    /** Persentase a ÷ b (satu desimal), null bila b nol. */
    public static function percent(float $part, float $whole): ?float
    {
        return abs($whole) > 0.004 ? round($part / $whole * 100, 1) : null;
    }

    /** @return array<string, string> */
    protected function commonFilterSummary(): array
    {
        $f = $this->filters;

        return array_filter([
            'Periode' => Format::tanggal($this->from()).' s.d. '.Format::tanggal($this->to()),
            'Dikelompokkan per' => $this->groupLabel(),
            'Gudang' => $this->warehouseId() ? Warehouse::withTrashed()->find($this->warehouseId())?->name : null,
            'Kategori' => isset($f['kategori']) ? Category::find($f['kategori'])?->name : null,
            'Pencarian' => $f['cari'] ?? null,
        ]);
    }
}
