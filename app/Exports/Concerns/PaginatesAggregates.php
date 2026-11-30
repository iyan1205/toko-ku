<?php

namespace App\Exports\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Pagination\Paginator as PaginatorState;
use Illuminate\Support\Collection;

/**
 * Pagination untuk laporan agregat (setiap baris = hasil GROUP BY yang mahal). Paginate biasa menjalankan
 * agregasinya dua kali (COUNT(*) + halaman) lalu sekali lagi untuk totals(). Di sini:
 *   - halaman 1 diambil dulu (perPage + 1 baris); bila semuanya muat, jumlah dan total dihitung dari baris itu
 *     (satu kali agregasi, kasus umum: per bulan, per kasir, per kategori);
 *   - bila tidak muat, totals() dihitung sekali dan dipakai juga sebagai jumlah baris paginator.
 *
 * Kelas pemakai: ListExport dengan totals() yang memoize ke $this->totals, plus totalsFromRows() yang
 * menghasilkan angka yang sama dari baris lengkap, dan aggregateRowCountKey() (kunci jumlah baris di totals).
 */
trait PaginatesAggregates
{
    /**
     * @param  Collection<int, mixed>  $rows  seluruh baris hasil
     * @return array<string, float>
     */
    abstract protected function totalsFromRows(Collection $rows): array;

    abstract protected function aggregateRowCountKey(): string;

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        $page = PaginatorState::resolveCurrentPage();

        if ($page === 1) {
            $rows = $this->query()->limit($perPage + 1)->get();
            if ($rows->count() <= $perPage) {
                $this->totals ??= $this->totalsFromRows($rows);
            }
            $total = (int) $this->totals()[$this->aggregateRowCountKey()];

            return (new Paginator($rows->take($perPage), $total, $perPage, 1, [
                'path' => PaginatorState::resolveCurrentPath(), 'pageName' => 'page',
            ]))->withQueryString();
        }

        return $this->query()->paginate($perPage, ['*'], 'page', $page, (int) $this->totals()[$this->aggregateRowCountKey()])->withQueryString();
    }
}
