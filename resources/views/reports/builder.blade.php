{{--
    Laporan kustom (report builder): sumber data, kolom, periode, filter, pengelompokan; hasil memakai
    App\Exports\Reports\ReportBuilderExport (layar = Excel = PDF). Favorit = definisi tersimpan milik sendiri.
--}}
@use('App\Support\Format')
@use('App\Services\Reports\ReportBuilder')
@use('Illuminate\Support\Js')

@php
    $dikelompokkan = $definition['kelompok'] !== null;
    $tampil = fn (array $kolom, mixed $nilai) => match (true) {
        $nilai === null || $nilai === '' => '—',
        $kolom['type'] === 'money' => Format::rupiah($nilai),
        $kolom['type'] === 'qty' => Format::jumlah($nilai),
        $kolom['type'] === 'date' => Format::tanggal($nilai),
        $kolom['type'] === 'datetime' => Format::tanggal($nilai, true),
        default => $nilai,
    };
    $angka = fn (array $kolom) => in_array($kolom['type'], ['money', 'qty'], true);
    $totalKolom = collect($columns)->filter(fn ($c) => array_key_exists($c['key'], $totals) && ! in_array($c['key'], ['rows', 'source_rows'], true));
    $simpan = \Illuminate\Support\Arr::except($definition, ['dari', 'sampai']);
@endphp

