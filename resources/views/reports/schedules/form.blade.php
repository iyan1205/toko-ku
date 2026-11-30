{{-- Buat / ubah laporan terjadwal. Pilihan pengelompokan dan format mengikuti laporan yang dipilih (Alpine). --}}
@php
    $edit = $schedule->exists;
    $filters = $schedule->filters ?? [];
    $infoLaporan = $catalog->map(fn ($r) => ['filters' => $r['filters'], 'formats' => $r['formats'], 'period' => $r['period']]);
    $penerima = old('recipients_text', implode(', ', $schedule->recipients ?? []));
@endphp

<x-app-layout>
    <x-slot name="header">{{ $edit ? 'Ubah laporan terjadwal' : 'Buat laporan terjadwal' }}</x-slot>
    <x-slot name="description">{{ $edit ? $schedule->name : 'Pilih laporan, filternya, jadwal kirim, dan penerima email.' }}</x-slot>

    <form method="POST" action="{{ $edit ? route('reports.schedules.update', $schedule) : route('reports.schedules.store') }}" class="grid gap-8"
          x-data="{ laporan: {{ \Illuminate\Support\Js::from(old('report', $schedule->report)) }}, frekuensi: {{ \Illuminate\Support\Js::from(old('frequency', $schedule->frequency)) }}, info: {{ \Illuminate\Support\Js::from($infoLaporan) }},
                    punya(filter) { return (this.info[this.laporan]?.filters ?? []).includes(filter) } }">
        @csrf
        @if ($edit)
            @method('PUT')
        @endif

        <x-ui.form-section title="Laporan" description="Isi laporan sama dengan menu Laporan, memakai cabang yang sedang Anda pilih di topbar saat jadwal dibuat.">
            <x-ui.input name="name" label="Nama jadwal" :value="$schedule->name" maxlength="100" required placeholder="Misal: Penjualan harian untuk pemilik" />
            <x-ui.select name="report" label="Laporan" required :options="$catalog->map(fn ($r) => $r['label'])" :selected="$schedule->report" x-model="laporan" />
            @foreach ($groups as $key => $pilihan)
                <div x-show="laporan === {{ \Illuminate\Support\Js::from($key) }}" @if (old('report', $schedule->report) !== $key) x-cloak @endif>
                    <x-ui.select name="groups[{{ $key }}]" label="Kelompokkan per" :options="$pilihan"
                                 :selected="old('report', $schedule->report) === $key ? ($filters['kelompok'] ?? null) : null" />
                </div>
            @endforeach
            <div class="grid gap-5 sm:grid-cols-2">
                <div x-show="punya('gudang')">
                    <x-ui.select name="gudang" label="Gudang" :options="$gudang" :selected="$filters['gudang'] ?? null" placeholder="Semua gudang" />
                </div>
                <div x-show="punya('kategori')">
                    <x-ui.select name="kategori" label="Kategori" :options="$kategori" :selected="$filters['kategori'] ?? null" placeholder="Semua kategori" />
                </div>
            </div>
            <div x-show="info[laporan]?.period !== 'none'">
                <x-ui.select name="period" label="Periode data" required :options="$periods" :selected="$schedule->period"
                             hint="Dihitung dari tanggal kirim. Laporan nilai persediaan memakai tanggal akhir periode." />
            </div>
            <x-ui.select name="format" label="Format lampiran" required :options="['xlsx' => 'Excel (.xlsx)', 'pdf' => 'PDF']" :selected="$schedule->format"
                         hint="Laporan Penjualan hanya tersedia dalam Excel. PDF memuat paling banyak 1.000 baris." />
        </x-ui.form-section>

        <x-ui.form-section title="Jadwal" description="Waktu kirim dalam zona waktu toko (WIB). Pengiriman berjalan lewat scheduler server, paling lambat 5 menit sesudah jamnya.">
            <div class="grid gap-5 sm:grid-cols-3">
                <x-ui.select name="frequency" label="Frekuensi" required :options="\App\Models\ScheduledReport::FREQUENCIES" :selected="$schedule->frequency" x-model="frekuensi" />
                <div x-show="frekuensi === 'weekly'" @if (old('frequency', $schedule->frequency) !== 'weekly') x-cloak @endif>
                    <x-ui.select name="day_of_week" label="Hari" :options="\App\Models\ScheduledReport::DAYS" :selected="$schedule->day_of_week ?? 1" />
                </div>
                <div x-show="frekuensi === 'monthly'" @if (old('frequency', $schedule->frequency) !== 'monthly') x-cloak @endif>
                    <x-ui.select name="day_of_month" label="Tanggal" :options="array_combine(range(1, 28), range(1, 28))" :selected="$schedule->day_of_month ?? 1" />
                </div>
                <x-ui.input name="send_time" label="Jam kirim" type="time" :value="$schedule->send_time" required />
            </div>
        </x-ui.form-section>

        <x-ui.form-section title="Penerima" description="Boleh alamat di luar pengguna aplikasi. Pisahkan dengan koma atau baris baru, paling banyak 10.">
            <x-ui.textarea name="recipients_text" label="Email penerima" :value="$penerima" rows="3" required placeholder="pemilik@toko.com, akuntan@toko.com" />
            <x-ui.checkbox name="is_active" label="Jadwal aktif" :checked="$schedule->is_active ?? true" unchecked-value="0" hint="Jadwal nonaktif tidak dikirim otomatis, tetapi masih bisa dikirim manual." />

            <x-slot:footer>
                <x-ui.button :href="route('reports.schedules.index')" variant="secondary">Batal</x-ui.button>
                <x-ui.button type="submit">{{ $edit ? 'Simpan perubahan' : 'Simpan jadwal' }}</x-ui.button>
            </x-slot:footer>
        </x-ui.form-section>
    </form>
</x-app-layout>
