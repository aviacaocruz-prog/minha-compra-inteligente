<x-layouts.app :title="$list->name">
    <a href="{{ route('compras') }}" class="text-sm font-medium text-marca-700 hover:underline">← Compras</a>

    <div class="mt-2 mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ $list->name }}</h1>
            <p class="text-sm text-slate-500">
                {{ $list->items->count() }} {{ $list->items->count() === 1 ? 'item' : 'itens' }} · {{ $list->statusLabel() }}
                @if ($list->budget !== null) · limite {{ brl($list->budget) }} @endif
            </p>
        </div>
        @if ($list->isActive() && $list->items->isNotEmpty())
            <a href="{{ route('compras.listas.modo', $list) }}" class="botao"><x-icon name="compras" class="size-4" /> Iniciar compras</a>
        @endif
    </div>

    @error('finish') <div class="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</div> @enderror

    <div class="grid gap-5 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-5">
            @if ($list->isActive())
                <form method="POST" action="{{ route('compras.listas.itens.store', $list) }}" class="cartao">
                    @csrf
                    <label for="novo-item" class="rotulo">Adicionar item</label>
                    <div class="flex flex-wrap gap-2">
                        <input id="novo-item" name="name" list="produtos" class="campo min-w-0 flex-1 basis-48" placeholder="Ex.: Leite integral" required maxlength="120" autocomplete="off">
                        <input name="quantity" value="1" inputmode="decimal" class="campo w-20" aria-label="Quantidade">
                        <select name="unit" class="campo w-24" aria-label="Unidade">
                            @foreach (\App\Models\Product::UNITS as $u => $rotulo)<option value="{{ $u }}">{{ $u }}</option>@endforeach
                        </select>
                        <button class="botao">Adicionar</button>
                    </div>
                    <datalist id="produtos">@foreach ($produtos as $p)<option value="{{ $p->name }}">@endforeach</datalist>
                    <p class="mt-2 text-xs text-slate-500">Itens repetidos têm a quantidade somada em vez de duplicar.</p>
                    @error('name') <p class="erro">{{ $message }}</p> @enderror
                </form>
            @endif

            <section class="cartao p-0 sm:p-0">
                @if ($list->items->isEmpty())
                    <p class="p-5 text-sm text-slate-500">A lista está vazia. Adicione itens acima ou use a lista inteligente.</p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($list->items as $item)
                            @php $preco = $item->unit_price ?? $item->product?->last_price; @endphp
                            <li class="flex items-center gap-3 px-4 py-3 sm:px-5">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium {{ $item->checked ? 'text-slate-400 line-through' : 'text-slate-800' }}">{{ $item->name }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ qtd($item->quantity) }} {{ $item->unit }}
                                        @if ($preco !== null) · {{ $item->unit_price !== null ? 'pago' : 'último preço' }} {{ brl($preco) }} @endif
                                        @if ($item->product) · tem {{ qtd($item->product->groupQuantity()) }} em casa @endif
                                    </p>
                                    @if ($item->product_id && isset($precos[$item->product_id]) && $precos[$item->product_id]['stores'] > 1)
                                        @php $p = $precos[$item->product_id]; @endphp
                                        <p class="text-xs font-medium text-marca-700">Mais barato: {{ brl($p['min']) }}/{{ $item->unit }} em {{ $p['min_store'] ?? 'compra sem local' }} ({{ $p['min_date']?->format('d/m') }})</p>
                                    @endif
                                </div>
                                @if ($list->isActive())
                                    <form method="POST" action="{{ route('compras.listas.itens.destroy', [$list, $item]) }}">
                                        @csrf @method('DELETE')
                                        <button class="rounded-lg px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50" aria-label="Remover {{ $item->name }}">Remover</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="space-y-5">
            <section class="cartao">
                <h2 class="font-semibold text-slate-900">Estimativa</h2>
                @if ($estimativa['total'] > 0)
                    <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums">{{ brl($estimativa['total']) }}</p>
                    <p class="mt-1 text-xs text-slate-500">Pelos últimos preços que você pagou.
                        @if ($estimativa['sem_preco']) {{ $estimativa['sem_preco'] }} {{ $estimativa['sem_preco'] === 1 ? 'item ainda não tem' : 'itens ainda não têm' }} preço registrado. @endif
                    </p>
                    @if ($list->budget !== null && $estimativa['total'] > (float) $list->budget)
                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800">A estimativa passa do limite de {{ brl($list->budget) }}.</p>
                    @endif
                @else
                    <p class="mt-2 text-sm text-slate-500">Sem preços registrados para estes itens ainda. O valor aparece depois da primeira compra.</p>
                @endif
            </section>

            @if ($list->isActive() && $sugestoes->isNotEmpty())
                <section class="cartao">
                    <h2 class="font-semibold text-slate-900">Faltando em casa</h2>
                    <ul class="mt-2 space-y-1 text-sm text-slate-600">
                        @foreach ($sugestoes->take(5) as $s)<li>{{ $s['product']->name }} <span class="text-xs text-slate-400">({{ $s['reason'] }})</span></li>@endforeach
                    </ul>
                    <form method="POST" action="{{ route('compras.listas.gerar') }}" class="mt-3">
                        @csrf
                        <input type="hidden" name="list_id" value="{{ $list->id }}">
                        <button class="botao-secundario w-full">Adicionar à lista</button>
                    </form>
                </section>
            @endif

            @if ($list->isActive())
                <form method="POST" action="{{ route('compras.listas.update', $list) }}" class="cartao space-y-3">
                    @csrf @method('PATCH')
                    <x-input name="name" id="lista-nome" label="Nome da lista" :value="$list->name" required maxlength="80" />
                    <x-input name="budget" label="Limite para esta compra (R$)" :value="$list->budget !== null ? number_format((float) $list->budget, 2, ',', '.') : null" inputmode="decimal" placeholder="Opcional" />
                    <button class="botao-secundario w-full">Salvar</button>
                </form>
                <form method="POST" action="{{ route('compras.listas.destroy', $list) }}" onsubmit="return confirm('Excluir esta lista?')">
                    @csrf @method('DELETE')
                    <button class="w-full text-center text-sm font-semibold text-red-600 hover:underline">Excluir lista</button>
                </form>
            @elseif ($list->purchase)
                <a href="{{ route('compras.compras.show', $list->purchase) }}" class="botao-secundario w-full">Ver compra registrada</a>
            @endif
        </aside>
    </div>
</x-layouts.app>
