{{-- Produk dengan stok paling sedikit dibanding minimumnya. --}}
@use('App\Support\Format')
<x-ui.card :padding="false" title="Perlu diisi ulang" class="h-full">
    @if ($w['lowStock']['count'] > 0)
        <x-slot:actions>
            <a href="{{ route('stock.index', ['stok' => 'menipis']) }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">Semua ({{ $w['lowStock']['count'] }})</a>
        </x-slot:actions>
    @endif

    @forelse ($w['lowStock']['items'] as $p)
        <a href="{{ route('stock.index', ['cari' => $p->name]) }}"
           class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 last:border-b-0 hover:bg-slate-50/70">
            <span class="min-w-0">
                <span class="block truncate text-sm font-medium text-slate-900">{{ $p->name }}</span>
                <span class="block text-xs text-slate-500">Sisa {{ Format::jumlah($p->stock) }} {{ $p->unit?->name }} · minimum {{ Format::jumlah($p->min_stock) }}</span>
            </span>
            @if ((float) $p->stock <= 0)
                <x-ui.badge color="danger">Habis</x-ui.badge>
            @else
                <x-ui.badge color="warning">Menipis</x-ui.badge>
            @endif
        </a>
    @empty
        <x-ui.empty-state icon="check-circle" title="Stok aman" description="Tidak ada produk di bawah stok minimum." />
    @endforelse
</x-ui.card>
