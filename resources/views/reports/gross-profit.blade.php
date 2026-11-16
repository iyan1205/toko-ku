{{-- Laba kotor per produk/kategori/kasir/tanggal/bulan (App\Exports\Reports\GrossProfitExport). --}}
@use('App\Support\Format')
@use('App\Exports\Reports\GrossProfitExport')

@php
    $kelompok = $list->group();
    $perProduk = $kelompok === 'produk';
    $margin = GrossProfitExport::percent($totals['gross_profit'], $totals['net_sales']);
@endphp

<x-app-layout>
    <x-slot name="header">Laporan Laba Kotor</x-slot>
    <x-slot name="description">Penjualan bersih (di luar pajak, setelah diskon dan retur) dikurangi harga pokok penjualan.</x-slot>
    <x-slot name="actions">
        @can('reports.gross-profit.export')
            <x-ui.export-menu :href="route('reports.gross-profit.export')" />
        @endcan
    </x-slot>

    @include('reports.partials.group-tabs', ['groups' => GrossProfitExport::groups(), 'current' => $kelompok])

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat-card label="Penjualan bersih" :value="Format::rupiah($totals['net_sales'])" icon="banknotes" :hint="'Retur '.Format::rupiah($totals['return_value'])" />
        <x-ui.stat-card label="HPP" :value="Format::rupiah($totals['cost'])" icon="cube" color="neutral" :hint="Format::tanggal($list->from()).' s.d. '.Format::tanggal($list->to())" />
        <x-ui.stat-card label="Laba kotor" :value="Format::rupiah($totals['gross_profit'])" icon="arrow-trending-up" :color="$totals['gross_profit'] < 0 ? 'danger' : 'success'" />
        <x-ui.stat-card label="Margin" :value="$margin !== null ? Format::jumlah($margin).'%' : '—'" icon="chart-pie" color="info" hint="Laba kotor ÷ penjualan bersih" />
    </div>

    <x-ui.table :paginator="$rows">
        <x-slot:toolbar>
            <x-ui.filter-bar placeholder="Cari produk atau SKU">
                <input type="hidden" name="kelompok" value="{{ $kelompok }}">
                <x-ui.input name="dari" label="Dari tanggal" hide-label type="date" :value="$filter['dari']" />
                <x-ui.input name="sampai" label="Sampai tanggal" hide-label type="date" :value="$filter['sampai']" />
                <x-ui.select name="kasir" label="Kasir" hide-label :options="$kasir" :selected="$filter['kasir'] ?? null" placeholder="Semua kasir" />
                <x-ui.select name="gudang" label="Gudang" hide-label :options="$gudang->pluck('name', 'id')" :selected="$filter['gudang'] ?? null" placeholder="Semua gudang" />
                <x-ui.select name="kategori" label="Kategori" hide-label :options="$kategori" :selected="$filter['kategori'] ?? null" placeholder="Semua kategori" />
            </x-ui.filter-bar>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.table.th sort="label">{{ $list->groupLabel() }}</x-ui.table.th>
            @if ($perProduk)
                <x-ui.table.th align="right">Terjual bersih</x-ui.table.th>
            @endif
            <x-ui.table.th align="right" sort="net_sales">Penjualan bersih</x-ui.table.th>
            <x-ui.table.th align="right" sort="cost">HPP</x-ui.table.th>
            <x-ui.table.th align="right" sort="profit">Laba kotor</x-ui.table.th>
            <x-ui.table.th align="right" sort="margin">Margin</x-ui.table.th>
        </x-slot:head>
        @forelse ($rows as $r)
            @php
                $m = GrossProfitExport::percent((float) $r->gross_profit, (float) $r->net_sales);
            @endphp
            <tr>
                <x-ui.table.td>
                    <span class="font-medium text-slate-900">{{ $list->label($r) }}</span>
                    @if ($perProduk)
                        <span class="block text-xs text-slate-500">{{ $r->sku }}{{ $r->category_name ? ' · '.$r->category_name : '' }}</span>
                    @endif
                </x-ui.table.td>
                @if ($perProduk)
                    <x-ui.table.td align="right" numeric>{{ Format::jumlah($r->qty) }} <span class="text-xs text-slate-500">{{ $r->unit_name }}</span></x-ui.table.td>
                @endif
                <x-ui.table.td align="right" numeric>
                    @rupiah($r->net_sales)
                    @if ((float) $r->return_value > 0)
                        <span class="block text-xs text-slate-500">retur {{ Format::rupiah($r->return_value) }}</span>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td align="right" numeric muted>@rupiah($r->cost)</x-ui.table.td>
                <x-ui.table.td align="right" numeric @class(['font-medium', 'text-danger-600' => (float) $r->gross_profit < 0, 'text-slate-900' => (float) $r->gross_profit >= 0])>@rupiah($r->gross_profit)</x-ui.table.td>
                <x-ui.table.td align="right" numeric muted>{{ $m !== null ? Format::jumlah($m).'%' : '—' }}</x-ui.table.td>
            </tr>
        @empty
            <x-ui.table.empty :colspan="$perProduk ? 6 : 5" icon="chart-pie" title="Tidak ada penjualan pada periode ini" description="Ubah periode, kasir, gudang, atau kategori." />
        @endforelse
    </x-ui.table>

    <p class="mt-3 text-xs text-slate-500">
        Penjualan = bagian baris dari total transaksi di luar pajak, jadi diskon transaksi ikut terbagi ke setiap produk. HPP memakai biaya persediaan saat barang keluar (FIFO/rata-rata).
        Retur dihitung pada tanggal disetujui, mengurangi penjualan dan HPP. Penjualan yang dibatalkan tidak dihitung.
    </p>
</x-app-layout>
