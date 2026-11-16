{{-- Transaksi terakhir (semua kasir, atau milik sendiri untuk kasir). --}}
@use('App\Support\Format')
<x-ui.card :padding="false" class="h-full" :title="$w['recentScope'] === 'own' ? 'Transaksi terakhir saya' : 'Transaksi terakhir'">
    <x-slot:actions>
        <a href="{{ route('sales.index') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">Lihat semua</a>
    </x-slot:actions>

    @if ($w['recentSales']->isEmpty())
        <x-ui.empty-state icon="receipt-percent" title="Belum ada transaksi" />
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead>
                    <tr class="text-left text-xs font-medium text-slate-500">
                        <th scope="col" class="px-5 py-2.5 font-medium">Nomor</th>
                        <th scope="col" class="px-3 py-2.5 font-medium">Waktu</th>
                        <th scope="col" class="px-3 py-2.5 font-medium">Pelanggan</th>
                        @if ($w['recentScope'] === 'all')
                            <th scope="col" class="px-3 py-2.5 font-medium">Kasir</th>
                        @endif
                        <th scope="col" class="px-5 py-2.5 text-right font-medium">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($w['recentSales'] as $s)
                        <tr class="hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3">
                                <a href="{{ route('sales.show', $s) }}" class="font-medium text-slate-900 hover:text-primary-600">{{ $s->number }}</a>
                                <span class="mt-0.5 block text-xs text-slate-500">{{ $s->payment_method->label() }}</span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 text-slate-600">
                                {{ $s->sold_at->isToday() ? $s->sold_at->format('H:i') : $s->sold_at->locale('id')->translatedFormat('d M, H:i') }}
                            </td>
                            <td class="max-w-[10rem] truncate px-3 py-3 text-slate-600">{{ $s->customer?->name ?? 'Umum' }}</td>
                            @if ($w['recentScope'] === 'all')
                                <td class="max-w-[8rem] truncate px-3 py-3 text-slate-600">{{ $s->user?->name }}</td>
                            @endif
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                <span @class(['font-medium tabular-nums', 'text-slate-400 line-through' => $s->dibatalkan(), 'text-slate-900' => ! $s->dibatalkan()])>{{ Format::rupiah($s->grand_total) }}</span>
                                @if ($s->dibatalkan())
                                    <span class="mt-0.5 block"><x-ui.badge color="danger">Dibatalkan</x-ui.badge></span>
                                @elseif ((float) $s->balance > 0)
                                    <span class="mt-0.5 block"><x-ui.badge color="warning">Piutang</x-ui.badge></span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-ui.card>
