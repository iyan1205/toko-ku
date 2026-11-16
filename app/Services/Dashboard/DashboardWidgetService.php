<?php

namespace App\Services\Dashboard;

use App\Enums\InvoiceType;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StatusAbsensi;
use App\Enums\StatusCuti;
use App\Enums\StockTransferStatus;
use App\Exports\Inventory\ExpiringLotsExport;
use App\Exports\Reports\GrossProfitExport;
use App\Exports\Reports\GroupedReport;
use App\Exports\Reports\InventoryValuationExport;
use App\Models\Absensi;
use App\Models\CashBankAccount;
use App\Models\Cuti;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\Accounting\FinancialReportService;
use App\Services\Approval\ApprovalService;
use App\Services\CashBank\CashBankAccountService;
use App\Services\Pos\CashSessionService;
use App\Services\Sdm\EmployeeContractService;
use App\Support\Format;
use App\Support\Menu;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Data setiap widget dashboard (config/dashboard.php). Hanya widget yang tampil yang dihitung.
 * Widget kartu angka mengembalikan ['type' => 'stat', ...atribut x-ui.stat-card]; widget lain
 * mengembalikan ['type' => nama partial di resources/views/dashboard/widgets, ...datanya].
 *
 * Angka penjualan memakai DashboardService/LaporanPenjualan, laba kotor & nilai persediaan memakai
 * laporan yang sama dengan menu Laporan, sehingga dashboard selalu cocok dengan laporannya.
 */
class DashboardWidgetService
{
    /** @var array<string, mixed> hasil bersama antarwidget dalam satu permintaan */
    private array $memo = [];

    public function __construct(private readonly DashboardService $dashboard) {}

