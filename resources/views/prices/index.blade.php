<x-layouts.app title="Comparar preços">
    <a href="{{ route('compras') }}" class="text-sm font-medium text-marca-700 hover:underline">← Compras</a>
    <h1 class="mt-2 text-2xl font-bold text-slate-900">Comparar preços</h1>
    <p class="mt-1 mb-5 text-sm text-slate-600">Baseado só nos preços que sua família pagou. Toque no produto para ver o histórico e a comparação entre estabelecimentos.</p>

    <form method="GET" class="mb-4 flex flex-wrap gap-2" role="search">
        <label for="q" class="sr-only">Buscar produto</label>
        <input id="q" name="q" value="{{ $busca }}" class="campo min-w-0 flex-1 basis-48 py-2" placeholder="Buscar produto">
        <select name="ordem" class="campo w-auto py-2" aria-label="Ordenar" onchange="this.form.submit()">
            <option value="nome" @selected($ordem === 'nome')>Nome</option>
            <option value="subiu" @selected($ordem === 'subiu')>Mais subiram</option>
            <option value="caiu" @selected($ordem === 'caiu')>Mais caíram</option>
        </select>
        <button class="botao-secundario py-2">Buscar</button>
    </form>

    @if ($linhas->isEmpty())
        <div class="cartao text-sm text-slate-600">
            Ainda não há preços registrados{{ $busca ? ' para essa busca' : '' }}. Eles entram quando você finaliza uma compra no modo compras ou lança um cupom fiscal.
            <a href="{{ route('compras.cupom') }}" class="mt-3 block font-semibold text-marca-700 hover:underline">Lançar um cupom</a>
        </div>
    @else
        {{-- Tabela no computador, cartões no celular --}}
        <div class="cartao hidden overflow-x-auto p-0 md:block sm:p-0">
            <table class="w-full text-sm">
                <thead class="border-b border-slate-200 text-left text-xs text-slate-500">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Produto</th>
                        <th scope="col" class="px-3 py-3 text-right font-medium">Último</th>
                        <th scope="col" class="px-3 py-3 text-right font-medium">Menor</th>
                        <th scope="col" class="px-3 py-3 text-right font-medium">Média</th>
                        <th scope="col" class="px-3 py-3 text-right font-medium">Por kg / L / un</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Variação</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($linhas as $l)
                        @php $s = $l['stats']; $p = $l['product']; @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3">
                                <a href="{{ route('despensa.produtos.show', $p) }}" class="font-medium text-slate-900 hover:underline">{{ $p->name }}</a>
                                <span class="block text-xs text-slate-500">{{ collect([$p->brand, $p->packageLabel()])->filter()->join(' · ') }}{{ $p->brand || $p->packageLabel() ? ' · ' : '' }}{{ $s['count'] }} {{ $s['count'] === 1 ? 'compra' : 'compras' }}</span>
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ brl($s['last']) }}<span class="block text-xs text-slate-500">{{ $s['last_store'] }}</span></td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ brl($s['min']) }}<span class="block text-xs text-slate-500">{{ $s['min_store'] }}</span></td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ brl($s['avg']) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $s['per_measure'] ? brl($s['per_measure']['value']).'/'.$s['per_measure']['label'] : '—' }}</td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums {{ ($s['variation'] ?? 0) > 0 ? 'text-red-600' : (($s['variation'] ?? 0) < 0 ? 'text-marca-700' : 'text-slate-400') }}">
                                {{ $s['variation'] === null ? '—' : (($s['variation'] > 0 ? '+' : '').number_format($s['variation'], 1, ',', '.').'%') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <ul class="space-y-3 md:hidden">
            @foreach ($linhas as $l)
                @php $s = $l['stats']; $p = $l['product']; @endphp
                <li>
                    <a href="{{ route('despensa.produtos.show', $p) }}" class="cartao block">
                        <div class="flex items-start justify-between gap-3">
                            <span class="min-w-0">
                                <span class="block truncate font-semibold text-slate-900">{{ $p->name }}</span>
                                <span class="block text-xs text-slate-500">{{ $s['count'] }} {{ $s['count'] === 1 ? 'compra' : 'compras' }}</span>
                            </span>
                            <span class="shrink-0 text-sm font-semibold tabular-nums {{ ($s['variation'] ?? 0) > 0 ? 'text-red-600' : (($s['variation'] ?? 0) < 0 ? 'text-marca-700' : 'text-slate-400') }}">
                                {{ $s['variation'] === null ? '' : (($s['variation'] > 0 ? '+' : '').number_format($s['variation'], 1, ',', '.').'%') }}
                            </span>
                        </div>
                        <dl class="mt-2 grid grid-cols-3 gap-2 text-xs">
                            <div><dt class="text-slate-500">Último</dt><dd class="text-sm font-semibold text-slate-900 tabular-nums">{{ brl($s['last']) }}</dd></div>
                            <div><dt class="text-slate-500">Menor</dt><dd class="text-sm font-semibold text-slate-900 tabular-nums">{{ brl($s['min']) }}</dd><dd class="truncate text-slate-500">{{ $s['min_store'] }}</dd></div>
                            <div><dt class="text-slate-500">Média</dt><dd class="text-sm font-semibold text-slate-900 tabular-nums">{{ brl($s['avg']) }}</dd></div>
                        </dl>
                        @if ($s['per_measure'])<p class="mt-2 text-xs text-slate-600">{{ brl($s['per_measure']['value']) }} por {{ $s['per_measure']['label'] }}</p>@endif
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($semPreco > 0)
        <p class="mt-4 text-xs text-slate-500">{{ $semPreco }} {{ $semPreco === 1 ? 'produto da despensa ainda não tem' : 'produtos da despensa ainda não têm' }} preço de compra registrado.</p>
    @endif
</x-layouts.app>
