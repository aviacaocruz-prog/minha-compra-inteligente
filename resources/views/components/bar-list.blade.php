@props(['dados', 'vazio' => 'Sem dados no período.'])
{{-- Barras horizontais de uma série só (magnitude, um tom de verde). O valor fica no texto ao lado, não na cor. --}}
@php $maior = max((float) collect($dados)->max(fn ($v) => is_array($v) ? $v['total'] : $v), 0.01); @endphp
@if (collect($dados)->isEmpty())
    <p class="mt-2 text-sm text-slate-500">{{ $vazio }}</p>
@else
    <ul class="mt-3 space-y-3">
        @foreach ($dados as $rotulo => $valor)
            @php $v = is_array($valor) ? $valor['total'] : $valor; @endphp
            <li title="{{ $rotulo }}: {{ brl($v) }}">
                <div class="flex justify-between gap-3 text-sm">
                    <span class="truncate text-slate-700">{{ $rotulo }}@if (is_array($valor) && isset($valor['compras'])) <span class="text-xs text-slate-400">· {{ $valor['compras'] }} {{ $valor['compras'] === 1 ? 'compra' : 'compras' }}</span>@endif</span>
                    <span class="shrink-0 font-semibold text-slate-900 tabular-nums">{{ brl($v) }}</span>
                </div>
                <div class="mt-1 h-2 rounded-full bg-slate-100">
                    <div class="h-2 rounded-full bg-marca-600" style="width: {{ max(2, round($v / $maior * 100, 1)) }}%"></div>
                </div>
            </li>
        @endforeach
    </ul>
@endif
