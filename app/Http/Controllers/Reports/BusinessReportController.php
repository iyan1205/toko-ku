<?php

namespace App\Http\Controllers\Reports;

use App\Exports\ListExport;
use App\Exports\Reports\CashierPerformanceExport;
use App\Exports\Reports\GrossProfitExport;
use App\Exports\Reports\PurchaseReportExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laporan Pembelian, Laba Kotor, dan Kinerja Kasir (Fase 19). Setiap laporan adalah ListExport,
 * jadi isi Excel/PDF sama dengan layar. Izin reports.{purchases,gross-profit,cashiers}.view/export
 * dipasang di routes/modules/reports.php.
 */
class BusinessReportController extends Controller
{
    /** Slug URL ekspor => metode filter & kelas laporan. */
    public const REPORTS = [
        'pembelian' => ['purchaseFilter', PurchaseReportExport::class],
        'laba-kotor' => ['grossProfitFilter', GrossProfitExport::class],
        'kinerja-kasir' => ['cashierFilter', CashierPerformanceExport::class],
    ];

    public function purchases(Request $request): View
    {
        $filter = $this->purchaseFilter($request);
        $list = PurchaseReportExport::fromRequest($request, $filter);

        return view('reports.purchases', [
            'list' => $list,
            'rows' => $list->paginate(25),
            'totals' => $list->totals(),
            'filter' => $filter,
            'supplier' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
        ] + $this->options());
    }

    public function grossProfit(Request $request): View
    {
        $filter = $this->grossProfitFilter($request);
        $list = GrossProfitExport::fromRequest($request, $filter);

        return view('reports.gross-profit', [
            'list' => $list,
            'rows' => $list->paginate(25),
            'totals' => $list->totals(),
            'filter' => $filter,
            'kasir' => $this->cashierOptions(),
        ] + $this->options());
    }

    public function cashiers(Request $request): View
    {
        $filter = $this->cashierFilter($request);
        $list = CashierPerformanceExport::fromRequest($request, $filter);

        return view('reports.cashiers', [
            'list' => $list,
            'rows' => $list->paginate(25),
            'totals' => $list->totals(),
            'filter' => $filter,
            'gudang' => Warehouse::query()->inCurrentBranch()->ordered()->get(['id', 'name']),
        ]);
    }

    public function export(Request $request, string $report): Response
    {
        [$method, $class] = self::REPORTS[$report] ?? abort(404);

        return $class::fromRequest($request, $this->{$method}($request))->download(ListExport::formatFrom($request));
    }

    /** @return array{gudang: Collection<int, Warehouse>, kategori: Collection<int|string, string>} */
    private function options(): array
    {
        return [
            'gudang' => Warehouse::query()->inCurrentBranch()->ordered()->get(['id', 'name']),
            'kategori' => Category::query()->orderBy('name')->pluck('name', 'id'),
        ];
    }

    /** Pengguna yang pernah berjualan (termasuk yang sudah dihapus). @return Collection<int|string, string> */
    private function cashierOptions(): Collection
    {
        return User::withTrashed()->whereIn('id', Sale::query()->select('user_id')->distinct())->orderBy('name')->pluck('name', 'id');
    }

    /** @return array<string, array<int, mixed>> */
    private function period(): array
    {
        return [
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
            'gudang' => ['nullable', 'integer'],
            'cari' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string'],
            'dir' => ['nullable', 'in:asc,desc'],
        ];
    }

    /**
     * Tanggal bawaan (bulan berjalan) ditulis ke filter supaya ekspor di latar belakang memakai tanggal yang sama.
     *
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function withDefaults(array $f): array
    {
        return array_filter($f, fn ($v) => $v !== null) + [
            'dari' => today()->startOfMonth()->toDateString(),
            'sampai' => today()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function purchaseFilter(Request $request): array
    {
        return $this->withDefaults($request->validate([
            'kelompok' => ['nullable', Rule::in(array_keys(PurchaseReportExport::groups()))],
            'kategori' => ['nullable', 'integer'],
            'supplier' => ['nullable', 'integer'],
        ] + $this->period()));
    }

    /** @return array<string, mixed> */
    private function grossProfitFilter(Request $request): array
    {
        return $this->withDefaults($request->validate([
            'kelompok' => ['nullable', Rule::in(array_keys(GrossProfitExport::groups()))],
            'kategori' => ['nullable', 'integer'],
            'kasir' => ['nullable', 'integer'],
        ] + $this->period()));
    }

    /** @return array<string, mixed> */
    private function cashierFilter(Request $request): array
    {
        return $this->withDefaults($request->validate($this->period()));
    }
}
