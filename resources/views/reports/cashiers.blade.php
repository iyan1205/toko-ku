{{-- Kinerja kasir (App\Exports\Reports\CashierPerformanceExport). --}}
@use('App\Support\Format')
@use('App\Exports\Reports\CashierPerformanceExport')

@php
    $rata = CashierPerformanceExport::average($totals['sales_total'], $totals['transactions']);
@endphp

<x-app-layout>
    <x-slot name="header">Kinerja Kasir</x-slot>
    <x-slot name="description">Transaksi, penjualan, pembatalan, retur, dan selisih kas per kasir.</x-slot>
    <x-slot name="actions">
        @can('reports.cashiers.export')
            <x-ui.export-menu :href="route('reports.cashiers.export')" />
        @endcan
    </x-slot>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat-card label="Penjualan" :value="Format::rupiah($totals['sales_total'])" icon="banknotes"
                        :hint="Format::jumlah($totals['transactions']).' transaksi · '.Format::jumlah($totals['cashiers']).' kasir'" />
        <x-ui.stat-card label="Rata-rata per transaksi" :value="$rata !== null ? Format::rupiah($rata) : '—'" icon="receipt-percent" color="info"
                        :hint="Format::tanggal($list->from()).' s.d. '.Format::tanggal($list->to())" />
        <x-ui.stat-card label="Dibatalkan" :value="Format::jumlah($totals['void_count']).' transaksi'" icon="x-circle" color="warning"
                        :hint="Format::rupiah($totals['void_total']).' · retur '.Format::rupiah($totals['return_total'])" />
        <x-ui.stat-card label="Selisih kas" :value="Format::rupiah($totals['cash_difference'])" icon="scale" :color="$totals['cash_difference'] < 0 ? 'danger' : 'neutral'"
                        :hint="Format::jumlah($totals['sessions_with_difference']).' dari '.Format::jumlah($totals['sessions']).' sesi berselisih'" />
    </div>

    <x-ui.table :paginator="$rows">
        <x-slot:toolbar>
            <x-ui.filter-bar placeholder="Cari nama kasir">
                <x-ui.input name="dari" label="Dari tanggal" hide-label type="date" :value="$filter['dari']" />
                <x-ui.input name="sampai" label="Sampai tanggal" hide-label type="date" :value="$filter['sampai']" />
                <x-ui.select name="gudang" label="Gudang" hide-label :options="$gudang->pluck('name', 'id')" :selected="$filter['gudang'] ?? null" placeholder="Semua gudang" />
            </x-ui.filter-bar>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.table.th sort="name">Kasir</x-ui.table.th>
            <x-ui.table.th align="right" sort="transactions">Transaksi</x-ui.table.th>
            <x-ui.table.th align="right" sort="sales">Penjualan</x-ui.table.th>
            <x-ui.table.th align="right" sort="average">Rata-rata</x-ui.table.th>
            <x-ui.table.th align="right">Diskon</x-ui.table.th>
            <x-ui.table.th align="right" sort="void">Dibatalkan</x-ui.table.th>
            <x-ui.table.th align="right">Retur</x-ui.table.th>
            <x-ui.table.th align="right" sort="difference">Selisih kas</x-ui.table.th>
        </x-slot:head>
        @forelse ($rows as $u)
            @php
                $rataKasir = CashierPerformanceExport::average((float) $u->sales_total, (float) $u->transactions);
            @endphp
            <tr>
                <x-ui.table.td>
                    <span class="font-medium text-slate-900">{{ $u->name }}</span>
                    @if ($u->deleted_at)
                        <span class="block text-xs text-slate-500">Pengguna dihapus</span>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td align="right" numeric>{{ Format::jumlah($u->transactions) }}</x-ui.table.td>
                <x-ui.table.td align="right" numeric class="font-medium text-slate-900">@rupiah($u->sales_total)</x-ui.table.td>
                <x-ui.table.td align="right" numeric muted>{{ $rataKasir !== null ? Format::rupiah($rataKasir) : '—' }}</x-ui.table.td>
                <x-ui.table.td align="right" numeric muted>@rupiah($u->discount_total)</x-ui.table.td>
                <x-ui.table.td align="right" numeric>
                    {{ Format::jumlah($u->void_count) }}
                    @if ((float) $u->void_total > 0)
                        <span class="block text-xs text-slate-500">{{ Format::rupiah($u->void_total) }}</span>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td align="right" numeric muted>
                    {{ (float) $u->return_total > 0 ? Format::rupiah($u->return_total) : '—' }}
                    @if ((int) $u->return_count > 0)
                        <span class="block text-xs text-slate-500">{{ Format::jumlah($u->return_count) }} retur</span>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td align="right" numeric @class(['text-danger-600 font-medium' => (float) $u->cash_difference < 0])>
                    {{ (int) $u->sessions > 0 ? Format::rupiah($u->cash_difference) : '—' }}
                    @if ((int) $u->sessions > 0)
                        <span class="block text-xs text-slate-500">{{ Format::jumlah($u->sessions_with_difference) }}/{{ Format::jumlah($u->sessions) }} sesi berselisih</span>
                    @endif
                </x-ui.table.td>
            </tr>
        @empty
            <x-ui.table.empty colspan="8" icon="user-group" title="Tidak ada aktivitas kasir pada periode ini" description="Ubah periode atau gudang." />
        @endforelse
    </x-ui.table>

    <p class="mt-3 text-xs text-slate-500">
        Penjualan termasuk pajak, menurut waktu transaksi. Retur = retur yang disetujui dalam periode atas penjualan kasir itu.
        Selisih kas = uang fisik − uang seharusnya saat sesi ditutup (minus berarti kurang setor); sesi dihitung menurut waktu dibuka.
    </p>
</x-app-layout>