    /**
     * @param  list<string>  $keys
     * @return array<string, array<string, mixed>> kunci widget => data
     */
    public function many(User $user, array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->data($user, $key);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function data(User $user, string $key): array
    {
        $today = CarbonImmutable::today();

        return match ($key) {
            'sales-today' => $this->salesToday($user),
            'transactions-today' => $this->transactionsToday($user),
            'my-session' => $this->mySession($user),
            'gross-profit' => $this->grossProfit($today),
            'sales-chart' => ['type' => 'sales-chart', 'chart' => $this->daily($user, 'store')],
            'top-products' => ['type' => 'top-products', 'topProducts' => [7 => $this->dashboard->topProducts(7, $today), 30 => $this->dashboard->topProducts(30, $today)]],
            'recent-sales' => $this->recentSales($user),
            'profit-month' => $this->profitMonth($today),
            'receivables' => $this->receivables($today),
            'payables' => $this->payables($user, $today),
            'cash-bank' => $this->cashBank(),
            'low-stock' => $this->lowStockStat(),
            'inventory-value' => $this->inventoryValue($today),
            'expiring-lots' => $this->expiringLots(),
            'incoming-transfers' => $this->incomingTransfers(),
            'open-orders' => $this->openOrders(),
            'restock' => ['type' => 'restock', 'lowStock' => $this->lowStock()],
            'employees' => $this->employees(),
            'attendance-today' => $this->attendanceToday($today),
            'leaves' => $this->leaves($user, $today),
            'contracts-expiring' => $this->contracts(),
            'approvals' => $this->approvals($user),
            'shortcuts' => ['type' => 'shortcuts', 'menu' => Menu::links($user)->reject(fn (array $item) => $item['key'] === 'dashboard')->values()],
            default => ['type' => 'missing'],
        };
    }

    /** @param array<string, mixed> $attributes @return array<string, mixed> */
    private static function stat(array $attributes): array
    {
        return $attributes + ['type' => 'stat', 'color' => 'primary', 'hint' => null, 'href' => null, 'trend' => null, 'trendDirection' => null];
    }

    /** 'store' (seluruh toko) bila boleh melihat ringkasan, selain itu 'own' (penjualan sendiri). */
    private function salesScope(User $user): string
    {
        return $user->can('dashboard.overview.view') ? 'store' : 'own';
    }

    /** @return list<array{date: string, label: string, title: string, total: float, count: int}> */
    private function daily(User $user, string $scope): array
    {
        return $this->memo["daily:{$scope}"] ??= $this->dashboard->dailySales(
            $scope === 'store' ? DashboardService::CHART_DAYS : 2,
            $scope === 'own' ? $user->getKey() : null,
            CarbonImmutable::today(),
        );
    }

    /** @return array<string, mixed> */
    private function salesToday(User $user): array
    {
        $own = $this->salesScope($user) === 'own';
        $sales = $this->dashboard->salesSummary($this->daily($user, $this->salesScope($user)));
        $change = $sales['yesterday_total'] > 0 ? ($sales['today_total'] - $sales['yesterday_total']) / $sales['yesterday_total'] * 100 : null;

        return self::stat([
            'label' => $own ? 'Penjualan saya hari ini' : 'Penjualan hari ini',
            'value' => Format::rupiah($sales['today_total']),
            'icon' => 'banknotes',
            'trend' => $change === null ? null : number_format(abs($change), 0, ',', '.').'%',
            'trendDirection' => $change === null ? null : ($change >= 0 ? 'up' : 'down'),
            'hint' => $change === null ? 'Kemarin '.Format::rupiah($sales['yesterday_total']) : 'dibanding kemarin',
        ]);
    }

    /** @return array<string, mixed> */
    private function transactionsToday(User $user): array
    {
        $own = $this->salesScope($user) === 'own';
        $sales = $this->dashboard->salesSummary($this->daily($user, $this->salesScope($user)));

        return self::stat([
            'label' => $own ? 'Transaksi saya hari ini' : 'Transaksi hari ini',
            'value' => number_format($sales['today_count'], 0, ',', '.'),
            'icon' => 'receipt-percent', 'color' => 'info',
            'hint' => $sales['today_count'] > 0 ? 'Rata-rata '.Format::rupiah($sales['average']).' per transaksi' : 'Belum ada transaksi hari ini',
            'href' => $user->canAny(['pos.transactions.view', 'pos.transactions.view-own'])
                ? route('sales.index', ['dari' => today()->toDateString(), 'sampai' => today()->toDateString()]) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function mySession(User $user): array
    {
        $sessions = app(CashSessionService::class);
        $session = $sessions->current($user);

        if ($session === null) {
            return self::stat([
                'label' => 'Sesi kasir saya', 'value' => 'Belum dibuka', 'icon' => 'lock-closed', 'color' => 'neutral',
                'hint' => $sessions->isRequired() ? 'Buka sesi sebelum mulai berjualan' : 'Sesi kasir tidak wajib di toko ini',
                'href' => $user->can('pos.transactions.create') ? route('pos.index') : null,
            ]);
        }

        $summary = $sessions->summary($session);

        return self::stat([
            'label' => 'Uang tunai di laci', 'value' => Format::rupiah($summary['expected_cash']), 'icon' => 'lock-open', 'color' => 'success',
            'hint' => 'Sesi '.$session->number.' sejak '.$session->opened_at->format('H:i').' · '.$summary['sales_count'].' transaksi',
            'href' => $user->can('pos.sessions.view') ? route('pos.sessions.show', $session) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function grossProfit(CarbonImmutable $today): array
    {
        $totals = (new GrossProfitExport(['dari' => $today->startOfMonth()->toDateString(), 'sampai' => $today->toDateString()]))->totals();
        $margin = GroupedReport::percent($totals['gross_profit'], $totals['net_sales']);

        return self::stat([
            'label' => 'Laba kotor bulan ini', 'value' => Format::rupiah($totals['gross_profit']), 'icon' => 'arrow-trending-up',
            'color' => $totals['gross_profit'] < 0 ? 'danger' : 'success',
            'hint' => ($margin !== null ? 'Margin '.Format::jumlah($margin).'% · ' : '').'penjualan bersih '.Format::rupiah($totals['net_sales']),
            'href' => route('reports.gross-profit'),
        ]);
    }

    /** @return array<string, mixed> */
    private function recentSales(User $user): array
    {
        $scope = $user->can('pos.transactions.view') ? 'all' : 'own';

        return ['type' => 'recent-sales', 'recentScope' => $scope, 'recentSales' => $this->dashboard->recentSales($scope === 'own' ? $user : null)];
    }

    /** @return array<string, mixed> */
    private function profitMonth(CarbonImmutable $today): array
    {
        $reports = app(FinancialReportService::class);
        $profit = $reports->profitOf($reports->sums([], $today->startOfMonth()->toDateString(), $today->toDateString(), [FinancialReportService::CLOSING])) / 100;

        return self::stat([
            'label' => 'Laba bersih bulan ini', 'value' => Format::rupiah($profit), 'icon' => 'scale',
            'color' => $profit < 0 ? 'danger' : 'success',
            'hint' => 'Jurnal posted '.$today->startOfMonth()->format('d').'–'.Format::tanggal($today),
            'href' => route('financial-reports.index'),
        ]);
    }

    /** @return array<string, mixed> */
    private function receivables(CarbonImmutable $today): array
    {
        $sales = fn () => Sale::query()->outstanding();
        $invoices = fn () => Invoice::query()->ofType(InvoiceType::Sales)->outstanding();

        $open = (float) $sales()->sum('balance') + (float) $invoices()->sum('balance');
        $overdueCount = $sales()->whereNotNull('due_date')->whereDate('due_date', '<', $today)->count()
            + $invoices()->whereNotNull('due_date')->whereDate('due_date', '<', $today)->count();
        $overdue = (float) $sales()->whereNotNull('due_date')->whereDate('due_date', '<', $today)->sum('balance')
            + (float) $invoices()->whereNotNull('due_date')->whereDate('due_date', '<', $today)->sum('balance');

        return self::stat([
            'label' => 'Piutang jatuh tempo', 'value' => Format::rupiah($overdue), 'icon' => 'clock',
            'color' => $overdueCount > 0 ? 'danger' : 'neutral',
            'hint' => ($overdueCount > 0 ? $overdueCount.' dokumen lewat jatuh tempo · ' : '').'piutang terbuka '.Format::rupiah($open),
            'href' => route('receivables.index'),
        ]);
    }

    /** @return array<string, mixed> */
    private function payables(User $user, CarbonImmutable $today): array
    {
        $p = $this->dashboard->payables($today);
        $days = DashboardService::PAYABLE_WARNING_DAYS;

        return self::stat([
            'label' => 'Hutang jatuh tempo', 'value' => Format::rupiah($p['overdue_total']), 'icon' => 'calendar-days',
            'color' => $p['overdue_count'] > 0 ? 'danger' : 'neutral',
            'hint' => ($p['overdue_count'] > 0 ? $p['overdue_count'].' faktur · ' : '')
                .($p['upcoming_count'] > 0 ? Format::rupiah($p['upcoming_total'])." jatuh tempo {$days} hari lagi" : "Tidak ada yang jatuh tempo {$days} hari ke depan"),
            'href' => $user->can('purchasing.invoices.view') ? route('purchases.index') : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function cashBank(): array
    {
        $accounts = CashBankAccount::query()->available()->active()->ordered()->get();
        $balances = app(CashBankAccountService::class)->balances($accounts);

        return ['type' => 'cash-bank', 'accounts' => $accounts->map(fn (CashBankAccount $a) => [
            'label' => $a->label(), 'balance' => $balances[$a->id] / 100,
        ])->all(), 'total' => array_sum($balances) / 100];
    }

    /** @return array{count: int, items: Collection<int, Product>} */
    private function lowStock(): array
    {
        return $this->memo['lowStock'] ??= $this->dashboard->lowStock();
    }

    /** @return array<string, mixed> */
    private function lowStockStat(): array
    {
        $count = $this->lowStock()['count'];

        return self::stat([
            'label' => 'Stok menipis', 'value' => number_format($count, 0, ',', '.').' produk', 'icon' => 'exclamation-triangle',
            'color' => $count > 0 ? 'warning' : 'success',
            'hint' => $count > 0 ? 'Stok di bawah atau sama dengan minimum' : 'Semua stok di atas minimum',
            'href' => route('stock.index', ['stok' => 'menipis']),
        ]);
    }

    /** @return array<string, mixed> */
    private function inventoryValue(CarbonImmutable $today): array
    {
        $totals = (new InventoryValuationExport(['per' => $today->toDateString()]))->totals();

        return self::stat([
            'label' => 'Nilai persediaan', 'value' => Format::rupiah($totals['value']), 'icon' => 'cube', 'color' => 'info',
            'hint' => number_format($totals['items'], 0, ',', '.').' produk bersisa stok', 'href' => route('reports.stock.valuation'),
        ]);
    }

    /** @return array<string, mixed> */
    private function expiringLots(): array
    {
        $list = new ExpiringLotsExport([]);
        $count = $list->query()->count();
        $expired = $list->query()->whereDate('expiry_date', '<', today()->toDateString())->count();

        return self::stat([
            'label' => 'Batch kedaluwarsa', 'value' => number_format($count, 0, ',', '.').' batch', 'icon' => 'clock',
            'color' => $expired > 0 ? 'danger' : ($count > 0 ? 'warning' : 'success'),
            'hint' => $expired > 0 ? "{$expired} sudah lewat · sisanya dalam {$list->days()} hari" : "Kedaluwarsa dalam {$list->days()} hari ke depan",
            'href' => route('stock.expiring'),
        ]);
    }

    /** @return array<string, mixed> */
    private function incomingTransfers(): array
    {
        $count = StockTransfer::query()->visible()->where('status', StockTransferStatus::InTransit->value)->count();

        return self::stat([
            'label' => 'Transfer dalam perjalanan', 'value' => number_format($count, 0, ',', '.').' transfer', 'icon' => 'truck',
            'color' => $count > 0 ? 'warning' : 'neutral',
            'hint' => $count > 0 ? 'Menunggu diterima gudang tujuan' : 'Semua transfer sudah diterima',
            'href' => route('stock-transfers.index', ['status' => StockTransferStatus::InTransit->value]),
        ]);
    }

    /** @return array<string, mixed> */
    private function openOrders(): array
    {
        $open = PurchaseOrder::query()->whereIn('status', [PurchaseOrderStatus::Submitted->value, PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::Partial->value]);
        $count = (clone $open)->count();
        $waiting = (clone $open)->where('status', PurchaseOrderStatus::Submitted->value)->count();

        return self::stat([
            'label' => 'Purchase order terbuka', 'value' => number_format($count, 0, ',', '.').' PO', 'icon' => 'clipboard-document-list', 'color' => 'info',
            'hint' => $waiting > 0 ? "{$waiting} menunggu persetujuan" : 'Menunggu barang diterima',
            'href' => route('purchase-orders.index'),
        ]);
    }

    /** @return array<string, mixed> */
    private function employees(): array
    {
        $count = Employee::query()->where('is_active', true)->count();

        return self::stat([
            'label' => 'Karyawan aktif', 'value' => number_format($count, 0, ',', '.').' orang', 'icon' => 'user-group', 'color' => 'info',
            'href' => route('employees.index', ['status' => 'aktif']),
        ]);
    }

    /** @return array<string, mixed> */
    private function attendanceToday(CarbonImmutable $today): array
    {
        $active = Employee::query()->where('is_active', true)->select('id');
        $byStatus = Absensi::query()->whereDate('tanggal', $today->toDateString())->whereIn('employee_id', $active)
            ->selectRaw('status, COUNT(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status')->map(fn ($n) => (int) $n);
        $total = Employee::query()->where('is_active', true)->count();
        $away = $byStatus->only([StatusAbsensi::Izin->value, StatusAbsensi::Sakit->value, StatusAbsensi::Cuti->value])->sum();

        return ['type' => 'attendance', 'total' => $total, 'rows' => [
            ['label' => 'Hadir tepat waktu', 'count' => $byStatus[StatusAbsensi::Hadir->value] ?? 0, 'color' => 'success'],
            ['label' => 'Terlambat', 'count' => $byStatus[StatusAbsensi::Terlambat->value] ?? 0, 'color' => 'warning'],
            ['label' => 'Izin, sakit, atau cuti', 'count' => $away, 'color' => 'info'],
            ['label' => 'Alpa', 'count' => $byStatus[StatusAbsensi::Alpa->value] ?? 0, 'color' => 'danger'],
            ['label' => 'Belum tercatat', 'count' => max(0, $total - $byStatus->sum()), 'color' => 'neutral'],
        ]];
    }

    /** @return array<string, mixed> */
    private function leaves(User $user, CarbonImmutable $today): array
    {
        $pending = Cuti::query()->perluDiputuskanOleh($user)->count();
        $onLeave = Cuti::query()->where('status', StatusCuti::Disetujui->value)
            ->whereDate('tanggal_mulai', '<=', $today->toDateString())->whereDate('tanggal_selesai', '>=', $today->toDateString())->count();

        return self::stat([
            'label' => 'Cuti menunggu keputusan', 'value' => number_format($pending, 0, ',', '.').' pengajuan', 'icon' => 'calendar',
            'color' => $pending > 0 ? 'warning' : 'neutral',
            'hint' => $onLeave > 0 ? "{$onLeave} karyawan sedang cuti hari ini" : 'Tidak ada yang cuti hari ini',
            'href' => route('leaves.index'),
        ]);
    }

    /** @return array<string, mixed> */
    private function contracts(): array
    {
        $query = app(EmployeeContractService::class)->expiring(30);

        return ['type' => 'contracts', 'count' => (clone $query)->count(), 'contracts' => $query->limit(5)->get()];
    }

    /** @return array<string, mixed> */
    private function approvals(User $user): array
    {
        $count = app(ApprovalService::class)->inbox($user)->count();

        return self::stat([
            'label' => 'Menunggu persetujuan saya', 'value' => number_format($count, 0, ',', '.').' dokumen', 'icon' => 'check-badge',
            'color' => $count > 0 ? 'warning' : 'neutral',
            'hint' => $count > 0 ? 'Buka kotak persetujuan untuk memutuskan' : 'Tidak ada yang menunggu Anda',
            'href' => route('approvals.index'),
        ]);
    }
}
