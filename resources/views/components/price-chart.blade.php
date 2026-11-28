@props(['itens'])
@php
    // Linha simples da evolução do preço unitário (uma série, uma cor). Passe o mouse ou toque nos pontos para ver o valor.
    $pontos = $itens->values();
    $w = 400; $h = 190; $pl = 52; $pr = 12; $pt = 12; $pb = 28;
    $min = (float) $pontos->min('unit_price'); $max = (float) $pontos->max('unit_price');
    if ($max - $min < 0.01) { $min = max(0, $min - 1); $max = $max + 1; }
    $pad = ($max - $min) * 0.1; $min = max(0, $min - $pad); $max = $max + $pad;
    $n = $pontos->count();
    $x = fn ($i) => $n === 1 ? $pl + ($w - $pl - $pr) / 2 : $pl + $i * ($w - $pl - $pr) / ($n - 1);
    $y = fn ($v) => $pt + ($max - (float) $v) / ($max - $min) * ($h - $pt - $pb);
    $caminho = $pontos->map(fn ($p, $i) => ($i ? 'L' : 'M').round($x($i), 1).' '.round($y($p->unit_price), 1))->join(' ');
    $grades = [$max, ($max + $min) / 2, $min];
@endphp
<figure class="mt-3">
    <svg viewBox="0 0 {{ $w }} {{ $h }}" class="h-auto w-full" role="img" aria-label="Evolução do preço pago, de {{ brl($pontos->first()->unit_price) }} a {{ brl($pontos->last()->unit_price) }}">
        @foreach ($grades as $g)
            <line x1="{{ $pl }}" x2="{{ $w - $pr }}" y1="{{ round($y($g), 1) }}" y2="{{ round($y($g), 1) }}" class="stroke-slate-200" stroke-width="1" />
            <text x="{{ $pl - 8 }}" y="{{ round($y($g), 1) + 4 }}" text-anchor="end" class="fill-slate-500" font-size="13">{{ number_format($g, 2, ',', '.') }}</text>
        @endforeach
        <path d="{{ $caminho }}" fill="none" class="stroke-marca-600" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
        @foreach ($pontos as $i => $p)
            <g>
                <circle cx="{{ round($x($i), 1) }}" cy="{{ round($y($p->unit_price), 1) }}" r="14" fill="transparent" />
                <circle cx="{{ round($x($i), 1) }}" cy="{{ round($y($p->unit_price), 1) }}" r="4.5" class="fill-marca-600 stroke-white" stroke-width="2" />
                <title>{{ $p->purchase->purchased_at->format('d/m/Y') }} · {{ $p->purchase->store?->name ?? 'Sem estabelecimento' }}: {{ brl($p->unit_price) }}</title>
            </g>
        @endforeach
        <text x="{{ $pl }}" y="{{ $h - 6 }}" class="fill-slate-500" font-size="13">{{ $pontos->first()->purchase->purchased_at->format('d/m/y') }}</text>
        @if ($n > 1)<text x="{{ $w - $pr }}" y="{{ $h - 6 }}" text-anchor="end" class="fill-slate-500" font-size="13">{{ $pontos->last()->purchase->purchased_at->format('d/m/y') }}</text>@endif
    </svg>
    <figcaption class="sr-only">Preço unitário pago em cada compra, em reais.</figcaption>
</figure>
