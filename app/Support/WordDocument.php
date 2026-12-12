<?php

namespace App\Support;

/**
 * Mengubah susunan blok dokumen (lihat LoanAgreement::blocks) menjadi file Word .docx.
 * Kertas A4, Times New Roman 12, nomor halaman "1 / 8" di kanan bawah.
 *
 * Teks tiap blok berupa daftar potongan (run): ['text', 'bold', 'italic', 'underline', 'strike'].
 */
class WordDocument
{
    /** Lebar area tulis dalam cm: A4 21 cm dikurangi margin kiri-kanan 2 cm */
    public const TEXT_WIDTH = 17.0;

    private const TWIPS_PER_CM = 567;

    private const EMU_PER_CM = 360000;

    private bool $pageBreakPending = false;

    private int $drawingId = 0;

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    public function __construct(private array $blocks, private string $title) {}

    public function contents(): string
    {
        return (new ZipFile)
            ->add('[Content_Types].xml', $this->contentTypes())
            ->add('_rels/.rels', $this->packageRelations())
            ->add('docProps/core.xml', $this->coreProperties())
            ->add('word/_rels/document.xml.rels', $this->documentRelations())
            ->add('word/document.xml', $this->document())
            ->add('word/styles.xml', $this->styles())
            ->add('word/settings.xml', $this->settings())
            ->add('word/footer1.xml', $this->footer())
            ->add('word/media/logo.png', (string) file_get_contents(public_path('images/logo.png')))
            ->contents();
    }

