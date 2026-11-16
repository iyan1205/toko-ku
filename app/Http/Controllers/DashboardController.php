<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardLayoutService;
use App\Services\Dashboard\DashboardWidgetService;
use App\Support\Menu;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard untuk semua pengguna login: widget sesuai peran atau susunan pilihan pengguna
 * (DashboardLayoutService), hanya widget yang boleh dilihat. Tanpa widget: pintasan modul.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardLayoutService $layouts, DashboardWidgetService $widgets): View
    {
        $user = $request->user();
        $keys = $layouts->layout($user);

        return view('dashboard', [
            'widgets' => $widgets->many($user, $keys),
            'sizes' => array_map(fn (array $widget) => $widget['size'], config('dashboard.widgets')),
            'menu' => $keys === [] ? Menu::links($user)->reject(fn (array $item) => $item['key'] === 'dashboard')->values() : collect(),
        ]);
    }
}
