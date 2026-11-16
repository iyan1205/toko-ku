<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardLayoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Atur dashboard: pilih dan urutkan widget milik sendiri, atau kembali ke susunan bawaan peran. */
class DashboardLayoutController extends Controller
{
    public function __construct(private readonly DashboardLayoutService $layouts) {}

    public function edit(Request $request): View
    {
        $user = $request->user();
        $shown = $this->layouts->layout($user);
        $available = $this->layouts->available($user);

        // Yang tampil dulu (urut tampil), lalu sisanya sesuai urutan config.
        $widgets = collect($shown)->map(fn (string $key) => $available[$key] + ['on' => true])
            ->concat($available->except($shown)->values()->map(fn (array $w) => $w + ['on' => false]))
            ->values();

        return view('dashboard.customize', [
            'widgets' => $widgets,
            'customized' => $this->layouts->isCustomized($user),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'widgets' => ['nullable', 'array', 'max:50'],
            'widgets.*' => ['string', 'max:50'],
        ]);

        $this->layouts->save($request->user(), $data['widgets'] ?? []);

        return redirect()->route('dashboard')->with('success', 'Susunan dashboard disimpan.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->layouts->reset($request->user());

        return redirect()->route('dashboard')->with('success', 'Dashboard kembali ke susunan bawaan peran Anda.');
    }
}
