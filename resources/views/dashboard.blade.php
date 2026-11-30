{{--
    Dashboard berisi widget (config/dashboard.php) sesuai peran dan pilihan pengguna
    (DashboardLayoutService). Data tiap widget dari DashboardWidgetService; tampilannya di
    resources/views/dashboard/widgets/{type}.blade.php. Tanpa widget: pintasan modul.
--}}
@php
    $jam = (int) now()->format('G');
    $sapaan = $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 18 ? 'Selamat sore' : 'Selamat malam'));
    $lebar = [
        'stat' => 'col-span-12 sm:col-span-6 xl:col-span-3',
        'third' => 'col-span-12 lg:col-span-6 xl:col-span-4',
        'wide' => 'col-span-12 xl:col-span-8',
        'full' => 'col-span-12',
    ];
@endphp

<x-app-layout>
    <x-slot name="header">{{ $sapaan }}, {{ auth()->user()->name }}</x-slot>
    <x-slot name="description">
        {{ auth()->user()->namaPeran() }} · {{ now()->locale('id')->translatedFormat('l, d M Y') }}
    </x-slot>
    <x-slot name="actions">
        <x-ui.button :href="route('dashboard.customize')" variant="secondary" icon="adjustments-horizontal">Atur dashboard</x-ui.button>
        @can('pos.transactions.create')
            <x-ui.button :href="route('pos.index')" icon="shopping-cart">Transaksi baru</x-ui.button>
        @endcan
    </x-slot>

    @if ($widgets === [])
        <div class="mb-6 rounded-xl border border-dashed border-slate-300 bg-white px-5 py-4 text-sm text-slate-600">
            Belum ada widget yang ditampilkan. <a href="{{ route('dashboard.customize') }}" class="font-medium text-primary-600 hover:text-primary-700">Atur dashboard</a> untuk memilih ringkasan yang ingin dilihat.
        </div>
        @include('dashboard.widgets.shortcuts', ['w' => ['menu' => $menu]])
    @else
        <div class="grid grid-flow-row-dense grid-cols-12 gap-4 lg:gap-6">
            @foreach ($widgets as $key => $w)
                <div class="{{ $lebar[$sizes[$key] ?? 'third'] ?? $lebar['third'] }}" data-widget="{{ $key }}">
                    @include('dashboard.widgets.'.$w['type'], ['w' => $w])
                </div>
            @endforeach
        </div>
    @endif
</x-app-layout>
