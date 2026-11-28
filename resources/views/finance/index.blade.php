@php
    $maiorMes = max((float) $meses->max('total'), 0.01);
    $limite = $orcamento !== null ? (float) $orcamento : null;
    $escala = max($maiorMes, $limite ?? 0);
@endphp
<x-layouts.app title="Financeiro">
    <a href="{{ route('compras') }}" class="text-sm font-medium text-marca-700 hover:underline">← Compras</a>
    <h1 class="mt-2 mb-4 text-2xl font-bold text-slate-900">Financeiro</h1>

    {{-- Filtro de período (uma linha acima dos gráficos) --}}
    <form method="GET" class="mb-5 flex flex-wrap items-end gap-2">
        <div>
            <label for="periodo" class="rotulo">Período</label>
            <select id="periodo" name="periodo" class="campo w-auto py-2" onchange="if (this.value !== 'personalizado') this.form.submit(); else document.getElementById('datas').classList.remove('hidden')">
                @foreach (\App\Http\Controllers\FinanceController::PERIODOS as $k => $v)<option value="{{ $k }}" @selected($periodo === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div id="datas" class="flex flex-wrap items-end gap-2 {{ $periodo === 'personalizado' ? '' : 'hidden' }}">
            <div><label for="de" class="rotulo">De</label><input id="de" type="date" name="de" value="{{ $de->format('Y-m-d') }}" class="campo py-2"></div>
            <div><label for="ate" class="rotulo">Até</label><input id="ate" type="date" name="ate" value="{{ $ate->format('Y-m-d') }}" class="campo py-2"></div>
            <button class="botao-secundario py-2">Aplicar</button>
        </div>
        <p class="pb-2 text-sm text-slate-500">{{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }}</p>
    </form>

    <section class="grid gap-3 sm:grid-cols-3" aria-label="Resumo do período">
        <div class="rounded-2xl bg-marca-600 p-5 text-white">
            <p class="text-sm text-marca-100">Gasto no período</p>
            <p class="mt-1 text-3xl font-bold tabular-nums">{{ brl($total) }}</p>
            <p class="text-xs text-marca-100">{{ $quantidade }} {{ $quantidade === 1 ? 'compra' : 'compras' }}</p>
        </div>
        <div class="cartao">
            <p class="text-sm text-slate-500">Ticket médio</p>
            <p class="mt-1 text-2xl font-bold text-slate-900 tabular-nums">{{ brl($ticket) }}</p>
        </div>
        <div class="cartao">
            <p class="text-sm text-slate-500">Economia no mês</p>
            @if ($economia['itens'] > 0)
                <p class="mt-1 text-2xl font-bold tabular-nums {{ $economia['valor'] < 0 ? 'text-red-600' : 'text-marca-700' }}">{{ brl($economia['valor']) }}</p>
                <p class="text-xs text-slate-500">{{ $economia['itens'] }} {{ $economia['itens'] === 1 ? 'item comparado' : 'itens comparados' }} com a compra anterior</p>
            @else
                <p class="mt-1 text-2xl font-bold text-slate-300">—</p>
                <p class="text-xs text-slate-500">Precisa de recompras com preço registrado.</p>
            @endif
        </div>
    </section>

    {{-- Evolução mensal --}}
    <section class="cartao mt-5" aria-labelledby="titulo-mensal">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="titulo-mensal" class="font-semibold text-slate-900">Gastos por mês</h2>
            @if ($limite !== null)<p class="flex items-center gap-1.5 text-xs text-slate-500"><span class="inline-block w-4 border-t-2 border-dashed border-slate-400"></span> Orçamento {{ brl($limite) }}</p>@endif
        </div>
        <div class="relative mt-4 flex h-44 items-end gap-2 border-b border-slate-200 sm:gap-4" role="img" aria-label="Gastos dos últimos 6 meses">
            @if ($limite !== null)
                <div class="pointer-events-none absolute inset-x-0 border-t-2 border-dashed border-slate-400" style="bottom: {{ round($limite / $escala * 100, 1) }}%"></div>
            @endif
            @foreach ($meses as $m)
                <div class="group relative flex h-full flex-1 flex-col justify-end" title="{{ $m['nome'] }}: {{ brl($m['total']) }}" tabindex="0">
                    <span class="pointer-events-none absolute -top-1 left-1/2 z-10 hidden -translate-x-1/2 -translate-y-full rounded-md bg-slate-900 px-2 py-1 text-xs whitespace-nowrap text-white group-hover:block group-focus:block">{{ brl($m['total']) }}</span>
                    <div class="mx-auto w-full max-w-12 rounded-t {{ $limite !== null && $m['total'] > $limite ? 'bg-amber-500' : 'bg-marca-600' }}" style="height: {{ $m['total'] > 0 ? max(2, round($m['total'] / $escala * 100, 1)) : 0 }}%"></div>
                </div>
            @endforeach
        </div>
        <div class="mt-1 flex gap-2 text-center text-xs text-slate-500 sm:gap-4">
            @foreach ($meses as $m)<span class="flex-1">{{ $m['rotulo'] }}</span>@endforeach
        </div>
        @if ($limite !== null && $meses->contains(fn ($m) => $m['total'] > $limite))
            <p class="mt-2 text-xs text-amber-700">Barras em laranja passaram do orçamento.</p>
        @endif
        <details class="mt-3 text-sm">
            <summary class="cursor-pointer text-xs font-semibold text-marca-700">Ver como tabela</summary>
            <table class="mt-2 w-full text-sm">
                <tbody class="divide-y divide-slate-100">
                    @foreach ($meses as $m)<tr><th scope="row" class="py-1.5 text-left font-normal text-slate-600">{{ $m['nome'] }}</th><td class="py-1.5 text-right tabular-nums">{{ brl($m['total']) }}</td></tr>@endforeach
                </tbody>
            </table>
        </details>
    </section>

    <div class="mt-5 grid gap-5 md:grid-cols-2">
        <section class="cartao" aria-labelledby="titulo-cat">
            <h2 id="titulo-cat" class="font-semibold text-slate-900">Por categoria</h2>
            <x-bar-list :dados="$porCategoria" />
            <p class="mt-3 text-xs text-slate-500">A categoria vem do local do produto na despensa. Itens lançados só como despesa ficam em "Sem categoria".</p>
        </section>
        <section class="cartao" aria-labelledby="titulo-loja">
            <h2 id="titulo-loja" class="font-semibold text-slate-900">Por estabelecimento</h2>
            <x-bar-list :dados="$porLoja" />
        </section>
        <section class="cartao md:col-span-2" aria-labelledby="titulo-itens">
            <h2 id="titulo-itens" class="font-semibold text-slate-900">Itens que mais pesaram</h2>
            <x-bar-list :dados="$maisCaros->pluck('total', 'nome')" />
            <a href="{{ route('compras.precos') }}" class="mt-4 inline-block text-sm font-semibold text-marca-700 hover:underline">Ver evolução dos preços</a>
        </section>
    </div>
</x-layouts.app>
