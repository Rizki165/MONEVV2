// Komponen Alpine yang dipakai di banyak halaman
const fetchJson = async (url, query) => {
    const response = await fetch(`${url}?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });

    return response.ok ? response.json() : [];
};

const searchBox = (url, minLength) => ({
    query: '',
    results: [],
    open: false,
    active: 0,

    async search() {
        const query = this.query.trim();
        const results = query.length < minLength ? [] : await fetchJson(url, query);

        // Abaikan jawaban lama kalau ketikan sudah berubah
        if (query !== this.query.trim()) return;

        this.results = results;
        this.active = 0;
        this.open = query.length >= minLength;
    },

    move(step) {
        this.active = Math.min(Math.max(this.active + step, 0), this.results.length - 1);
    },
});

// sidebarOpen untuk layar kecil, sidebarHidden untuk layar lebar (diingat di browser)
const pageLayout = () => ({
    sidebarOpen: false,
    sidebarHidden: document.documentElement.classList.contains('sidebar-hidden'),

    toggleSidebar() {
        this.sidebarHidden = document.documentElement.classList.toggle('sidebar-hidden');

        try {
            localStorage.setItem('sidebar-hidden', this.sidebarHidden ? '1' : '0');
        } catch {
            // Penyimpanan browser diblokir: pilihan hanya berlaku di halaman ini
        }
    },
});

const globalSearch = (url) => ({
    ...searchBox(url, 2),

    go(result) {
        if (result) window.location = result.url;
    },
});

const memberPicker = (url, selected) => ({
    ...searchBox(url, 2),
    selected,

    choose(member) {
        if (!member) return;

        this.selected = member;
        this.open = false;
        this.query = '';
        this.$dispatch('anggota-dipilih', member);
    },
});

// Pilih anggota dulu, lalu langsung ke halamannya. Dibuka lewat event "layani" berisi judul dan aksinya.
const memberDialog = (url) => ({
    ...searchBox(url, 2),
    title: '',
    action: '',

    start({ title, action }) {
        Object.assign(this, { title, action, query: '', results: [], open: false });
        this.$root.showModal();
    },

    go(member) {
        if (member) window.location = `${member.url}?aksi=${this.action}`;
    },
});

const groupThousands = digits => digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

// Isian Rupiah dengan titik ribuan. Yang dikirim ke server tetap angka biasa.
// Nama propertinya dibuat khas karena x-model di form pemakai dibaca dari komponen ini dulu.
const moneyInput = (initial, decimals) => ({
    moneyValue: initial,

    get moneyText() {
        if (this.moneyValue === '' || this.moneyValue === null || this.moneyValue === undefined) return '';

        const [whole, fraction] = String(decimals ? Number(this.moneyValue) : Math.round(this.moneyValue)).split('.');

        return groupThousands(whole) + (fraction ? `,${fraction}` : '');
    },

    typeMoney({ target }) {
        const digitsAfterCaret = target.value.slice(target.selectionStart).replace(/\./g, '').length;
        const [whole, fraction] = target.value.replace(decimals ? /[^\d,]/g : /\D/g, '').split(',');
        const digits = whole.replace(/^0+(?=\d)/, '');

        this.moneyValue = digits === '' && !fraction ? '' : Number(`${digits || 0}.${fraction || 0}`);
        target.value = groupThousands(digits) + (fraction === undefined ? '' : `,${fraction}`);

        // Kursor tetap di angka yang sedang diubah
        let caret = target.value.length;
        for (let left = digitsAfterCaret; left > 0 && caret > 0; caret--) {
            if (target.value[caret - 1] !== '.') left--;
        }
        target.setSelectionRange(caret, caret);
    },
});

// Form dengan baris yang bisa ditambah dan dihapus
const rowForm = (rows, blank) => ({
    rows: rows.length ? rows.map(row => ({ ...blank, ...row })) : [{ ...blank }],

    add() {
        this.rows.push({ ...blank });
    },

    remove(index) {
        if (this.rows.length > 1) this.rows.splice(index, 1);
    },

    sum(key) {
        return this.rows.reduce((total, row) => total + (Number(row[key]) || 0), 0);
    },

    money(value) {
        return new Intl.NumberFormat('id-ID').format(Math.round(value));
    },
});

// Cari, urutkan, dan bagi halaman tabel laporan yang sudah dirender server. Saat dicetak semua baris ikut.
const reportTable = () => ({
    query: '',
    sortIndex: null,
    sortDir: 1,
    page: 1,
    perPage: 25,
    count: 0,
    rows: [],

    init() {
        this.rows = [...this.$refs.body.querySelectorAll('tr[data-row]')].map(element => ({
            element,
            text: element.textContent.toLowerCase(),
            values: [...element.querySelectorAll('[data-value]')].map(cell => cell.dataset.value),
        }));
        this.apply();
        ['query', 'perPage'].forEach(key => this.$watch(key, () => {
            this.page = 1;
            this.apply();
        }));
        this.$watch('page', () => this.apply());
    },

    get pageCount() {
        return this.perPage ? Math.max(Math.ceil(this.count / this.perPage), 1) : 1;
    },

    sortBy(index) {
        this.sortDir = this.sortIndex === index ? -this.sortDir : 1;
        this.sortIndex = index;

        this.rows.sort((a, b) => {
            const [x, y] = [a.values[index], b.values[index]];
            const isNumeric = x !== '' && y !== '' && !isNaN(x) && !isNaN(y);

            return (isNumeric ? x - y : x.localeCompare(y)) * this.sortDir;
        });
        this.$refs.body.append(...this.rows.map(row => row.element));
        this.apply();
    },

    apply() {
        const query = this.query.toLowerCase();
        const visible = this.rows.filter(row => row.text.includes(query));

        this.count = visible.length;
        this.rows.forEach(row => row.element.classList.toggle('row-filtered', !row.text.includes(query)));
        visible.forEach((row, index) => {
            const isOnPage = !this.perPage || Math.floor(index / this.perPage) + 1 === this.page;

            row.element.classList.toggle('row-paged', !isOnPage);
            row.element.querySelector('[data-number]').textContent = index + 1;
        });

        this.$root.querySelectorAll('[data-total]').forEach(cell => {
            const total = visible.reduce((sum, row) => sum + Number(row.values[cell.dataset.total] || 0), 0);
            cell.textContent = new Intl.NumberFormat('id-ID').format(Math.round(total));
        });
    },
});

// Foto anggota dari kamera, dimasukkan ke input file supaya ikut terkirim bersama form
const cameraInput = () => ({
    stream: null,
    preview: null,
    error: '',

    async start() {
        this.error = '';

        try {
            this.stream = await navigator.mediaDevices.getUserMedia({ video: true });
            this.$nextTick(() => this.$refs.video.srcObject = this.stream);
        } catch {
            this.error = 'Kamera tidak bisa dibuka. Izinkan akses kamera atau pilih file foto.';
        }
    },

    capture() {
        const { video, file } = this.$refs;
        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d').drawImage(video, 0, 0);
        canvas.toBlob(blob => {
            const transfer = new DataTransfer();
            transfer.items.add(new File([blob], 'foto.jpg', { type: 'image/jpeg' }));
            file.files = transfer.files;
            this.show();
        }, 'image/jpeg', 0.85);
        this.stop();
    },

    stop() {
        this.stream?.getTracks().forEach(track => track.stop());
        this.stream = null;
    },

    show() {
        const [file] = this.$refs.file.files;
        this.preview = file ? URL.createObjectURL(file) : null;
    },
});

export default (Alpine) => {
    Object.entries({ pageLayout, globalSearch, memberPicker, memberDialog, moneyInput, rowForm, reportTable, cameraInput })
        .forEach(([name, component]) => Alpine.data(name, component));
};
