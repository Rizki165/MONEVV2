<header class="sticky top-0 z-20 border-b border-slate-200/80 bg-white/90 backdrop-blur-md print:hidden">
    <div class="flex h-16 items-center gap-3 px-4 sm:px-6 lg:px-8">
        <button
            type="button"
            @click="sidebarOpen = true"
            class="-ml-1 rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-700 lg:hidden"
            aria-label="Buka menu">
            <x-icon name="menu" />
        </button>

        <button
            type="button"
            @click="toggleSidebar()"
            :aria-expanded="!sidebarHidden"
            :title="sidebarHidden ? 'Tampilkan sidebar' : 'Sembunyikan sidebar'"
            class="-ml-2 rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-700 max-lg:hidden"
            aria-label="Sidebar">
            <x-icon name="menu" />
        </button>

        <div class="min-w-0 leading-tight max-md:hidden">
            <p class="truncate text-sm font-semibold text-slate-900">@yield('title', 'Dashboard')</p>
            <p class="truncate text-xs text-slate-500">KSP Sejahtera Abadi &middot; {{ \App\Support\Branch::label() }}</p>
        </div>

        {{-- Pencarian global (anggota dan pinjaman satu cabang, jadi tidak ada di Konsolidasi) --}}
        @if (\App\Support\Branch::isConsolidated())
        <div class="flex-1"></div>
        @else
        <div
            x-data="globalSearch('{{ route('cari') }}')"
            @click.outside="open = false"
            @keydown.escape="open = false"
            @keydown.f2.window.prevent="$refs.search.focus()"
            class="relative min-w-0 flex-1 md:mx-auto md:max-w-md">
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
            <input
                x-ref="search"
                x-model="query"
                @input.debounce.250ms="search()"
                @keydown.arrow-down.prevent="move(1)"
                @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter.prevent="go(results[active])"
                type="search"
                autocomplete="off"
                aria-label="Pencarian"
                placeholder="Cari anggota, pinjaman, atau menu (F2)"
                class="input bg-slate-50 pl-9">

            <ul x-cloak x-show="open" class="absolute z-30 mt-2 max-h-96 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 text-sm shadow-lg shadow-slate-900/5">
                <template x-for="(result, index) in results" :key="result.url + result.label">
                    <li>
                        <a
                            :href="result.url"
                            @mouseenter="active = index"
                            :class="index === active ? 'bg-brand-50' : ''"
                            class="flex items-center gap-3 rounded-lg px-3 py-2">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium text-slate-900" x-text="result.label"></span>
                                <span class="block truncate text-xs text-slate-500" x-text="result.detail"></span>
                            </span>
                            <span class="badge bg-slate-100 text-slate-500" x-text="result.group"></span>
                        </a>
                    </li>
                </template>
                <li x-show="results.length === 0" class="px-3 py-2 text-slate-400">Tidak ditemukan</li>
            </ul>
        </div>
        @endif

        <div class="flex shrink-0 items-center gap-3">
            {{-- Akun pimpinan bisa pindah cabang --}}
            @can('semua-cabang')
            <form method="POST" action="{{ route('cabang.ganti') }}">
                @csrf
                <select name="cabang" onchange="this.form.submit()" class="input py-1.5 font-semibold text-brand-700" aria-label="Lihat cabang" title="Lihat gabungan semua cabang atau satu cabang">
                    <option value="{{ \App\Support\Branch::CONSOLIDATED }}" @selected(\App\Support\Branch::isConsolidated())>Konsolidasi</option>
                    @foreach (\App\Support\Branch::all() as $code => $branch)
                    <option value="{{ $code }}" @selected(! \App\Support\Branch::isConsolidated() && $code === \App\Support\Branch::active())>{{ $branch['nama'] }}</option>
                    @endforeach
                </select>
            </form>
            @endcan
            <div class="text-right leading-tight max-xl:hidden">
                <p class="text-sm font-semibold text-slate-900">{{ auth()->user()->real_name ?: auth()->user()->username }}</p>
                <p class="text-xs text-slate-500">
                    {{ auth()->user()->hak }}{{ session('akses_terakhir') ? ' · Akses terakhir ' . session('akses_terakhir') : '' }}
                </p>
            </div>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-secondary px-3 hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600" aria-label="Logout">
                    <x-icon name="log-out" class="size-4" />
                    <span class="max-sm:hidden">Logout</span>
                </button>
            </form>
        </div>
    </div>

    {{-- Tab modul --}}
    <nav class="flex gap-1 overflow-x-auto px-4 sm:px-6 lg:px-8" aria-label="Modul">
        @php
            $tabs = collect(\App\Support\Navigation::modules())->map(fn ($module, $slug) => [
                'label' => $module['label'],
                'url' => route('modul.show', $slug),
                'is_active' => request()->route('modul') === $slug || collect($module['items'])->contains('is_active', true),
            ])->prepend(['label' => 'Beranda', 'url' => route('dashboard'), 'is_active' => request()->routeIs('dashboard')]);
        @endphp

        @foreach ($tabs as $tab)
        <a
            href="{{ $tab['url'] }}"
            @if ($tab['is_active']) aria-current="page" @endif
            class="border-b-2 px-3 py-2.5 text-sm whitespace-nowrap transition {{ $tab['is_active'] ? 'border-brand-600 font-semibold text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-900' }}">
            {{ $tab['label'] }}
        </a>
        @endforeach
    </nav>
</header>
