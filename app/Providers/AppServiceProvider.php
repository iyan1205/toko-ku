<?php

namespace App\Providers;

use App\Models\AttendanceCorrection;
use App\Models\CashBankAccount;
use App\Models\CashTransaction;
use App\Models\Cuti;
use App\Models\DepreciationRun;
use App\Models\EmployeeDocument;
use App\Models\FiscalYearClosing;
use App\Models\FixedAsset;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\OpeningBalance;
use App\Models\OvertimeRequest;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\ReimbursementRequest;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Settlement;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockTransfer;
use App\Models\User;
use App\Policies\ProductPolicy;
use App\Policies\RolePolicy;
use App\Services\Accounting\FiscalPeriodService;
use App\Services\Settings\PaymentMethodService;
use App\Support\CurrentBranch;
use App\Support\QueueHealth;
use App\Support\SettingStore;
use App\View\Composers\NavigationComposer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Dibaca berkali-kali dalam satu request (helper setting(), label metode bayar,
        // cabang aktif di topbar): satu instance per request, dibuat ulang di request berikutnya.
        $this->app->scoped(SettingStore::class);
        $this->app->scoped(PaymentMethodService::class);
        $this->app->scoped(CurrentBranch::class);
        $this->app->scoped(FiscalPeriodService::class);
    }

    public function boot(): void
    {
        // Pengaman N+1 (Fase 19): di APP_ENV=local, relasi yang dimuat malas di dalam perulangan dicatat ke log.
        if ($this->app->isLocal()) {
            Model::preventLazyLoading();
            Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => Log::warning('Lazy loading (N+1): '.$model::class."::{$relation}", [
                'url' => $this->app->runningInConsole() ? null : request()->fullUrl(),
            ]));
        }

        // Super Admin melewati semua pengecekan izin.
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);

        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);

        // reference_type di stock_movements (dan payable_type di payments, approvable_type, attachable_type) memakai nama pendek.
        Relation::morphMap([
            'stock_opname' => StockOpname::class,
            'purchase' => Purchase::class,
            'purchase_order' => PurchaseOrder::class,
            'sale' => Sale::class,
            'stock_transfer' => StockTransfer::class,
            'goods_receipt' => GoodsReceipt::class,
            'purchase_return' => PurchaseReturn::class,
            'sale_return' => SaleReturn::class,
            'payment' => Payment::class,
            'journal' => Journal::class,
            'opening_balance' => OpeningBalance::class,
            'stock_movement' => StockMovement::class,
            'cash_bank_account' => CashBankAccount::class,
            'cash_transaction' => CashTransaction::class,
            'invoice' => Invoice::class,
            'settlement' => Settlement::class,
            'fixed_asset' => FixedAsset::class,
            'depreciation_run' => DepreciationRun::class,
            'fiscal_year_closing' => FiscalYearClosing::class,
            'employee_document' => EmployeeDocument::class,
            'overtime_request' => OvertimeRequest::class,
            'reimbursement_request' => ReimbursementRequest::class,
            'attendance_correction' => AttendanceCorrection::class,
            'leave' => Cuti::class,
        ]);

        // Tanda hidup queue worker untuk Pengaturan → Sistem dan ekspor besar (lihat QueueHealth).
        Queue::looping(fn () => QueueHealth::workerBeat());

        // Menu sidebar, breadcrumb, notifikasi stok, dan nama toko untuk layout aplikasi & kasir.
        View::composer(['layouts.app', 'layouts.pos'], NavigationComposer::class);

        // @rupiah($nilai) dan @tanggal($tanggal) di Blade.
        Blade::directive('rupiah', fn (string $ekspresi) => '<?php echo \App\Support\Format::rupiah('.$ekspresi.'); ?>');
        Blade::directive('tanggal', fn (string $ekspresi) => '<?php echo \App\Support\Format::tanggal('.$ekspresi.'); ?>');
    }
}