<x-app-layout>
    <x-slot name="header">Laporan Kustom</x-slot>
    <x-slot name="description">Susun laporan sendiri dari data yang boleh Anda lihat, lalu tampilkan, ekspor, atau simpan sebagai favorit.</x-slot>
    @can('reports.builder.export')
        <x-slot name="actions">
            <x-ui.export-menu :href="route('reports.builder.export')" />
        </x-slot>
    @endcan

    @if ($saved->isNotEmpty())
        <div class="mb-6 flex flex-wrap items-center gap-2">
            <span class="text-sm font-medium text-slate-700">Favorit:</span>
            @foreach ($saved as $fav)
                <span @class(['inline-flex items-center gap-1 rounded-full border py-1 pl-3 pr-1 text-sm',
                    'border-primary-300 bg-primary-50 text-primary-800' => $current?->is($fav),
                    'border-slate-200 bg-white text-slate-700' => ! $current?->is($fav)])>
                    <a href="{{ route('reports.builder.saved.show', $fav) }}" class="hover:underline">{{ $fav->name }}</a>
                    @can('reports.builder.create')
                        <button type="button" class="grid h-6 w-6 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-danger-600"
                                x-data x-on:click="$dispatch('konfirmasi-hapus', { action: {{ Js::from(route('reports.builder.saved.destroy', $fav)) }}, nama: {{ Js::from('Favorit '.$fav->name) }}, pesan: 'akan dihapus dari daftar favorit.' })">
                            <x-ui.icon name="x-mark" class="h-3.5 w-3.5" />
                            <span class="sr-only">Hapus favorit {{ $fav->name }}</span>
                        </button>
                    @endcan
                </span>
            @endforeach
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert type="danger" class="mb-6" title="Susunan laporan belum benar">
            <ul class="list-disc pl-5">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    <x-ui.card class="mb-6">
        <form method="GET" action="{{ route('reports.builder') }}" class="grid gap-6">
            @if ($current)
                <input type="hidden" name="favorit" value="{{ $current->id }}">
            @endif
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.select name="sumber" label="Sumber data" :options="$sources" :selected="$definition['sumber']"
                             x-data x-on:change="window.location = {{ Js::from(route('reports.builder')) }} + '?sumber=' + encodeURIComponent($event.target.value)" />
                <x-ui.select name="kelompok" label="Kelompokkan per" :options="$groups" :selected="$definition['kelompok']" placeholder="Tidak dikelompokkan" />
                @if ($source['date'] !== null)
                    <x-ui.input name="dari" label="Dari tanggal" type="date" :value="$definition['dari']" />
                    <x-ui.input name="sampai" label="Sampai tanggal" type="date" :value="$definition['sampai']" />
                @endif
            </div>

            <fieldset>
                <legend class="text-sm font-medium text-slate-700">Kolom</legend>
                <p class="mt-0.5 text-xs text-slate-500">Saat dikelompokkan, kolom angka dijumlahkan (harga dirata-rata) dan kolom teks lain tidak ditampilkan.</p>
                <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($source['columns'] as $key => $kolom)
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="kolom[]" value="{{ $key }}" @checked(in_array($key, $definition['kolom'], true))
                                   class="h-4 w-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                            {{ $kolom['label'] }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset x-data="{
                    kondisi: {{ Js::from($definition['kondisi']) }},
                    info: {{ Js::from($columnInfo) }},
                    operator: {{ Js::from(ReportBuilder::OPERATORS) }},
                    maks: {{ (int) config('report-builder.max_conditions') }},
                    tambah() { const kolom = Object.keys(this.info)[0]; this.kondisi.push({ kolom, op: this.info[kolom].ops[0], nilai: '' }) },
                    gantiKolom(c) { if (! this.info[c.kolom].ops.includes(c.op)) c.op = this.info[c.kolom].ops[0]; c.nilai = '' },
                    jenisInput(c) { const t = this.info[c.kolom]?.type; return t === 'date' || t === 'datetime' ? 'date' : (t === 'money' || t === 'qty' || t === 'number' ? 'number' : 'text') },
                }">
                <legend class="text-sm font-medium text-slate-700">Filter</legend>
                <div class="mt-3 grid gap-3">
                    <template x-for="(c, i) in kondisi" :key="i">
                        <div class="grid gap-2 sm:grid-cols-[1fr_10rem_1fr_auto] sm:items-center">
                            <select x-bind:name="`kondisi[${i}][kolom]`" x-model="c.kolom" x-on:change="gantiKolom(c)" aria-label="Kolom filter"
                                    class="block w-full rounded-lg border border-slate-300 py-2 pl-3 pr-9 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500">
                                <template x-for="(k, key) in info" :key="key"><option x-bind:value="key" x-text="k.label" x-bind:selected="key === c.kolom"></option></template>
                            </select>
                            <select x-bind:name="`kondisi[${i}][op]`" x-model="c.op" aria-label="Operator filter"
                                    class="block w-full rounded-lg border border-slate-300 py-2 pl-3 pr-9 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500">
                                <template x-for="op in info[c.kolom].ops" :key="op"><option x-bind:value="op" x-text="operator[op]" x-bind:selected="op === c.op"></option></template>
                            </select>
                            <template x-if="info[c.kolom].options">
                                <select x-bind:name="`kondisi[${i}][nilai]`" x-model="c.nilai" aria-label="Nilai filter"
                                        class="block w-full rounded-lg border border-slate-300 py-2 pl-3 pr-9 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500">
                                    <option value="">Pilih…</option>
                                    <template x-for="(teks, nilai) in info[c.kolom].options" :key="nilai"><option x-bind:value="nilai" x-text="teks" x-bind:selected="String(nilai) === String(c.nilai)"></option></template>
                                </select>
                            </template>
                            <template x-if="! info[c.kolom].options">
                                <input x-bind:type="jenisInput(c)" x-bind:name="`kondisi[${i}][nilai]`" x-model="c.nilai" aria-label="Nilai filter" step="any"
                                       class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500">
                            </template>
                            <button type="button" x-on:click="kondisi.splice(i, 1)" class="justify-self-start rounded-lg px-2 py-2 text-sm text-slate-500 hover:bg-slate-100 hover:text-danger-600">
                                <x-ui.icon name="trash" class="h-4 w-4" /><span class="sr-only">Hapus filter</span>
                            </button>
                        </div>
                    </template>
                    <div>
                        <x-ui.button type="button" variant="secondary" size="sm" icon="plus" x-show="kondisi.length < maks" x-on:click="tambah()">Tambah filter</x-ui.button>
                    </div>
                </div>
            </fieldset>

            <div class="flex flex-col-reverse gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:justify-end">
                <x-ui.button :href="route('reports.builder', ['sumber' => $definition['sumber']])" variant="secondary">Atur ulang</x-ui.button>
                <x-ui.button type="submit" icon="funnel">Tampilkan</x-ui.button>
            </div>
        </form>
    </x-ui.card>

    <div class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="text-sm text-slate-600">
            <span class="font-medium text-slate-900">{{ Format::jumlah($totals['rows']) }}</span> baris
            @if ($dikelompokkan)
                dari {{ Format::jumlah($totals['source_rows']) }} data
            @endif
            @foreach ($totalKolom as $c)
                · {{ $c['label'] }} <span class="font-medium tabular-nums text-slate-900">{{ $tampil($c, $totals[$c['key']]) }}</span>
            @endforeach
        </div>
        @can('reports.builder.create')
            <form method="POST" action="{{ route('reports.builder.saved.store') }}" class="flex gap-2">
                @csrf
                <input type="hidden" name="definition" value="{{ json_encode($simpan) }}">
                <label for="nama-favorit" class="sr-only">Nama favorit</label>
                <input id="nama-favorit" name="name" required maxlength="100" value="{{ $current?->name }}" placeholder="Nama laporan favorit"
                       class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 sm:w-56">
                <x-ui.button type="submit" variant="secondary" icon="star" class="shrink-0">Simpan</x-ui.button>
            </form>
        @endcan
    </div>

    <x-ui.table :paginator="$rows">
        <x-slot:head>
            @foreach ($columns as $c)
                <x-ui.table.th :align="$angka($c) ? 'right' : 'left'" :sort="$c['sort']">{{ $c['label'] }}</x-ui.table.th>
            @endforeach
        </x-slot:head>
        @forelse ($rows as $row)
            <tr>
                @foreach ($columns as $c)
                    <x-ui.table.td :align="$angka($c) ? 'right' : 'left'" :numeric="$angka($c)" @class(['font-medium text-slate-900' => $loop->first])>{{ $tampil($c, ($c['value'])($row)) }}</x-ui.table.td>
                @endforeach
            </tr>
        @empty
            <x-ui.table.empty :colspan="count($columns)" icon="table-cells" title="Tidak ada data" description="Ubah periode, filter, atau sumber data." />
        @endforelse
    </x-ui.table>
</x-app-layout>
