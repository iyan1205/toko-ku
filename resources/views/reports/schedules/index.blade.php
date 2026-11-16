{{-- Laporan terjadwal milik pengguna (App\Http\Controllers\Reports\ScheduledReportController). --}}
@use('App\Support\Format')

<x-app-layout>
    <x-slot name="header">Laporan Terjadwal</x-slot>
    <x-slot name="description">Laporan dikirim otomatis ke email pada jadwal yang Anda pilih, dalam Excel atau PDF.</x-slot>
    @can('reports.schedules.create')
        <x-slot name="actions">
            <x-ui.button :href="route('reports.schedules.create')" icon="plus">Buat jadwal</x-ui.button>
        </x-slot>
    @endcan

    @if (! $schedulerAlive)
        <x-ui.alert type="warning" class="mb-6" title="Scheduler belum aktif">
            Laporan belum bisa terkirim otomatis sampai scheduler server berjalan (lihat Pengaturan → Sistem). Tombol Kirim sekarang tetap bisa dipakai.
        </x-ui.alert>
    @endif
    @if (in_array($mailer, ['log', 'array'], true))
        <x-ui.alert type="warning" class="mb-6" title="Email belum dikonfigurasi">
            Pengiriman email server masih mode uji ({{ $mailer }}), jadi email belum sampai ke penerima. Minta admin server mengatur MAIL_* di konfigurasi.
        </x-ui.alert>
    @endif

    <x-ui.table :sticky="false">
        <x-slot:head>
            <x-ui.table.th>Jadwal</x-ui.table.th>
            <x-ui.table.th>Laporan</x-ui.table.th>
            <x-ui.table.th>Penerima</x-ui.table.th>
            <x-ui.table.th>Pengiriman</x-ui.table.th>
            <x-ui.table.th align="right"><span class="sr-only">Aksi</span></x-ui.table.th>
        </x-slot:head>

        @forelse ($schedules as $s)
            <tr>
                <x-ui.table.td>
                    <p class="flex flex-wrap items-center gap-2 font-medium text-slate-900">
                        {{ $s->name }}
                        @unless ($s->is_active)
                            <x-ui.badge dot>Nonaktif</x-ui.badge>
                        @endunless
                    </p>
                    <p class="mt-0.5 text-xs text-slate-500">{{ $s->scheduleLabel() }}</p>
                </x-ui.table.td>
                <x-ui.table.td>
                    <p class="text-slate-700">{{ $catalog[$s->report]['label'] ?? $s->report }}</p>
                    <p class="mt-0.5 text-xs text-slate-500">{{ $periods[$s->period] ?? $s->period }} · {{ strtoupper($s->format) }}</p>
                </x-ui.table.td>
                <x-ui.table.td>
                    <p class="max-w-xs truncate text-slate-700">{{ implode(', ', $s->recipients) }}</p>
                </x-ui.table.td>
                <x-ui.table.td>
                    @if ($s->last_status === \App\Models\ScheduledReport::FAILED)
                        <x-ui.badge color="danger" dot>Gagal</x-ui.badge>
                        <p class="mt-1 max-w-xs text-xs text-danger-700">{{ $s->last_error }}</p>
                    @elseif ($s->last_sent_at)
                        <p class="text-slate-700">Terakhir {{ Format::tanggal($s->last_sent_at, true) }}</p>
                    @else
                        <p class="text-slate-500">Belum pernah dikirim</p>
                    @endif
                    @if ($s->next_run_at)
                        <p class="mt-0.5 text-xs text-slate-500">Berikutnya {{ Format::tanggal($s->next_run_at, true) }}</p>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td align="right">
                    <div class="flex items-center justify-end gap-1">
                        <form method="POST" action="{{ route('reports.schedules.send', $s) }}">
                            @csrf
                            <x-ui.button type="submit" variant="ghost" size="sm" icon="paper-airplane" aria-label="Kirim sekarang {{ $s->name }}">Kirim sekarang</x-ui.button>
                        </form>
                        @can('reports.schedules.update')
                            <x-ui.button variant="ghost" size="sm" icon="pencil-square" :href="route('reports.schedules.edit', $s)" aria-label="Ubah {{ $s->name }}" />
                        @endcan
                        @can('reports.schedules.delete')
                            <x-ui.button variant="ghost" size="sm" icon="trash" aria-label="Hapus {{ $s->name }}" class="text-danger-600 hover:text-danger-700"
                                x-data x-on:click="$dispatch('konfirmasi-hapus', { action: {{ \Illuminate\Support\Js::from(route('reports.schedules.destroy', $s)) }}, nama: {{ \Illuminate\Support\Js::from('Jadwal '.$s->name) }}, pesan: 'akan dihapus dan tidak dikirim lagi.' })" />
                        @endcan
                    </div>
                </x-ui.table.td>
            </tr>
        @empty
            <x-ui.table.empty colspan="5" icon="clock" title="Belum ada laporan terjadwal"
                              description="Buat jadwal, misalnya Laporan Penjualan kemarin setiap pagi pukul 07.00 ke email pemilik." />
        @endforelse
    </x-ui.table>
</x-app-layout>
