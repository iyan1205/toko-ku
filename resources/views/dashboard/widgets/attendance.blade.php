{{-- Rekap kehadiran karyawan aktif hari ini. --}}
<x-ui.card :padding="false" title="Kehadiran hari ini" :description="$w['total'].' karyawan aktif'" class="h-full">
    <x-slot:actions>
        <a href="{{ route('attendances.index') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">Absensi</a>
    </x-slot:actions>
    @foreach ($w['rows'] as $row)
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 last:border-b-0">
            <span class="text-sm text-slate-700">{{ $row['label'] }}</span>
            <x-ui.badge :color="$row['color']">{{ number_format($row['count'], 0, ',', '.') }}</x-ui.badge>
        </div>
    @endforeach
</x-ui.card>
