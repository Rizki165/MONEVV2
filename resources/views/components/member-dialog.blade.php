{{-- Jendela pilih anggota untuk tombol pekerjaan di dashboard --}}
<dialog
    x-data="memberDialog('{{ route('cari.anggota') }}')"
    @layani.window="start($event.detail)"
    @click.self="$root.close()"
    class="m-auto w-full max-w-lg rounded-2xl p-0 shadow-xl backdrop:bg-slate-900/40 max-sm:max-w-[calc(100vw-2rem)]">
    <div class="p-5">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-bold text-slate-900" x-text="title"></h2>
                <p class="text-sm text-slate-500">Siapa anggotanya?</p>
            </div>
            <button type="button" @click="$root.close()" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Tutup"><x-icon name="x" /></button>
        </div>

        <input
            x-model="query"
            @input.debounce.250ms="search()"
            @keydown.arrow-down.prevent="move(1)"
            @keydown.arrow-up.prevent="move(-1)"
            @keydown.enter.prevent="go(results[active])"
            type="text"
            autofocus
            autocomplete="off"
            aria-label="Cari anggota"
            placeholder="Ketik nama atau No. KTP..."
            class="input mt-4 py-3 text-base">

        <ul class="mt-2 h-72 overflow-y-auto text-sm">
            <template x-for="(member, index) in results" :key="member.ktp">
                <li>
                    <a :href="`${member.url}?aksi=${action}`" @mouseenter="active = index" :class="index === active ? 'bg-brand-50' : ''" class="block rounded-lg px-3 py-2">
                        <span class="flex items-baseline justify-between gap-3">
                            <span class="font-medium text-slate-900" x-text="member.name"></span>
                            <span class="text-xs font-semibold text-brand-700" x-text="member.status"></span>
                        </span>
                        <span class="block text-xs text-slate-500" x-text="[member.ktp, member.address].filter(Boolean).join(' · ')"></span>
                    </a>
                </li>
            </template>
            <li x-show="open && results.length === 0" class="px-3 py-2 text-slate-500">
                Anggota tidak ditemukan. <a href="{{ route('anggota.create') }}" class="font-semibold text-brand-700 hover:underline">Daftarkan anggota baru</a>
            </li>
        </ul>
    </div>
</dialog>
