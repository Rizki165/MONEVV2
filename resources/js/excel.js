// Ekspor isi elemen [data-export] menjadi file .xlsx. Bagian yang tidak ikut dicetak (print:hidden) juga tidak diekspor.
const HIDDEN = '.print\\:hidden, .row-filtered, [x-cloak], [style*="display: none"]';
const STYLE = { text: 0, bold: 1, title: 2, number: 3, boldNumber: 4, date: 5, header: 6, percent: 7 };

const clean = text => text.replace(/[\s ]+/g, ' ').replace(/[↕▲▼]/g, '').trim();

const cellText = element => {
    if (!element.querySelector('[data-no-export]')) return clean(element.textContent);

    const copy = element.cloneNode(true);
    copy.querySelectorAll('[data-no-export]').forEach(child => child.remove());

    return clean(copy.textContent);
};

// "Rp 1.250.000" menjadi angka, "06/07/2026" menjadi tanggal. No. KTP, telepon, dan No. PK tetap teks.
const toCell = (text, { isAmount = false, isBold = false } = {}) => {
    const date = text.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);

    if (date) {
        return { value: (Date.UTC(date[3], date[2] - 1, date[1]) - Date.UTC(1899, 11, 30)) / 86400000, style: STYLE.date };
    }

    const percent = text.match(/^(\d+(?:,\d+)?)\s?%$/);

    if (percent) {
        return { value: Number((Number(percent[1].replace(',', '.')) / 100).toFixed(6)), style: STYLE.percent };
    }

    const isNumeric = /^(?:Rp\s?)?-?(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,\d+)?$/.test(text);
    const isShortNumber = /^(?:0|[1-9]\d{0,2})$/.test(text);

    if (isNumeric && (isAmount || isShortNumber || text.startsWith('Rp'))) {
        const value = Number(text.replace(/Rp\s?/, '').replaceAll('.', '').replace(',', '.'));

        return { value, style: Number.isInteger(value) ? (isBold ? STYLE.boldNumber : STYLE.number) : (isBold ? STYLE.bold : STYLE.text) };
    }

    return { value: text, style: isBold ? STYLE.bold : STYLE.text };
};

const readTable = (table, startRow) => {
    const taken = new Set();
    const cells = [];
    let row = startRow;
    let actionColumn = null;

    for (const tr of table.rows) {
        if (tr.closest(HIDDEN)) continue;

        let column = 0;

        for (const td of tr.cells) {
            if (td.matches(HIDDEN)) continue;
            while (taken.has(`${row}:${column}`)) column++;

            const text = cellText(td);
            const isHeader = td.tagName === 'TH';

            if (isHeader && text === 'Aksi') actionColumn = column;

            if (column !== actionColumn) {
                const isAmount = td.closest('.text-right') !== null;
                const isBold = td.closest('.font-semibold, .font-bold') !== null;

                cells.push({
                    row,
                    column,
                    rows: td.rowSpan,
                    columns: td.colSpan,
                    ...(isHeader ? { value: text, style: STYLE.header } : toCell(text, { isAmount, isBold })),
                });
            }

            for (let r = 0; r < td.rowSpan; r++) {
                for (let c = 0; c < td.colSpan; c++) taken.add(`${row + r}:${column + c}`);
            }

            column += td.colSpan;
        }

        row++;
    }

    return { cells, nextRow: row };
};

const readContent = (root, title) => {
    const cells = [];
    let row = 0;

    if (!root.querySelector('[data-export-text]')) {
        cells.push({ row, column: 0, value: title, style: STYLE.title });
        row += 2;
    }

    for (const block of root.querySelectorAll('[data-export-text], h2, dl, table')) {
        if (block.closest(HIDDEN)) continue;

        if (block.tagName === 'TABLE') {
            const table = readTable(block, row + 1);
            cells.push(...table.cells);
            row = table.nextRow + 1;
        } else if (block.tagName === 'DL') {
            for (const term of block.querySelectorAll('dt')) {
                const text = cellText(term.parentElement.querySelector('dd'));

                cells.push({ row, column: 0, value: cellText(term), style: STYLE.text });
                cells.push({ row, column: 1, ...toCell(text, { isAmount: /\d\.\d{3}/.test(text) }) });
                row++;
            }
        } else {
            cells.push({ row, column: 0, value: cellText(block), style: STYLE.bold });
            row++;
        }
    }

    return cells;
};

