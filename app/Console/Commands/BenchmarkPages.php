<?php

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Ukur waktu halaman berat (Fase 19): setiap halaman dibuka lewat HTTP kernel sebagai pengguna
 * tertentu, dua kali (dingin & hangat), lalu dicatat waktu, jumlah query, dan query terlambat.
 * Dipakai bersama dev:data-dummy. Ditolak di APP_ENV=production.
 *
 *   php artisan dev:benchmark
 *   php artisan dev:benchmark --halaman=reports.gross-profit --sql
 */
class BenchmarkPages extends Command
{
    protected $signature = 'dev:benchmark
        {--user= : Email pengguna (bawaan: Super Admin pertama)}
        {--halaman=* : Nama route yang diukur (bawaan: semua halaman berat)}
        {--sql : Tampilkan SQL query terlambat}';

    protected $description = 'Ukur waktu dan jumlah query halaman-halaman berat (untuk uji performa dengan data dummy).';

    /** @return array<string, array<string, mixed>> nama route => parameter */
    private function pages(): array
    {
        $year = ['dari' => today()->subYear()->toDateString(), 'sampai' => today()->toDateString()];

        return [
            'dashboard' => [],
            'sales.index' => [],
            'reports.index' => [],
            'reports.gross-profit' => [],
            'reports.gross-profit#tahun' => ['kelompok' => 'bulan'] + $year,
            'reports.cashiers' => [],
            'reports.purchases' => [],
            'reports.builder' => ['sumber' => 'penjualan-item', 'kolom' => ['jumlah', 'nilai', 'laba'], 'kelompok' => '@bulan'] + $year,
            'reports.stock.valuation' => [],
            'reports.stock.turnover' => [],
            'stock.movements' => [],
            'journals.index' => [],
            'activity-log.index' => [],
        ];
    }

    public function handle(Kernel $kernel): int
    {
        if (app()->isProduction()) {
            $this->error('Benchmark tidak dijalankan di production.');

            return self::FAILURE;
        }

        $user = $this->option('user')
            ? User::query()->where('email', $this->option('user'))->firstOrFail()
            : User::role(RoleName::SuperAdmin->value)->firstOrFail();
        $only = (array) $this->option('halaman');
        $pages = array_filter($this->pages(), fn (string $name) => $only === [] || in_array(explode('#', $name)[0], $only, true), ARRAY_FILTER_USE_KEY);

        $this->info('Data: '.number_format(DB::table('sales')->count(), 0, ',', '.').' penjualan, '
            .number_format(DB::table('sale_items')->count(), 0, ',', '.').' baris, '
            .number_format(DB::table('stock_movements')->count(), 0, ',', '.').' mutasi stok. Pengguna: '.$user->email);

        $queries = [];
        DB::listen(function (QueryExecuted $q) use (&$queries) {
            $queries[] = ['ms' => $q->time, 'sql' => $q->sql];
        });

        $rows = [];
        foreach ($pages as $name => $params) {
            $route = explode('#', $name)[0];
            $url = route($route, $params);
            $results = [];
            foreach (['dingin', 'hangat'] as $pass) {
                $queries = [];
                Auth::guard('web')->setUser($user);
                $started = hrtime(true);
                $response = $kernel->handle($request = Request::create($url, 'GET'));
                $ms = (hrtime(true) - $started) / 1e6;
                $kernel->terminate($request, $response);
                $slowest = collect($queries)->sortByDesc('ms')->first();
                $results[$pass] = [$ms, count($queries), collect($queries)->sum('ms'), $slowest, $response->getStatusCode()];
                app()->forgetScopedInstances();
            }
            [$ms, $count, $dbMs, $slowest, $status] = $results['hangat'];
            $rows[] = [
                $name, $status, number_format($results['dingin'][0], 0, ',', '.'), number_format($ms, 0, ',', '.'),
                $count, number_format($dbMs, 0, ',', '.'), number_format((float) ($slowest['ms'] ?? 0), 0, ',', '.'),
            ];
            if ($this->option('sql') && $slowest) {
                $this->line("<comment>{$name}</comment> ({$slowest['ms']} ms): ".mb_substr($slowest['sql'], 0, 600));
            }
        }

        $this->table(['Halaman', 'HTTP', 'Dingin (ms)', 'Hangat (ms)', 'Query', 'Total DB (ms)', 'Query terlama (ms)'], $rows);

        return self::SUCCESS;
    }
}
