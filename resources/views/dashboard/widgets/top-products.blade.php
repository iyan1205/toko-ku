{{-- Produk terlaris 7/30 hari menurut omzet. --}}
@use('App\Support\Format')
<div class="h-full" x-data="{ periode: 7 }">
    <x-ui.card :padding="false" class="h-full">
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Produk terlaris</h2>
                <p class="mt-0.5 text-sm text-slate-500"><span x-text="periode">7</span> hari terakhir, menurut omzet</p>
            </div>
            <div class="inline-flex shrink-0 rounded-lg border border-slate-200 p-0.5 text-xs font-medium" role="group" aria-label="Rentang produk terlaris">
                @foreach ([7, 30] as $hari)
                    <button type="button" x-on:click="periode = {{ $hari }}" x-bind:aria-pressed="periode === {{ $hari }}"
                            x-bind:class="periode === {{ $hari }} ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                            class="rounded-md px-2 py-1 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">{{ $hari }}h</button>
                @endforeach
            </div>
        </div>
        @foreach ($w['topProducts'] as $hari => $produk)
            <div x-show="periode === {{ $hari }}" @if ($hari !== 7) x-cloak @endif>
                @forelse ($produk as $i => $p)
                    <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-b-0">
                        <span class="w-5 shrink-0 text-right text-sm tabular-nums text-slate-400">{{ $i + 1 }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-900">{{ $p['nama'] }}</p>
                            <p class="text-xs text-slate-500">{{ Format::jumlah($p['jumlah']) }} {{ $p['satuan'] }} terjual</p>
                        </div>
                        <span class="shrink-0 text-sm font-medium tabular-nums text-slate-900">{{ Format::rupiah($p['omzet']) }}</span>
                    </div>
                @empty
                    <x-ui.empty-state icon="trophy" title="Belum ada penjualan" description="Produk terlaris muncul setelah ada transaksi." />
                @endforelse
            </div>
        @endforeach
    </x-ui.card>
</div>
