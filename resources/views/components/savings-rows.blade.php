@props(['types', 'cashiers'])

{{-- Baris transaksi simpanan yang bisa ditambah --}}
<div x-data="rowForm(@js(array_values(old('transaksi', []))), { tanggal: '{{ now()->format('Y-m-d\TH:i') }}', kode: '', jumlah: '', kasir: @js(session('kasir', '')) })" {{ $attributes }}>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[720px] text-left text-sm">
            <thead class="text-xs text-slate-500">
                <tr>
                    <th class="pb-2 font-medium">Tanggal | Jam</th>
                    <th class="pb-2 font-medium">Jenis Transaksi</th>
                    <th class="pb-2 font-medium">Jumlah</th>
                    <th class="pb-2 font-medium">Kasir</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, index) in rows" :key="index">
                    <tr class="[&_td]:pr-2 [&_td]:pb-2">
                        <td><input type="datetime-local" :name="`transaksi[${index}][tanggal]`" x-model="row.tanggal" class="input" required></td>
                        <td>
                            <select :name="`transaksi[${index}][kode]`" x-model="row.kode" class="input" required>
                                <option value="">- Pilih -</option>
                                @foreach ($types as $code => $name)
                                <option value="{{ $code }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><x-money x-bind:name="`transaksi[${index}][jumlah]`" x-model="row.jumlah" required /></td>
                        <td>
                            <select :name="`transaksi[${index}][kasir]`" x-model="row.kasir" class="input" required>
                                <option value="">- Pilih -</option>
                                @foreach ($cashiers as $cashier)
                                <option value="{{ $cashier }}">{{ $cashier }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <button type="button" x-show="rows.length > 1" @click="remove(index)" class="rounded-lg p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600" aria-label="Hapus baris"><x-icon name="trash" class="size-4" /></button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    <button type="button" @click="add()" class="btn btn-secondary mt-1"><x-icon name="plus" class="size-4" /> Tambah Baris</button>
</div>
