{{--
    Atur dashboard: centang widget yang ingin tampil dan urutkan dengan tombol naik/turun.
    Urutan yang dikirim = urutan kotak centang di halaman (tanpa JavaScript tetap bisa memilih).
--}}
@php
    $ukuran = ['stat' => 'Kartu angka', 'third' => 'Kartu sepertiga', 'wide' => 'Kartu lebar', 'full' => 'Selebar layar'];
@endphp

<x-app-layout>
    <x-slot name="header">Atur Dashboard</x-slot>
    <x-slot name="description">Pilih ringkasan yang ingin Anda lihat dan urutannya. Hanya widget sesuai hak akses Anda yang tersedia.</x-slot>
    <x-slot name="actions">
        @if ($customized)
            <x-ui.button type="button" variant="secondary" icon="arrow-uturn-left"
                         x-on:click="$dispatch('konfirmasi-hapus', { action: '{{ route('dashboard.customize.reset') }}', judul: 'Kembalikan ke bawaan?', pesan: 'Susunan pilihan Anda dihapus dan dashboard kembali ke susunan bawaan peran Anda.', tombol: 'Kembalikan' })">
                Kembalikan ke bawaan
            </x-ui.button>
        @endif
    </x-slot>

    <form method="POST" action="{{ route('dashboard.customize.update') }}" class="grid gap-6">
        @csrf
        @method('PUT')

        <x-ui.card :padding="false">
            <ul class="divide-y divide-slate-100" x-data="{
                    pindah(tombol, arah) {
                        const baris = tombol.closest('li');
                        const tujuan = arah < 0 ? baris.previousElementSibling : baris.nextElementSibling;
                        if (! tujuan) return;
                        arah < 0 ? tujuan.before(baris) : tujuan.after(baris);
                        tombol.focus();
                    },
                }">
                @foreach ($widgets as $w)
                    <li class="flex items-center gap-3 px-4 py-3 sm:px-5">
                        <input type="checkbox" name="widgets[]" value="{{ $w['key'] }}" id="widget-{{ $w['key'] }}" @checked($w['on'])
                               class="h-4 w-4 shrink-0 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                        <label for="widget-{{ $w['key'] }}" class="min-w-0 flex-1 cursor-pointer">
                            <span class="block text-sm font-medium text-slate-900">{{ $w['label'] }}</span>
                            <span class="block text-xs text-slate-500">{{ $w['description'] }}</span>
                            <span class="mt-1 block text-xs text-slate-400">{{ $w['group'] }} · {{ $ukuran[$w['size']] ?? $w['size'] }}</span>
                        </label>
                        <div class="flex shrink-0 gap-1">
                            <button type="button" x-on:click="pindah($el, -1)" class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-50 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                                <x-ui.icon name="chevron-up" class="h-4 w-4" />
                                <span class="sr-only">Naikkan {{ $w['label'] }}</span>
                            </button>
                            <button type="button" x-on:click="pindah($el, 1)" class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-50 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                                <x-ui.icon name="chevron-down" class="h-4 w-4" />
                                <span class="sr-only">Turunkan {{ $w['label'] }}</span>
                            </button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
            <x-ui.button :href="route('dashboard')" variant="secondary">Batal</x-ui.button>
            <x-ui.button type="submit" icon="check">Simpan susunan</x-ui.button>
        </div>
    </form>
</x-app-layout>
