{{-- Tab pengelompokan laporan (?kelompok=). Filter lain ikut terbawa; halaman & urutan direset. --}}
@php($bawa = request()->except(['page', 'sort', 'dir', 'kelompok']))
<nav class="mb-6 flex gap-1 overflow-x-auto border-b border-slate-200" aria-label="Kelompokkan laporan">
    @foreach ($groups as $key => $label)
        <a href="{{ url()->current().'?'.http_build_query($bawa + ['kelompok' => $key]) }}" @class([
            '-mb-px whitespace-nowrap border-b-2 px-4 py-2 text-sm font-medium',
            'border-primary-600 text-primary-700' => $current === $key,
            'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700' => $current !== $key,
        ]) @if ($current === $key) aria-current="page" @endif>Per {{ $label }}</a>
    @endforeach
</nav>