    private function document(): string
    {
        $body = collect($this->blocks)->map(fn (array $block) => $this->block($block))->implode('');
        $margin = fn (float $cm) => $this->twips($cm);

        return $this->xml('<w:document '.$this->namespaces().'><w:body>'.$body
            .'<w:sectPr><w:footerReference w:type="default" r:id="rIdFooter"/>'
            .'<w:pgSz w:w="11906" w:h="16838"/>'
            .'<w:pgMar w:top="'.$margin(1.5).'" w:right="'.$margin(2).'" w:bottom="'.$margin(1.5).'" w:left="'.$margin(2).'" w:header="'.$margin(0.8).'" w:footer="'.$margin(0.8).'" w:gutter="0"/>'
            .'</w:sectPr></w:body></w:document>');
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function block(array $block): string
    {
        if ($block['type'] === 'pagebreak') {
            $this->pageBreakPending = true;

            return '';
        }

        $xml = match ($block['type']) {
            'paragraph' => $this->paragraph($block),
            'spacer' => str_repeat($this->paragraph(['runs' => [], 'after' => 0]), $block['lines'] ?? 1),
            'fields' => $this->fields($block),
            'signatures' => $this->signatures($block),
            'table' => $this->table($block),
            'letterhead' => $this->letterhead($block),
        };

        // Halaman baru di depan tabel: paragraf kosong berisi pemisah halaman
        if ($this->pageBreakPending) {
            $this->pageBreakPending = false;
            $xml = '<w:p><w:pPr><w:spacing w:after="0"/></w:pPr><w:r><w:br w:type="page"/></w:r></w:p>'.$xml;
        }

        return $xml;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function paragraph(array $block): string
    {
        // Urutan elemen mengikuti skema Word: keepNext, pageBreakBefore, spacing, ind, jc
        $properties = ($block['keepNext'] ?? false) ? '<w:keepNext/>' : '';

        if ($this->pageBreakPending) {
            $this->pageBreakPending = false;
            $properties .= '<w:pageBreakBefore/>';
        }

        $properties .= '<w:spacing w:before="'.(int) (($block['before'] ?? 0) * 20).'" w:after="'.(int) (($block['after'] ?? 3) * 20).'"/>';

        $left = (float) ($block['left'] ?? 0);
        $marker = '';

        if (isset($block['marker'])) {
            $hanging = $left - (float) ($block['markerAt'] ?? 0);
            $properties .= '<w:ind w:left="'.$this->twips($left).'" w:hanging="'.$this->twips($hanging).'"/>';
            $marker = $this->runs([['text' => $block['marker']."\t"]], $block['size'] ?? null);
        } elseif ($left > 0) {
            $properties .= '<w:ind w:left="'.$this->twips($left).'"/>';
        }

        $properties .= '<w:jc w:val="'.($block['align'] ?? 'both').'"/>';

        return '<w:p><w:pPr>'.$properties.'</w:pPr>'.$marker.$this->runs($block['runs'], $block['size'] ?? null).'</w:p>';
    }

    /**
     * Daftar "Nama : isi" tanpa garis, tiap baris satu label.
     *
     * @param  array<string, mixed>  $block
     */
    private function fields(array $block): string
    {
        $left = (float) ($block['left'] ?? 0);
        $markerWidth = (float) ($block['markerWidth'] ?? 0);
        $labelWidth = (float) ($block['labelWidth'] ?? 4.5);
        $colonWidth = 0.35;
        $widths = array_values(array_filter([$markerWidth, $labelWidth, $colonWidth, self::TEXT_WIDTH - $left - $markerWidth - $labelWidth - $colonWidth]));
        $size = $block['size'] ?? null;

        $rows = collect($block['rows'])->map(function (array $row) use ($markerWidth) {
            $cells = $markerWidth > 0 ? [[['text' => $row['marker'] ?? '']]] : [];
            $cells[] = $row['label'];
            $cells[] = [['text' => ':']];
            $cells[] = $row['value'];

            return $cells;
        });

        return $this->plainTable($widths, $rows->all(), $left, $size);
    }

    /**
     * @param  list<float>  $widths
     * @param  list<list<list<array<string, mixed>>>>  $rows
     */
    private function plainTable(array $widths, array $rows, float $left = 0, ?float $size = null, string $align = 'left'): string
    {
        $grid = collect($widths)->map(fn (float $width) => '<w:gridCol w:w="'.$this->twips($width).'"/>')->implode('');

        $body = collect($rows)->map(fn (array $cells) => '<w:tr><w:trPr><w:cantSplit/></w:trPr>'.collect($cells)->map(
            fn (array $runs, int $index) => '<w:tc><w:tcPr><w:tcW w:w="'.$this->twips($widths[$index]).'" w:type="dxa"/></w:tcPr>'
                .'<w:p><w:pPr><w:spacing w:after="20"/><w:jc w:val="'.$align.'"/></w:pPr>'.$this->runs($runs, $size).'</w:p></w:tc>'
        )->implode('').'</w:tr>')->implode('');

        return '<w:tbl><w:tblPr><w:tblW w:w="'.$this->twips(array_sum($widths)).'" w:type="dxa"/><w:tblInd w:w="'.$this->twips($left).'" w:type="dxa"/>'
            .'<w:tblBorders>'.$this->borders('none').'</w:tblBorders><w:tblLayout w:type="fixed"/>'
            .'<w:tblCellMar><w:left w:w="0" w:type="dxa"/><w:right w:w="57" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid>'.$grid.'</w:tblGrid>'.$body.'</w:tbl>';
    }

    /**
     * Kolom tanda tangan berdampingan: judul, ruang kosong, lalu nama.
     *
     * @param  array<string, mixed>  $block
     */
    private function signatures(array $block): string
    {
        $columns = $block['columns'];
        $width = self::TEXT_WIDTH / count($columns);
        $gap = $block['gap'] ?? 4;

        $cells = collect($columns)->map(function (array $column) use ($width, $gap) {
            $align = $column['align'] ?? 'center';
            $paragraph = fn (array $runs) => '<w:p><w:pPr><w:keepNext/><w:spacing w:after="0"/><w:jc w:val="'.$align.'"/></w:pPr>'.$this->runs($runs).'</w:p>';

            return '<w:tc><w:tcPr><w:tcW w:w="'.$this->twips($width).'" w:type="dxa"/></w:tcPr>'
                .collect($column['top'])->map($paragraph)->implode('')
                .str_repeat($paragraph([]), $gap)
                .$paragraph($column['name'])
                .'</w:tc>';
        })->implode('');

        return '<w:tbl><w:tblPr><w:tblW w:w="'.$this->twips(self::TEXT_WIDTH).'" w:type="dxa"/><w:tblBorders>'.$this->borders('none').'</w:tblBorders>'
            .'<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid>'.str_repeat('<w:gridCol w:w="'.$this->twips($width).'"/>', count($columns)).'</w:tblGrid>'
            .'<w:tr><w:trPr><w:cantSplit/></w:trPr>'.$cells.'</w:tr></w:tbl>'
            .'<w:p><w:pPr><w:spacing w:after="'.(int) (($block['after'] ?? 6) * 20).'"/></w:pPr></w:p>';
    }

    /**
     * Tabel bergaris, mis. jadwal angsuran.
     *
     * @param  array<string, mixed>  $block
     */
    private function table(array $block): string
    {
        $widths = $block['widths'];
        $alignments = $block['align'] ?? [];
        $cell = fn (string $text, int $index, bool $header) => '<w:tc><w:tcPr><w:tcW w:w="'.$this->twips($widths[$index]).'" w:type="dxa"/>'
            .($header ? '<w:shd w:val="clear" w:color="auto" w:fill="EEEEEE"/>' : '').'<w:vAlign w:val="center"/></w:tcPr>'
            .'<w:p><w:pPr><w:spacing w:before="20" w:after="20"/><w:jc w:val="'.($header ? 'center' : ($alignments[$index] ?? 'left')).'"/></w:pPr>'
            .$this->runs([['text' => $text, 'bold' => $header]], $block['size'] ?? 11).'</w:p></w:tc>';

        $rows = collect([$block['headers']])->map(fn (array $row) => '<w:tr><w:trPr><w:tblHeader/></w:trPr>'.collect($row)->map(fn ($text, $index) => $cell((string) $text, $index, true))->implode('').'</w:tr>')
            ->concat(collect($block['rows'])->map(fn (array $row) => '<w:tr><w:trPr><w:cantSplit/></w:trPr>'.collect($row)->map(fn ($text, $index) => $cell((string) $text, $index, false))->implode('').'</w:tr>'))
            ->implode('');

        return '<w:tbl><w:tblPr><w:tblW w:w="'.$this->twips(array_sum($widths)).'" w:type="dxa"/><w:jc w:val="center"/>'
            .'<w:tblBorders>'.$this->borders('single').'</w:tblBorders><w:tblLayout w:type="fixed"/>'
            .'<w:tblCellMar><w:left w:w="85" w:type="dxa"/><w:right w:w="85" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid>'.collect($widths)->map(fn (float $width) => '<w:gridCol w:w="'.$this->twips($width).'"/>')->implode('').'</w:tblGrid>'
            .$rows.'</w:tbl><w:p><w:pPr><w:spacing w:after="60"/></w:pPr></w:p>';
    }

    /**
     * Kop surat: logo, garis tegak, dan nomor badan hukum.
     *
     * @param  array<string, mixed>  $block
     */
    private function letterhead(array $block): string
    {
        $logoWidth = 5.6;
        $logoHeight = round($logoWidth * 652 / 1403, 2);
        $id = ++$this->drawingId;
        $cx = (int) ($logoWidth * self::EMU_PER_CM);
        $cy = (int) ($logoHeight * self::EMU_PER_CM);

        $logo = '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:docPr id="'.$id.'" name="Logo '.$id.'"/>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
            .'<pic:nvPicPr><pic:cNvPr id="'.$id.'" name="logo.png"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill><a:blip r:embed="rIdLogo"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            .'</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';

        $lines = collect($block['lines'])->map(fn (string $line) => '<w:p><w:pPr><w:spacing w:after="0"/></w:pPr>'
            .'<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:color w:val="333333"/><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">'.$this->escape($line).'</w:t></w:r></w:p>')->implode('');

        $first = $logoWidth + 0.6;

        return '<w:tbl><w:tblPr><w:tblW w:w="'.$this->twips(self::TEXT_WIDTH).'" w:type="dxa"/><w:tblBorders>'.$this->borders('none').'</w:tblBorders><w:tblLayout w:type="fixed"/></w:tblPr>'
            .'<w:tblGrid><w:gridCol w:w="'.$this->twips($first).'"/><w:gridCol w:w="'.$this->twips(self::TEXT_WIDTH - $first).'"/></w:tblGrid><w:tr>'
            .'<w:tc><w:tcPr><w:tcW w:w="'.$this->twips($first).'" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr><w:p><w:pPr><w:spacing w:after="0"/></w:pPr>'.$logo.'</w:p></w:tc>'
            .'<w:tc><w:tcPr><w:tcW w:w="'.$this->twips(self::TEXT_WIDTH - $first).'" w:type="dxa"/><w:tcBorders><w:left w:val="single" w:sz="6" w:space="0" w:color="999999"/></w:tcBorders>'
            .'<w:tcMar><w:left w:w="'.$this->twips(0.5).'" w:type="dxa"/></w:tcMar><w:vAlign w:val="center"/></w:tcPr>'.$lines.'</w:tc>'
            .'</w:tr></w:tbl><w:p><w:pPr><w:spacing w:after="120"/></w:pPr></w:p>';
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     */
    private function runs(array $runs, ?float $size = null): string
    {
        return collect($runs)->map(function (array $run) use ($size) {
            $properties = ($run['bold'] ?? false ? '<w:b/>' : '')
                .($run['italic'] ?? false ? '<w:i/>' : '')
                .($run['strike'] ?? false ? '<w:strike/>' : '')
                .($size ? '<w:sz w:val="'.(int) ($size * 2).'"/><w:szCs w:val="'.(int) ($size * 2).'"/>' : '')
                .($run['underline'] ?? false ? '<w:u w:val="single"/>' : '');

            // Tab dan baris baru di dalam teks menjadi elemen Word sendiri
            $text = collect(preg_split('/(\t|\n)/', $run['text'], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY))
                ->map(fn (string $part) => match ($part) {
                    "\t" => '<w:tab/>',
                    "\n" => '<w:br/>',
                    default => '<w:t xml:space="preserve">'.$this->escape($part).'</w:t>',
                })
                ->implode('');

            return '<w:r>'.($properties ? '<w:rPr>'.$properties.'</w:rPr>' : '').$text.'</w:r>';
        })->implode('');
    }

    private function footer(): string
    {
        $field = fn (string $name) => '<w:fldSimple w:instr=" '.$name.' "><w:r><w:rPr><w:sz w:val="18"/></w:rPr><w:t>1</w:t></w:r></w:fldSimple>';

        return $this->xml('<w:ftr '.$this->namespaces().'><w:p><w:pPr><w:jc w:val="right"/><w:spacing w:after="0"/></w:pPr>'
            .$field('PAGE').'<w:r><w:rPr><w:sz w:val="18"/></w:rPr><w:t xml:space="preserve"> / </w:t></w:r>'.$field('NUMPAGES').'</w:p></w:ftr>');
    }

    private function styles(): string
    {
        return $this->xml('<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:eastAsia="Times New Roman" w:cs="Times New Roman"/>'
            .'<w:sz w:val="24"/><w:szCs w:val="24"/><w:lang w:val="id-ID"/></w:rPr></w:rPrDefault>'
            .'<w:pPrDefault><w:pPr><w:spacing w:after="60" w:line="240" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            .'<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:tblPr><w:tblInd w:w="0" w:type="dxa"/>'
            .'<w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
            .'</w:styles>');
    }

    private function settings(): string
    {
        return $this->xml('<w:settings xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:defaultTabStop w:val="567"/>'
            .'<w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="15"/></w:compat></w:settings>');
    }

    private function contentTypes(): string
    {
        $type = 'application/vnd.openxmlformats-officedocument.wordprocessingml';

        return $this->xml('<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>'
            .'<Override PartName="/word/document.xml" ContentType="'.$type.'.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="'.$type.'.styles+xml"/>'
            .'<Override PartName="/word/settings.xml" ContentType="'.$type.'.settings+xml"/>'
            .'<Override PartName="/word/footer1.xml" ContentType="'.$type.'.footer+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'</Types>');
    }

    private function packageRelations(): string
    {
        return $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'</Relationships>');
    }

    private function documentRelations(): string
    {
        $base = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';

        return $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rIdStyles" Type="'.$base.'styles" Target="styles.xml"/>'
            .'<Relationship Id="rIdSettings" Type="'.$base.'settings" Target="settings.xml"/>'
            .'<Relationship Id="rIdFooter" Type="'.$base.'footer" Target="footer1.xml"/>'
            .'<Relationship Id="rIdLogo" Type="'.$base.'image" Target="media/logo.png"/>'
            .'</Relationships>');
    }

    private function coreProperties(): string
    {
        return $this->xml('<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:title>'.$this->escape($this->title).'</dc:title><dc:creator>'.$this->escape(config('koperasi.nama')).'</dc:creator>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.now()->utc()->format('Y-m-d\TH:i:s\Z').'</dcterms:created></cp:coreProperties>');
    }

    private function borders(string $style): string
    {
        $attributes = $style === 'none' ? 'w:val="none" w:sz="0" w:space="0" w:color="auto"' : 'w:val="single" w:sz="6" w:space="0" w:color="000000"';

        return collect(['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])->map(fn (string $side) => '<w:'.$side.' '.$attributes.'/>')->implode('');
    }

    private function namespaces(): string
    {
        return 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
            .'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            .'xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
    }

    private function twips(float $cm): int
    {
        return (int) round($cm * self::TWIPS_PER_CM);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function xml(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n".$body;
    }
}
