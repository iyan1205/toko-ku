{{-- Saldo rekening kas & bank dari buku besar. --}}
@use('App\Support\Format')
<x-ui.card :padding="false" title="Saldo kas & bank" class="h-full">
    <x-slot:actions>
        <a href="{{ route('cash-bank-accounts.index') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">Rincian</a>
    </x-slot:actions>
    @forelse ($w['accounts'] as $a)
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
            <span class="min-w-0 truncate text-sm text-slate-700">{{ $a['label'] }}</span>
            <span @class(['shrink-0 text-sm font-medium tabular-nums', 'text-danger-600' => $a['balance'] < 0, 'text-slate-900' => $a['balance'] >= 0])>{{ Format::rupiah($a['balance']) }}</span>
        </div>
    @empty
        <x-ui.empty-state icon="building-library" title="Belum ada rekening" description="Tambahkan rekening di Akuntansi → Kas & Bank." />
    @endforelse
    @if ($w['accounts'] !== [])
        <div class="flex items-center justify-between gap-3 px-5 py-3">
            <span class="text-sm font-semibold text-slate-900">Total</span>
            <span class="text-sm font-semibold tabular-nums text-slate-900">{{ Format::rupiah($w['total']) }}</span>
        </div>
    @endif
</x-ui.card>
