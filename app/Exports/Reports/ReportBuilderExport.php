<?php

namespace App\Exports\Reports;

use App\Exports\Concerns\AppendsTotalRow;
use App\Exports\Concerns\PaginatesAggregates;
use App\Exports\ListExport;
use App\Models\ReportRow;
use App\Services\Reports\ReportBuilder;
use App\Support\CurrentBranch;
use App\Support\Format;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithEvents;

/**
 * Hasil report builder dari definisi yang sudah dirapikan ReportBuilder::normalize(). Semua SQL
 * berasal dari config/report-builder.php; masukan pengguna hanya memilih kunci dan nilai filter
 * (di-bind). Dikelompokkan: satu baris per nilai kelompok, kolom angka dijumlah/dirata-rata.
 *
 * Filter: sumber, kolom, kelompok, kondisi, dari, sampai (+ judul opsional dari laporan favorit).
 */
class ReportBuilderExport extends ListExport implements WithEvents
{
    use AppendsTotalRow, PaginatesAggregates;

    /** @var array<string, float>|null */
    private ?array $totals = null;

    /** @return array<string, mixed> */
    private function source(): array
    {
        return ReportBuilder::source($this->filters['sumber']);
    }

    /** @return array<string, array<string, mixed>> kolom terpilih: kunci => definisi */
    private function selected(): array
    {
        return array_intersect_key($this->source()['columns'], array_flip($this->filters['kolom'] ?? []));
    }

    public function group(): ?string
    {
        return $this->filters['kelompok'] ?? null;
    }

    public function documentTitle(): string
    {
        return $this->filters['judul'] ?? 'Laporan Kustom - '.$this->source()['label'];
    }

    private function groupSql(): string
    {
        $date = (string) $this->source()['date'];

        return match ($this->group()) {
            '@hari' => "DATE({$date})",
            '@bulan' => GroupedReport::monthSql($date),
            default => $this->source()['columns'][$this->group()]['sql'],
        };
    }

    /** Kolom angka yang ikut saat dikelompokkan. @return array<string, array<string, mixed>> */
    private function aggregated(): array
    {
        return array_filter($this->selected(), fn (array $c) => isset($c['aggregate']));
    }

