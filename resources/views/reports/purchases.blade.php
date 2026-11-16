{{-- Laporan pembelian per supplier/produk/kategori/tanggal/bulan (App\Exports\Reports\PurchaseReportExport). --}}
@use('App\Support\Format')
@use('App\Exports\Reports\PurchaseReportExport')

@php
    $kelompok = $list->group();
    $perProduk = $kelompok === 'produk';
    $kolom = 5 + ($perProduk ? 3 : 0) + ($list->showsDocumentCount() ? 1 : 0);
@endphp

<x-app-layout>
    <x-slot name="header">Laporan Pembelian</x-slot>
    <x-slot name="description">Nilai pembelian dari faktur yang selesai, dikurangi retur pembelian yang disetujui pada periode yang sama.</x-slot>
    <x-slot name="actions">
        @can('reports.purchases.export')
            <x-ui.export-menu :href="route('reports.purchases.export')" />
        @endcan
    </x-slot>

    @include('reports.partials.group-tabs', ['groups' => PurchaseReportExport::groups(), 'current' => $kelompok])

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat-card label="Pembelian" :value="Format::rupiah($totals['purchase_value'])" icon="shopping-cart" :hint="Format::tanggal($list->from()).' s.d. '.Format::tanggal($list->to())" />
        <x-ui.stat-card label="Retur pembelian" :value="Format::rupiah($totals['return_value'])" icon="arrow-uturn-left" color="warning" hint="Disetujui dalam periode" />
        <x-ui.stat-card label="Pembelian bersih" :value="Format::rupiah($totals['net_value'])" icon="banknotes" color="info" hint="Di luar PPN" />
        <x-ui.stat-card label="PPN masukan" :value="Format::rupiah($totals['tax_value'])" icon="receipt-percent" color="neutral" :hint="$list->showsDocumentCount() ? Format::jumlah($totals['documents']).' faktur' : null" />
    </div>

    <x-ui.table :paginator="$rows">
        <x-slot:toolbar>
            <x-ui.filter-bar placeholder="Cari produk atau SKU">
                <input type="hidden" name="kelompok" value="{{ $kelompok }}">
                <x-ui.input name="dari" label="Dari tanggal" hide-label type="date" :value="$filter['dari']" />
                <x-ui.input name="sampai" label="Sampai tanggal" hide-label type="date" :value="$filter['sampai']" />
                <x-ui.select name="supplier" label="Supplier" hide-label :options="$supplier" :selected="$filter['supplier'] ?? null" placeholder="Semua supplier" />
                <x-ui.select name="gudang" label="Gudang" hide-label :options="$gudang->pluck('name', 'id')" :selected="$filter['gudang'] ?? null" placeholder="Semua gudang" />
                <x-ui.select name="kategori" label="Kategori" hide-label :options="$kategori" :selected="$filter['kategori'] ?? null" placeholder="Semua kategori" />
            </x-ui.filter-bar>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.table.th sort="label">{{ $list->groupLabel() }}</x-ui.table.th>
            @if ($perProduk)
                <x-ui.table.th align="right">Dibeli</x-ui.table.th>
                <x-ui.table.th align="right">Diretur</x-ui.table.th>
                <x-ui.table.th align="right">Harga rata-rata</x-ui.table.th>
            @endif
            @if ($list->showsDocumentCount())
                <x-ui.table.th align="right">Faktur</x-ui.table.th>
            @endif
            <x-ui.table.th align="right" sort="purchase">Pembelian</x-ui.table.th>
            <x-ui.table.th align="right" sort="return">Retur</x-ui.table.th>
            <x-ui.table.th align="right" sort="net">Bersih</x-ui.table.th>
            <x-ui.table.th align="right">PPN</x-ui.table.th>
        </x-slot:head>
        @forelse ($rows as $r)
            <tr>
                <x-ui.table.td>
                    <span class="font-medium text-slate-900">{{ $list->label($r) }}</span>
                    @if ($perProduk)
                        <span class="block text-xs text-slate-500">{{ $r->sku }}{{ $r->category_name ? ' · '.$r->category_name : '' }}</span>
                    @endif
                </x-ui.table.td>
                @if ($perProduk)
                    <x-ui.table.td align="right" numeric>{{ Format::jumlah($r->qty) }} <span class="text-xs text-slate-500">{{ $r->unit_name }}</span></x-ui.table.td>
                    <x-ui.table.td align="right" numeric muted>{{ (float) $r->returned_qty > 0 ? Format::jumlah($r->returned_qty) : '—' }}</x-ui.table.td>
                    <x-ui.table.td align="right" numeric muted>{{ ($harga = PurchaseReportExport::averagePrice($r)) !== null ? Format::rupiah($harga) : '—' }}</x-ui.table.td>
                @endif
                @if ($list->showsDocumentCount())
                    <x-ui.table.td align="right" numeric muted>{{ Format::jumlah($r->documents) }}</x-ui.table.td>
                @endif
                <x-ui.table.td align="right" numeric>@rupiah($r->purchase_value)</x-ui.table.td>
                <x-ui.table.td align="right" numeric muted>{{ (float) $r->return_value > 0 ? Format::rupiah($r->return_value) : '—' }}</x-ui.table.td>
                <x-ui.table.td align="right" numeric class="font-medium text-slate-900">@rupiah($r->net_value)</x-ui.table.td>
                <x-ui.table.td align="right" numeric muted>@rupiah($r->tax_value)</x-ui.table.td>
            </tr>
        @empty
            <x-ui.table.empty :colspan="$kolom" icon="shopping-cart" title="Tidak ada pembelian pada periode ini" description="Ubah periode, supplier, gudang, atau kategori." />
        @endforelse
    </x-ui.table>

    <p class="mt-3 text-xs text-slate-500">
        Pembelian = nilai baris faktur setelah diskon faktur dan biaya lain dibagi ke setiap baris, di luar PPN (sama dengan nilai yang masuk persediaan).
        Faktur dihitung menurut tanggal faktur; retur menurut tanggal disetujui. Faktur yang dibatalkan tidak dihitung.
    </p>
</x-app-layout>
