{{-- Cari anggota lalu simpan nomor KTP-nya. Anggota terpilih dikirim lewat event "anggota-dipilih". --}}
@props(['member' => null])

@php($selected = old('NoKTP') ? ['ktp' => old('NoKTP'), 'name' => old('nama_anggota')] : ($member ? ['ktp' => $member->NoKTP, 'name' => $member->NmAnggota] : null))

<div
    x-data="memberPicker('{{ route('cari.anggota') }}', @js($selected))"
    @click.outside="open = false"
    {{ $attributes->merge(['class' => 'relative']) }}>
    <span class="field-label">Anggota <span class="text-rose-500">*</span></span>
    <input type="hidden" name="NoKTP" :value="selected?.ktp">
    <input type="hidden" name="nama_anggota" :value="selected?.name">

    <div x-show="selected" class="input flex items-center gap-2 bg-brand-50/50">
        <span class="min-w-0 flex-1 truncate"><strong x-text="selected?.name"></strong> &middot; <span x-text="selected?.ktp"></span></span>
        <button type="button" @click="selected = null; $nextTick(() => $refs.search.focus())" class="text-xs font-semibold text-brand-700 hover:underline">Ganti</button>
    </div>

    <input
        x-show="!selected"
        x-ref="search"
        x-model="query"
        @input.debounce.250ms="search()"
        @keydown.arrow-down.prevent="move(1)"
        @keydown.arrow-up.prevent="move(-1)"
        @keydown.enter.prevent="choose(results[active])"
        type="text"
        autocomplete="off"
        placeholder="Ketik nama, No. KTP, atau No. Anggota..."
        class="input">

    <ul x-cloak x-show="open && !selected" class="absolute z-10 mt-1 max-h-72 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 text-sm shadow-lg">
        <template x-for="(member, index) in results" :key="member.ktp">
            <li @click="choose(member)" @mouseenter="active = index" :class="index === active ? 'bg-brand-50' : ''" class="cursor-pointer rounded-lg px-3 py-2">
                <span class="block font-medium text-slate-900" x-text="member.name"></span>
                <span class="block text-xs text-slate-500" x-text="[member.ktp, member.address, member.status].filter(Boolean).join(' · ')"></span>
            </li>
        </template>
        <li x-show="results.length === 0" class="px-3 py-2 text-slate-400">Anggota tidak ditemukan</li>
    </ul>

    @error('NoKTP')
    <span class="mt-1 block text-xs font-medium text-rose-600">{{ $message }}</span>
    @enderror
</div>
