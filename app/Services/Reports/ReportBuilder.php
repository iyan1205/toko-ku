<?php

namespace App\Services\Reports;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Report builder: sumber data dan kolom dari config/report-builder.php (daftar putih). Kelas ini
 * memeriksa dan merapikan pilihan pengguna menjadi "definisi" yang dipakai ReportBuilderExport
 * dan disimpan sebagai laporan favorit:
 *
 *   ['sumber' => 'penjualan', 'kolom' => [...], 'kelompok' => 'kasir'|'@hari'|'@bulan'|null,
 *    'kondisi' => [['kolom' => 'total', 'op' => 'gte', 'nilai' => '100000'], ...], 'dari' => 'Y-m-d', 'sampai' => 'Y-m-d']
 */
class ReportBuilder
{
    public const OPERATORS = [
        'eq' => 'sama dengan', 'neq' => 'bukan', 'like' => 'mengandung', 'gte' => 'paling kecil', 'lte' => 'paling besar',
    ];

    /** Pengelompokan per tanggal untuk sumber yang punya kolom tanggal. */
    public const DATE_GROUPS = ['@hari' => 'Hari', '@bulan' => 'Bulan'];

    /**
     * Sumber yang boleh dipakai pengguna (izin sumbernya).
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function sources(User $user): Collection
    {
        return collect(config('report-builder.sources'))->filter(fn (array $s) => $user->can($s['permission']));
    }

    /** @return array<string, mixed> */
    public static function source(string $key): array
    {
        return config("report-builder.sources.{$key}") ?? throw new \InvalidArgumentException("Sumber laporan tidak dikenal: {$key}");
    }

    /** @return list<string> operator yang cocok untuk tipe kolom */
    public static function operatorsFor(array $column): array
    {
        return match (true) {
            in_array($column['type'], ['money', 'qty', 'number', 'date', 'datetime'], true) => ['eq', 'gte', 'lte'],
            isset($column['enum']) || isset($column['options']) || $column['type'] === 'bool' => ['eq', 'neq'],
            default => ['eq', 'neq', 'like'],
        };
    }

    /**
     * Pilihan nilai kolom (enum/options/bool), null bila bebas diketik.
     *
     * @return array<string, string>|null
     */
    public static function optionsFor(array $column): ?array
    {
        if (isset($column['enum'])) {
            return collect($column['enum']::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all();
        }
        if ($column['type'] === 'bool') {
            return ['1' => 'Ya', '0' => 'Tidak'];
        }

        return $column['options'] ?? null;
    }

    /** @return array<string, string> kunci kelompok => label */
    public static function groupsFor(string $source): array
    {
        $definition = self::source($source);
        $groups = collect($definition['columns'])->filter(fn (array $c) => $c['group'] ?? false)->map(fn (array $c) => $c['label'])->all();

        return ($definition['date'] !== null ? self::DATE_GROUPS : []) + $groups;
    }

    /**
     * Periksa dan rapikan masukan pengguna (query string atau favorit tersimpan).
     *
     * @param  array<string, mixed>  $input
     * @return array{sumber: string, kolom: list<string>, kelompok: ?string, kondisi: list<array{kolom: string, op: string, nilai: string}>, dari: ?string, sampai: ?string}
     *
     * @throws ValidationException
     */
    public function normalize(array $input, User $user): array
    {
        $sources = $this->sources($user);
        abort_if($sources->isEmpty(), 403, 'Tidak ada sumber data laporan yang boleh Anda pakai.');

        $sourceKey = (string) ($input['sumber'] ?? $sources->keys()->first());
        $source = $sources->get($sourceKey);
        $columns = $source['columns'] ?? [];
        $conditions = array_values(array_filter((array) ($input['kondisi'] ?? []), fn ($c) => is_array($c) && filled($c['kolom'] ?? null) && ($c['nilai'] ?? '') !== ''));

        $validator = Validator::make(['sumber' => $sourceKey, 'kondisi' => $conditions] + $input, [
            'sumber' => ['required', Rule::in($sources->keys()->all())],
            'kolom' => ['nullable', 'array', 'max:'.config('report-builder.max_columns')],
            'kolom.*' => ['string', Rule::in(array_keys($columns))],
            'kelompok' => ['nullable', 'string', Rule::in(array_keys($source !== null ? self::groupsFor($sourceKey) : []))],
            'kondisi' => ['array', 'max:'.config('report-builder.max_conditions')],
            'kondisi.*.kolom' => ['required', 'string', Rule::in(array_keys($columns))],
            'kondisi.*.op' => ['required', Rule::in(array_keys(self::OPERATORS))],
            'kondisi.*.nilai' => ['required', 'string', 'max:100'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ], [], ['kolom' => 'kolom', 'kelompok' => 'pengelompokan', 'kondisi' => 'filter', 'dari' => 'tanggal awal', 'sampai' => 'tanggal akhir']);

        $validator->after(function ($v) use ($conditions, $columns) {
            foreach ($conditions as $i => $c) {
                $column = $columns[$c['kolom']] ?? null;
                if ($column !== null && ! in_array($c['op'] ?? '', self::operatorsFor($column), true)) {
                    $v->errors()->add("kondisi.{$i}.op", "Filter \"{$column['label']}\" tidak bisa memakai \"".(self::OPERATORS[$c['op']] ?? $c['op']).'".');
                }
                if ($column !== null && in_array($column['type'], ['money', 'qty', 'number'], true) && ! is_numeric($c['nilai'])) {
                    $v->errors()->add("kondisi.{$i}.nilai", "Nilai filter \"{$column['label']}\" harus angka.");
                }
                if ($column !== null && in_array($column['type'], ['date', 'datetime'], true) && strtotime((string) $c['nilai']) === false) {
                    $v->errors()->add("kondisi.{$i}.nilai", "Nilai filter \"{$column['label']}\" harus tanggal.");
                }
            }
        });
        $validator->validate();

        $selected = array_values(array_intersect(array_keys($columns), (array) ($input['kolom'] ?? [])));
        $hasDate = $source['date'] !== null;

        return [
            'sumber' => $sourceKey,
            'kolom' => $selected !== [] ? $selected : $source['default'],
            'kelompok' => filled($input['kelompok'] ?? null) ? (string) $input['kelompok'] : null,
            'kondisi' => array_map(fn (array $c) => ['kolom' => (string) $c['kolom'], 'op' => (string) $c['op'], 'nilai' => trim((string) $c['nilai'])], $conditions),
            'dari' => $hasDate ? (($input['dari'] ?? null) ?: CarbonImmutable::today()->startOfMonth()->toDateString()) : null,
            'sampai' => $hasDate ? (($input['sampai'] ?? null) ?: CarbonImmutable::today()->toDateString()) : null,
        ];
    }
}