const escapeXml = text => String(text)
    .replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g, '')
    .replace(/[&<>"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[char]);

const columnName = index => (index >= 26 ? columnName(Math.floor(index / 26) - 1) : '') + String.fromCharCode(65 + index % 26);

const reference = (row, column) => columnName(column) + (row + 1);

const sheetXml = cells => {
    const rows = new Map();
    const widths = [];
    const merges = [];

    for (const cell of cells) {
        const { row, column, value, style, rows: rowSpan = 1, columns: columnSpan = 1 } = cell;
        const address = reference(row, column);

        if (!rows.has(row)) rows.set(row, []);
        rows.get(row).push({
            column,
            xml: typeof value === 'number'
                ? `<c r="${address}" s="${style}"><v>${value}</v></c>`
                : `<c r="${address}" s="${style}" t="inlineStr"><is><t xml:space="preserve">${escapeXml(value)}</t></is></c>`,
        });

        if (rowSpan > 1 || columnSpan > 1) {
            merges.push(`<mergeCell ref="${address}:${reference(row + rowSpan - 1, column + columnSpan - 1)}"/>`);
        } else if (![STYLE.title, STYLE.bold].includes(style)) {
            const length = style === STYLE.date ? 10 : String(value).length * (typeof value === 'number' ? 1.35 : 1);
            widths[column] = Math.max(widths[column] ?? 8, Math.min(length + 2, 45));
        }
    }

    const columns = Array.from(widths, (width, index) => `<col min="${index + 1}" max="${index + 1}" width="${width ?? 10}" customWidth="1"/>`).join('');
    const body = [...rows.entries()]
        .sort(([a], [b]) => a - b)
        .map(([row, items]) => `<row r="${row + 1}">${items.sort((a, b) => a.column - b.column).map(item => item.xml).join('')}</row>`)
        .join('');

    return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        + (columns && `<cols>${columns}</cols>`)
        + `<sheetData>${body}</sheetData>`
        + (merges.length ? `<mergeCells count="${merges.length}">${merges.join('')}</mergeCells>` : '')
        + '</worksheet>';
};

const STYLES_XML = `<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts>
<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>
<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFD8F2FD"/></patternFill></fill></fills>
<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="8">
<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>
<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>
<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
<xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>
<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
<xf numFmtId="10" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
</cellXfs></styleSheet>`;

const CRC_TABLE = Uint32Array.from({ length: 256 }, (_, value) => {
    for (let bit = 0; bit < 8; bit++) value = value & 1 ? 0xedb88320 ^ (value >>> 1) : value >>> 1;

    return value;
});

const crc32 = bytes => {
    let crc = 0xffffffff;
    for (const byte of bytes) crc = CRC_TABLE[(crc ^ byte) & 0xff] ^ (crc >>> 8);

    return (crc ^ 0xffffffff) >>> 0;
};

// File .xlsx adalah arsip ZIP; isinya disimpan tanpa kompresi
const zip = files => {
    const encoder = new TextEncoder();
    const parts = [];
    const directory = [];
    let offset = 0;

    const header = (signature, fields) => {
        const view = new DataView(new ArrayBuffer(4 + fields.reduce((size, [, bytes]) => size + bytes, 0)));
        let position = 4;

        view.setUint32(0, signature, true);
        for (const [value, bytes] of fields) {
            bytes === 4 ? view.setUint32(position, value, true) : view.setUint16(position, value, true);
            position += bytes;
        }

        return new Uint8Array(view.buffer);
    };

    for (const [path, content] of Object.entries(files)) {
        const name = encoder.encode(path);
        const data = encoder.encode(`<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n${content}`);
        // versi, penanda, metode, jam, tanggal (1 Jan 1980), CRC, ukuran, ukuran asli, panjang nama, panjang tambahan
        const shared = [[20, 2], [0, 2], [0, 2], [0, 2], [33, 2], [crc32(data), 4], [data.length, 4], [data.length, 4], [name.length, 2], [0, 2]];
        const local = header(0x04034b50, shared);

        parts.push(local, name, data);
        directory.push(header(0x02014b50, [[20, 2], ...shared, [0, 2], [0, 2], [0, 2], [0, 4], [offset, 4]]), name);
        offset += local.length + name.length + data.length;
    }

    const size = directory.reduce((total, part) => total + part.length, 0);
    const count = Object.keys(files).length;

    return new Blob(
        [...parts, ...directory, header(0x06054b50, [[0, 2], [0, 2], [count, 2], [count, 2], [size, 4], [offset, 4], [0, 2]])],
        { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' },
    );
};

const workbook = (cells, title) => {
    const office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const packaging = 'http://schemas.openxmlformats.org/package/2006';
    const content = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
    const sheetName = escapeXml(title.replace(/[[\]:*?/\\']/g, ' ').slice(0, 31).trim() || 'Data');

    return zip({
        '[Content_Types].xml': `<Types xmlns="${packaging}/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="${content}.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="${content}.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="${content}.styles+xml"/></Types>`,
        '_rels/.rels': `<Relationships xmlns="${packaging}/relationships"><Relationship Id="rId1" Type="${office}/officeDocument" Target="xl/workbook.xml"/></Relationships>`,
        'xl/workbook.xml': `<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="${office}"><sheets><sheet name="${sheetName}" sheetId="1" r:id="rId1"/></sheets></workbook>`,
        'xl/_rels/workbook.xml.rels': `<Relationships xmlns="${packaging}/relationships"><Relationship Id="rId1" Type="${office}/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="${office}/styles" Target="styles.xml"/></Relationships>`,
        'xl/styles.xml': STYLES_XML,
        'xl/worksheets/sheet1.xml': sheetXml(cells),
    });
};

// Daftar data hanya menampilkan satu halaman, jadi seluruh datanya diminta ulang dari server
const fetchAllRows = async () => {
    const url = new URL(window.location);
    url.searchParams.delete('page');
    url.searchParams.set('ekspor', '1');

    const response = await fetch(url);

    if (!response.ok || response.redirected) throw new Error(`Ekspor gagal (${response.status})`);

    return new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-export]');
};

export default async (button, isPaginated = false) => {
    const title = document.title.split(' | ')[0];
    button.disabled = true;

    try {
        const root = isPaginated ? await fetchAllRows() : document.querySelector('[data-export]');
        const link = document.createElement('a');

        link.href = URL.createObjectURL(workbook(readContent(root, title), title));
        link.download = `${title.replace(/[^\w-]+/g, '-')}-${new Date().toLocaleDateString('sv')}.xlsx`;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 10000);
    } catch (error) {
        console.error(error);
        alert('File Excel gagal dibuat. Muat ulang halaman lalu coba lagi.');
    } finally {
        button.disabled = false;
    }
};
