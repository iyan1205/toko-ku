{{-- Kontrak karyawan aktif yang berakhir dalam 30 hari (EmployeeContractService::expiring). --}}
@use('App\Support\Format')
<x-ui.card :padding="false" title="Kontrak akan berakhir" class="h-full">
    @if ($w['count'] > 0)
        <x-slot:actions>
            <span class="text-sm text-slate-500">{{ $w['count'] }} kontrak</span>
        </x-slot:actions>
    @endif
    @forelse ($w['contracts'] as $c)
        <a href="{{ route('employees.show', $c->employee) }}" class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 last:border-b-0 hover:bg-slate-50/70">
            <span class="min-w-0">
                <span class="block truncate text-sm font-medium text-slate-900">{{ $c->employee?->name }}</span>
                <span class="block text-xs text-slate-500">{{ $c->employee?->code }} · berakhir {{ Format::tanggal($c->end_date) }}</span>
            </span>
            @if ($c->end_date->lt(today()))
                <x-ui.badge color="danger">Lewat</x-ui.badge>
            @else
                <x-ui.badge color="warning">{{ (int) today()->diffInDays($c->end_date) }} hari</x-ui.badge>
            @endif
        </a>
    @empty
        <x-ui.empty-state icon="document-check" title="Tidak ada kontrak yang segera berakhir" description="Kontrak yang berakhir dalam 30 hari tampil di sini." />
    @endforelse
</x-ui.card>
