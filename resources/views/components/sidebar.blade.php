@php
    $menu = [
        ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'url' => route('dashboard'), 'is_active' => request()->routeIs('dashboard')],
        ['label' => 'Simulasi Pinjaman', 'icon' => 'calculator', 'url' => route('simulasi-pinjaman'), 'is_active' => request()->routeIs('simulasi-pinjaman')],
    ];

    // PK dibuat admin cabang, jadi tidak tampil untuk akun pimpinan
    if (\Illuminate\Support\Facades\Gate::allows('input')) {
        $menu[] = ['label' => 'Surat Perjanjian (PK)', 'icon' => 'file-text', 'url' => route('perjanjian.index'), 'is_active' => request()->routeIs('perjanjian.*')];
    }

    // Konsolidasi hanya berisi dashboard pimpinan, laporan keuangan, dan pengguna
    if (\App\Support\Branch::isConsolidated()) {
        $menu = array_slice($menu, 0, 1);
    }

    foreach (\App\Support\Navigation::modules() as $module) {
        $menu[] = ['label' => $module['label'], 'icon' => $module['icon'], 'children' => $module['items']];
    }

    $allLabels = collect($menu)
        ->flatMap(fn ($item) => [$item['label'], ...array_column($item['children'] ?? [], 'label')])
        ->all();

    $linkClass = fn (bool $active) => $active
        ? 'bg-brand-50 text-brand-700 font-semibold'
        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900';
@endphp

{{-- Overlay untuk sidebar di layar kecil --}}
<div
    x-cloak
    x-show="sidebarOpen"
    x-transition.opacity
    @click="sidebarOpen = false"
    class="fixed inset-0 z-30 bg-slate-900/40 backdrop-blur-sm lg:hidden print:hidden"></div>

<aside
    id="sidebar"
    x-data="{
        query: '',
        match(...labels) {
            return labels.some(label => label.toLowerCase().includes(this.query.toLowerCase()));
        },
    }"
    @keydown.escape.window="sidebarOpen = false"
    :class="{ 'translate-x-0!': sidebarOpen }"
    class="fixed inset-y-0 left-0 z-40 flex w-72 shrink-0 -translate-x-full flex-col border-r border-slate-200/80 bg-white transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:w-64 lg:translate-x-0 print:hidden">
    {{-- Brand --}}
    <div class="flex h-16 items-center justify-between gap-2 px-5">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
            <img src="{{ asset('images/logo-mark.png') }}" alt="" class="h-9 w-auto">
            <span class="leading-tight">
                <span class="block text-sm font-bold tracking-tight text-brand-500">KSP</span>
                <span class="block text-[11px] font-bold tracking-wide text-brand-700">SEJAHTERA ABADI</span>
            </span>
        </a>

        <button type="button" @click="sidebarOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 lg:hidden" aria-label="Tutup menu">
            <x-icon name="x" />
        </button>
    </div>

    {{-- Pencarian menu --}}
    <div class="px-4 pt-2 pb-4">
        <label class="relative block">
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
            <input
                x-model="query"
                type="text"
                placeholder="Cari menu..."
                class="input bg-slate-50 pl-9">
        </label>
    </div>

    {{-- Navigation --}}
    <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-4 text-sm">
        <p class="px-3 pb-1 text-[11px] font-semibold tracking-wider text-slate-400 uppercase">Menu</p>

        @foreach ($menu as $item)
            @isset($item['children'])
                @php
                    $childLabels = array_column($item['children'], 'label');
                    $groupActive = collect($item['children'])->contains('is_active', true);
                @endphp

                <div x-data="{ open: @js($groupActive) }" x-show="match(@js($item['label']), ...@js($childLabels))">
                    <button
                        type="button"
                        @click="open = !open"
                        :aria-expanded="open || query !== ''"
                        class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 transition {{ $linkClass(false) }}">
                        <x-icon :name="$item['icon']" class="size-[18px] {{ $groupActive ? 'text-brand-600' : '' }}" />
                        <span class="{{ $groupActive ? 'font-semibold text-slate-900' : '' }}">{{ $item['label'] }}</span>
                        <x-icon name="chevron-down" class="ml-auto size-4 text-slate-400 transition-transform" ::class="{ 'rotate-180': open || query !== '' }" />
                    </button>

                    <div x-cloak x-show="open || query !== ''" x-transition.opacity class="mt-1 ml-[21px] space-y-1 border-l border-slate-200 pl-3">
                        @foreach ($item['children'] as $child)
                        <a
                            href="{{ $child['url'] }}"
                            x-show="match(@js($item['label']), @js($child['label']))"
                            class="block rounded-lg px-3 py-2 transition {{ $linkClass($child['is_active']) }}">
                            {{ $child['label'] }}
                        </a>
                        @endforeach
                    </div>
                </div>
            @else
                <a
                    href="{{ $item['url'] }}"
                    x-show="match(@js($item['label']))"
                    class="flex items-center gap-3 rounded-lg px-3 py-2.5 transition {{ $linkClass($item['is_active']) }}">
                    <x-icon :name="$item['icon']" class="size-[18px]" />
                    <span>{{ $item['label'] }}</span>
                </a>
            @endisset
        @endforeach

        <p x-cloak x-show="!match(...@js($allLabels))" class="px-3 py-2 text-slate-400">
            Menu tidak ditemukan
        </p>
    </nav>

    {{-- Cabang --}}
    <div class="border-t border-slate-100 p-4">
        <div class="flex items-center gap-3 rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 p-3 text-white">
            <span class="grid size-9 place-items-center rounded-lg bg-white/15">
                <x-icon name="landmark" class="size-[18px]" />
            </span>
            <span class="leading-tight">
                <span class="block text-[11px] text-white/75">{{ \App\Support\Branch::isConsolidated() ? 'Pimpinan' : 'Cabang' }}</span>
                <span class="block text-sm font-semibold">{{ \App\Support\Branch::label() }}</span>
            </span>
        </div>
    </div>
</aside>
