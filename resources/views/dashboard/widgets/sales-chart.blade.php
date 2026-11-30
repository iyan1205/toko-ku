{{-- Grafik omzet harian 7/30 hari (Alpine grafikPenjualan, resources/js/grafik-penjualan.js). --}}
<div class="h-full" x-data="grafikPenjualan(@js($w['chart']))">
    <x-ui.card class="h-full">
        <x-slot:actions>
            <div class="inline-flex rounded-lg border border-slate-200 p-0.5 text-xs font-medium" role="group" aria-label="Rentang grafik">
                @foreach ([7, 30] as $hari)
                    <button type="button" x-on:click="periode = {{ $hari }}" x-bind:aria-pressed="periode === {{ $hari }}"
                            x-bind:class="periode === {{ $hari }} ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                            class="rounded-md px-2.5 py-1 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        {{ $hari }} hari
                    </button>
                @endforeach
            </div>
        </x-slot:actions>

        <div class="-mt-1 mb-4">
            <h2 class="text-sm font-semibold text-slate-900">Omzet harian</h2>
            <p class="mt-0.5 text-sm text-slate-500">
                <span x-text="periode + ' hari terakhir'">7 hari terakhir</span> ·
                <span class="font-medium tabular-nums text-slate-900" x-text="rupiah(totalPeriode)"></span>
            </p>
        </div>

        <div class="relative h-64">
            <canvas x-ref="kanvas" role="img" x-bind:aria-label="'Grafik omzet harian ' + periode + ' hari terakhir'"></canvas>
            <div x-show="kosong || gagal" x-cloak class="absolute inset-0 grid place-items-center bg-white/80">
                <p class="text-sm text-slate-500" x-text="gagal ? 'Grafik gagal dimuat. Muat ulang halaman.' : 'Belum ada penjualan dalam ' + periode + ' hari terakhir.'"></p>
            </div>
        </div>

        {{-- Data grafik sebagai tabel untuk pembaca layar. --}}
        <table class="sr-only">
            <caption>Omzet dan jumlah transaksi per hari</caption>
            <thead><tr><th scope="col">Tanggal</th><th scope="col">Omzet</th><th scope="col">Transaksi</th></tr></thead>
            <tbody>
                <template x-for="hari in terpilih" :key="hari.date">
                    <tr><td x-text="hari.title"></td><td x-text="rupiah(hari.total)"></td><td x-text="hari.count"></td></tr>
                </template>
            </tbody>
        </table>
    </x-ui.card>
</div>