    private function filtered(): QueryBuilder
    {
        $source = $this->source();
        [$table, $alias] = $source['table'];
        $query = DB::table("{$table} as {$alias}");

        // Join kelima "inner" = induk yang pasti ada (misal transaksi dari baris penjualan), supaya
        // saringan tanggal induk bisa memakai index-nya; selebihnya left join.
        foreach ($source['joins'] as $join) {
            [$joinTable, $joinAlias, $left, $right] = $join;
            ($join[4] ?? 'left') === 'inner'
                ? $query->join("{$joinTable} as {$joinAlias}", $left, '=', $right)
                : $query->leftJoin("{$joinTable} as {$joinAlias}", $left, '=', $right);
        }
        foreach ($source['where'] ?? [] as $condition) {
            $query->whereRaw($condition);
        }

        $branches = app(CurrentBranch::class)->scopeIds();
        if ($source['branch'] !== null && $branches !== null) {
            $query->whereIn($source['branch'], $branches);
        }

        if ($source['date'] !== null && isset($this->filters['dari'], $this->filters['sampai'])) {
            // Batas atas "Y-m-d 23:59:59" cocok untuk kolom date maupun datetime.
            $query->whereBetween($source['date'], [$this->filters['dari'], $this->filters['sampai'].' 23:59:59']);
        }

        foreach ($this->filters['kondisi'] ?? [] as $condition) {
            $column = $source['columns'][$condition['kolom']] ?? null;
            if ($column === null) {
                continue;
            }
            $sql = in_array($column['type'], ['date', 'datetime'], true) ? "DATE({$column['sql']})" : $column['sql'];
            $value = $condition['nilai'];

            match ($condition['op']) {
                // ESCAPE '!' berlaku sama di MySQL/MariaDB dan SQLite (SQLite tidak punya karakter escape bawaan).
                'like' => $query->whereRaw("{$sql} LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%']),
                'neq' => $query->where(fn (QueryBuilder $q) => $q->whereRaw("{$sql} <> ?", [$value])->orWhereRaw("{$sql} IS NULL")),
                'gte' => $query->whereRaw("{$sql} >= ?", [$value]),
                'lte' => $query->whereRaw("{$sql} <= ?", [$value]),
                default => $query->whereRaw("{$sql} = ?", [$value]),
            };
        }

        return $query;
    }

    protected function baseQuery(): Builder
    {
        $query = $this->filtered();

        if ($this->group() !== null) {
            $query->selectRaw($this->groupSql().' as id')->selectRaw('COUNT(*) as row_count')->groupByRaw($this->groupSql());
            foreach ($this->aggregated() as $key => $column) {
                $function = $column['aggregate'] === 'avg' ? 'AVG' : 'SUM';
                $query->selectRaw("COALESCE({$function}({$column['sql']}), 0) as c_{$key}");
            }
        } else {
            $query->selectRaw($this->source()['key'].' as id');
            foreach ($this->selected() as $key => $column) {
                $query->selectRaw("{$column['sql']} as c_{$key}");
            }
        }

        return ReportRow::query()->fromSub($query, 'report_rows');
    }

    protected function defaultOrder(Builder $query): void
    {
        if ($this->group() !== null) {
            in_array($this->group(), ['@hari', '@bulan'], true) ? $query->orderBy('id') : $query->orderByDesc('row_count')->orderBy('id');

            return;
        }

        $date = collect($this->selected())->search(fn (array $c) => in_array($c['type'], ['date', 'datetime'], true));
        $date !== false ? $query->orderByDesc("c_{$date}")->orderByDesc('id') : $query->orderBy('id');
    }

    protected function sorts(): array
    {
        $keys = $this->group() !== null ? array_keys($this->aggregated()) : array_keys($this->selected());
        $sorts = array_combine($keys, array_map(fn (string $k) => "c_{$k}", $keys));

        return $this->group() !== null ? ['kelompok' => 'id', 'baris' => 'row_count'] + $sorts : $sorts;
    }

    /**
     * Nilai tampilan sebuah sel (label enum/pilihan, Ya/Tidak, angka dibulatkan).
     *
     * @param  array<string, mixed>  $column
     */
    public static function display(array $column, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        $options = ReportBuilder::optionsFor($column);
        if ($options !== null) {
            return $options[(string) $value] ?? (string) $value;
        }

        return match ($column['type']) {
            'money' => round((float) $value, 2),
            'qty', 'number' => round((float) $value, 3),
            default => $value,
        };
    }

    public function groupLabel(): string
    {
        return ReportBuilder::groupsFor($this->filters['sumber'])[$this->group()] ?? '';
    }

    /** Label nilai kelompok sebuah baris. */
    public function groupValue(ReportRow $row): string
    {
        return match ($this->group()) {
            '@hari' => Format::tanggal((string) $row->id),
            '@bulan' => Format::bulan($row->id.'-01'),
            default => (string) (self::display($this->source()['columns'][$this->group()], $row->id) ?? '(kosong)'),
        };
    }

    /**
     * Kolom hasil (untuk layar dan ekspor): kunci, label, tipe, kunci urut, dan pengambil nilai.
     *
     * @return list<array{key: string, label: string, type: string, sort: ?string, value: Closure(ReportRow): mixed}>
     */
    public function resultColumns(): array
    {
        $type = fn (array $c) => match ($c['type']) {
            'money' => 'money', 'qty', 'number' => 'qty', 'date' => 'date', 'datetime' => 'datetime', default => 'text',
        };

        if ($this->group() !== null) {
            $result = [
                ['key' => 'kelompok', 'label' => $this->groupLabel(), 'type' => 'text', 'sort' => 'kelompok', 'value' => fn (ReportRow $r) => $this->groupValue($r)],
                ['key' => 'baris', 'label' => 'Jumlah baris', 'type' => 'qty', 'sort' => 'baris', 'value' => fn (ReportRow $r) => (int) $r->row_count],
            ];
            foreach ($this->aggregated() as $key => $column) {
                $result[] = ['key' => $key, 'label' => ($column['aggregate'] === 'avg' ? 'Rata-rata ' : '').$column['label'], 'type' => $type($column),
                    'sort' => $key, 'value' => fn (ReportRow $r) => self::display($column, $r->{"c_{$key}"})];
            }

            return $result;
        }

        $result = [];
        foreach ($this->selected() as $key => $column) {
            $result[] = ['key' => $key, 'label' => $column['label'], 'type' => $type($column), 'sort' => $key,
                'value' => fn (ReportRow $r) => self::display($column, $r->{"c_{$key}"})];
        }

        return $result;
    }

    protected function columns(): array
    {
        return array_map(fn (array $c) => ['label' => $c['label'], 'value' => $c['value'], 'type' => $c['type']], $this->resultColumns());
    }

    /** @return list<string> kolom yang dijumlahkan di baris total (bukan rata-rata) */
    private function summable(): array
    {
        return array_keys(array_filter($this->selected(), fn (array $c) => ($c['aggregate'] ?? null) === 'sum'));
    }

    protected function totalsFromRows(Collection $rows): array
    {
        $totals = ['rows' => (float) $rows->count(), 'source_rows' => (float) ($this->group() !== null ? $rows->sum(fn ($r) => (int) $r->row_count) : $rows->count())];
        foreach ($this->summable() as $key) {
            $totals[$key] = round((float) $rows->sum(fn ($r) => (float) $r->{"c_{$key}"}), 3);
        }

        return $totals;
    }

    protected function aggregateRowCountKey(): string
    {
        return 'rows';
    }

    /** @return array<string, float> jumlah baris dan kolom yang dijumlahkan (bukan rata-rata) di seluruh hasil */
    public function totals(): array
    {
        if ($this->totals !== null) {
            return $this->totals;
        }
        $summable = $this->summable();
        $query = DB::query()->fromSub($this->baseQuery()->toBase(), 't')->selectRaw('COUNT(*) as result_rows');
        if ($this->group() !== null) {
            $query->selectRaw('COALESCE(SUM(row_count), 0) as source_rows');
        }
        foreach ($summable as $key) {
            $query->selectRaw("COALESCE(SUM(c_{$key}), 0) as c_{$key}");
        }
        $row = $query->first();

        $totals = ['rows' => (float) $row->result_rows, 'source_rows' => (float) ($row->source_rows ?? $row->result_rows)];
        foreach ($summable as $key) {
            $totals[$key] = round((float) $row->{"c_{$key}"}, 3);
        }

        return $this->totals = $totals;
    }

    public function totalRow(): array
    {
        $totals = $this->totals();
        $row = [];
        foreach ($this->resultColumns() as $c) {
            if ($c['key'] === 'baris') {
                $row[$c['label']] = $totals['source_rows'];
            } elseif (array_key_exists($c['key'], $totals) && ! in_array($c['key'], ['rows', 'source_rows'], true)) {
                $row[$c['label']] = $totals[$c['key']];
            }
        }

        return $row;
    }

    protected function filterSummary(): array
    {
        $source = $this->source();
        $conditions = array_map(function (array $c) use ($source) {
            $column = $source['columns'][$c['kolom']] ?? ['label' => $c['kolom'], 'type' => 'text'];
            $value = ReportBuilder::optionsFor($column)[$c['nilai']] ?? $c['nilai'];

            return $column['label'].' '.(ReportBuilder::OPERATORS[$c['op']] ?? $c['op']).' '.$value;
        }, $this->filters['kondisi'] ?? []);

        return array_filter([
            'Sumber data' => $source['label'],
            'Periode' => isset($this->filters['dari']) ? Format::tanggal($this->filters['dari']).' s.d. '.Format::tanggal($this->filters['sampai']) : null,
            'Dikelompokkan per' => $this->group() !== null ? $this->groupLabel() : null,
            'Filter' => $conditions !== [] ? implode('; ', $conditions) : null,
        ]);
    }
}
