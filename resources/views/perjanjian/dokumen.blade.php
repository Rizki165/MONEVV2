{{-- Dokumen PK dalam HTML, dibagi per halaman di setiap pemisah halaman. Ukuran dalam cm/pt sama dengan file Word (App\Support\WordDocument). --}}
@php
    use App\Support\WordDocument;

    $sheets = collect($blocks)->reduce(function (array $sheets, array $block) {
        if ($block['type'] === 'pagebreak') {
            $sheets[] = [];
        } else {
            $sheets[array_key_last($sheets)][] = $block;
        }

        return $sheets;
    }, [[]]);

    $runs = fn (array $runs): string => collect($runs)->map(function (array $run) {
        $html = nl2br(e(str_replace("\t", ' ', $run['text'])), false);

        foreach (['bold' => 'strong', 'italic' => 'em', 'underline' => 'u', 'strike' => 's'] as $style => $tag) {
            if ($run[$style] ?? false) {
                $html = "<{$tag}>{$html}</{$tag}>";
            }
        }

        return match (true) {
            $run['missing'] ?? false => '<span class="pk-missing">'.$html.'</span>',
            $run['field'] ?? false => '<span class="pk-field">'.$html.'</span>',
            default => $html,
        };
    })->implode('');

    $size = fn (array $block) => isset($block['size']) ? 'font-size: '.$block['size'].'pt;' : '';
@endphp

@foreach ($sheets as $sheet)
<div class="pk-sheet shadow-sm ring-1 ring-slate-200 print:shadow-none print:ring-0">
    @foreach ($sheet as $block)
        @switch($block['type'])
            @case('letterhead')
                <div style="display: flex; align-items: center; margin-bottom: 6pt;">
                    <img src="{{ asset('images/logo.png') }}" alt="KSP Sejahtera Abadi" style="width: 5.6cm; flex: none;">
                    <div style="margin-left: 0.6cm; padding-left: 0.5cm; border-left: 1px solid #999; font-family: Calibri, Carlito, 'Segoe UI', sans-serif; font-size: 10pt; line-height: 1.35; color: #333;">
                        @foreach ($block['lines'] as $line)
                        <div>{{ $line }}</div>
                        @endforeach
                    </div>
                </div>
                @break

            @case('paragraph')
                @php
                    $hanging = isset($block['marker']) ? $block['left'] - ($block['markerAt'] ?? 0) : 0;
                @endphp
                <p style="text-align: {{ $block['align'] === 'both' ? 'justify' : $block['align'] }}; margin: {{ $block['before'] }}pt 0 {{ $block['after'] }}pt {{ $block['left'] }}cm; {{ $hanging > 0 ? "text-indent: -{$hanging}cm;" : '' }} {{ $size($block) }}">@isset($block['marker'])<span style="display: inline-block; width: {{ $hanging }}cm; text-indent: 0;">{{ $block['marker'] }}</span>@endisset{!! $runs($block['runs']) ?: '&nbsp;' !!}</p>
                @break

            @case('fields')
                @php
                    $widths = array_values(array_filter([$block['markerWidth'], $block['labelWidth'], 0.35]));
                    $widths[] = WordDocument::TEXT_WIDTH - $block['left'] - array_sum($widths);
                @endphp
                <table style="margin: 0 0 3pt {{ $block['left'] }}cm; width: {{ WordDocument::TEXT_WIDTH - $block['left'] }}cm; {{ $size($block) }}">
                    <colgroup>
                        @foreach ($widths as $width)
                        <col style="width: {{ $width }}cm;">
                        @endforeach
                    </colgroup>
                    @foreach ($block['rows'] as $row)
                    <tr>
                        @if ($block['markerWidth'] > 0)<td>{{ $row['marker'] }}</td>@endif
                        <td>{!! $runs($row['label']) !!}</td>
                        <td>:</td>
                        <td>{!! $runs($row['value']) !!}</td>
                    </tr>
                    @endforeach
                </table>
                @break

            @case('signatures')
                <div style="display: grid; grid-template-columns: repeat({{ count($block['columns']) }}, minmax(0, 1fr)); margin-bottom: 6pt; break-inside: avoid;">
                    @foreach ($block['columns'] as $column)
                    <div style="text-align: {{ $column['align'] }};">
                        @foreach ($column['top'] as $line)
                        <p>{!! $runs($line) ?: '&nbsp;' !!}</p>
                        @endforeach
                        <div style="height: {{ $block['gap'] * 1.15 }}em;"></div>
                        <p>{!! $runs($column['name']) ?: '&nbsp;' !!}</p>
                    </div>
                    @endforeach
                </div>
                @break

            @case('table')
                <table class="pk-grid" style="width: {{ array_sum($block['widths']) }}cm; margin: 0 auto 3pt; font-size: 11pt;">
                    <colgroup>
                        @foreach ($block['widths'] as $width)
                        <col style="width: {{ $width }}cm;">
                        @endforeach
                    </colgroup>
                    <tr style="background: #eee;">
                        @foreach ($block['headers'] as $header)
                        <th>{{ $header }}</th>
                        @endforeach
                    </tr>
                    @foreach ($block['rows'] as $row)
                    <tr>
                        @foreach ($row as $index => $cell)
                        <td style="text-align: {{ $block['align'][$index] ?? 'left' }};">{{ $cell }}</td>
                        @endforeach
                    </tr>
                    @endforeach
                </table>
                @break

            @case('spacer')
                @for ($line = 0; $line < ($block['lines'] ?? 1); $line++)
                <p>&nbsp;</p>
                @endfor
                @break
        @endswitch
    @endforeach
</div>
@endforeach
