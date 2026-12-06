@props(['columns', 'rows', 'placeholder' => 'Cari...', 'empty' => 'Belum ada data.'])

{{--
    Daftar data dengan pencarian, pengurutan, dan halaman dari server (lihat App\Support\TableBrowser).
    columns: [['key' => 'NmAnggota', 'label' => 'Nama', 'align' => 'right'], ...]; tanpa key = tidak bisa diurutkan.
--}}
@php
    $sort = request('urut');
    $direction = request('arah') === 'desc' ? 'desc' : 'asc';
    $sortUrl = fn ($key) => request()->fullUrlWithQuery(['urut' => $key, 'arah' => $sort === $key && $direction === 'asc' ? 'desc' : 'asc', 'page' => null]);
    $pages = range(max($rows->currentPage() - 2, 1), max(min($rows->currentPage() + 2, $rows->lastPage()), 1));
@endphp

<div data-export {{ $attributes->merge(['class' => 'card overflow-hidden']) }}>
    <form method="GET" class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
        @foreach (request()->except(['cari', 'tampil', 'page', 'ekspor']) as $name => $value)
            @if (is_string($value))
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach

        <label class="relative min-w-52 flex-1">
            <span class="sr-only">Cari</span>
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
            <input type="search" name="cari" value="{{ request('cari') }}" placeholder="{{ $placeholder }}" class="input pl-9">
        </label>

        <label class="flex items-center gap-2 text-xs text-slate-500">
            Tampilkan
            <select name="tampil" onchange="this.form.submit()" class="input w-auto py-1.5">
                @foreach ([10, 25, 50, 100] as $size)
                <option value="{{ $size }}" @selected($rows->perPage() === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </label>

        <x-export-button paginated />
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                <tr>
                    @foreach ($columns as $column)
                    <th class="px-4 py-2.5 font-medium whitespace-nowrap {{ ($column['align'] ?? '') === 'right' ? 'text-right' : '' }}">
                        @isset($column['key'])
                        <a href="{{ $sortUrl($column['key']) }}" class="hover:text-slate-900">
                            {{ $column['label'] }}
                            <span class="text-[10px] {{ $sort === $column['key'] ? 'text-brand-600' : 'text-slate-300' }}">{{ $sort !== $column['key'] ? '↕' : ($direction === 'asc' ? '▲' : '▼') }}</span>
                        </a>
                        @else
                        {{ $column['label'] }}
                        @endisset
                    </th>
                    @endforeach
                </tr>
            </thead>

            <tbody class="divide-y divide-slate-100 [&_td]:px-4 [&_td]:py-3 [&_tr]:transition [&_tr:hover]:bg-slate-50/60">
                @if ($rows->isEmpty())
                <tr>
                    <td colspan="{{ count($columns) }}" class="py-10! text-center text-slate-400">{{ request('cari') ? 'Data tidak ditemukan.' : $empty }}</td>
                </tr>
                @else
                {{ $slot }}
                @endif
            </tbody>
        </table>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3 text-xs text-slate-600">
        <span>{{ $rows->total() ? 'Data ' . $rows->firstItem() . '–' . $rows->lastItem() . ' dari ' . number_format($rows->total(), 0, ',', '.') : 'Tidak ada data' }}</span>

        @if ($rows->hasPages())
        <nav class="flex items-center gap-1" aria-label="Halaman">
            @foreach (collect([1])->concat($pages)->push($rows->lastPage())->unique() as $page)
            <a
                href="{{ $rows->url($page) }}"
                class="min-w-8 rounded-lg border px-2.5 py-1 text-center {{ $page === $rows->currentPage() ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-200 hover:bg-slate-50' }}">{{ $page }}</a>
            @endforeach
        </nav>
        @endif
    </div>
</div>
