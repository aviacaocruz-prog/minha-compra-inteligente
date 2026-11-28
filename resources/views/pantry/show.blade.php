<x-layouts.app :title="$product->name">
    <a href="{{ route('despensa', ['local' => $product->location]) }}" class="text-sm font-medium text-marca-700 hover:underline">← {{ $product->locationLabel() }}</a>

    <div class="mt-3 grid gap-5 lg:grid-cols-[1fr_22rem]">
        <div class="space-y-5">
            <section class="cartao flex gap-4">
                @if ($product->photoUrl())
                    <img src="{{ $product->photoUrl() }}" alt="" class="size-24 shrink-0 rounded-2xl object-cover">
                @else
                    <span class="flex size-24 shrink-0 items-center justify-center rounded-2xl bg-marca-50 text-3xl font-bold text-marca-700">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>
                @endif
                <div class="min-w-0">
                    <h1 class="text-xl font-bold text-slate-900">{{ $product->name }}</h1>
                    <p class="text-sm text-slate-500">{{ collect([$product->brand, $product->packageLabel(), $product->locationLabel()])->filter()->join(' · ') }}</p>
                    <div class="mt-2 flex flex-wrap gap-1"><x-product-badges :product="$product" /></div>
                    <dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-4">
                        <div><dt class="text-slate-500">Em casa</dt><dd class="font-semibold text-slate-900">{{ qtd($product->quantity) }} {{ $product->unit }}</dd></div>
                        <div><dt class="text-slate-500">Mínimo</dt><dd class="font-semibold text-slate-900">{{ qtd($product->min_quantity) }} {{ $product->unit }}</dd></div>
                        <div><dt class="text-slate-500">Validade</dt><dd class="font-semibold text-slate-900">{{ $product->expires_at?->format('d/m/Y') ?? '—' }}</dd></div>
                        <div><dt class="text-slate-500">Último preço</dt><dd class="font-semibold text-slate-900">{{ brl($product->last_price) }}</dd></div>
                    </dl>
                    @if ($product->lastStore)<p class="mt-1 text-xs text-slate-500">Pago em {{ $product->lastStore->name }}</p>@endif
                    @if ($product->barcode)<p class="mt-1 font-mono text-xs text-slate-500">{{ $product->barcode }}</p>@endif
                </div>
            </section>

            <section class="cartao">
                <h2 class="font-semibold text-slate-900">Histórico de preços</h2>
                @if ($stats['count'] > 0)
                    <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                        <div class="rounded-xl bg-marca-50 p-3"><dt class="text-xs text-marca-800">Menor preço</dt><dd class="font-bold text-slate-900">{{ brl($stats['min']) }}</dd><dd class="truncate text-xs text-slate-500">{{ $stats['min_store'] ?? '—' }}</dd></div>
                        <div class="rounded-xl bg-slate-50 p-3"><dt class="text-xs text-slate-500">Preço médio</dt><dd class="font-bold text-slate-900">{{ brl($stats['avg']) }}</dd><dd class="text-xs text-slate-500">{{ $stats['count'] }} {{ $stats['count'] === 1 ? 'compra' : 'compras' }}</dd></div>
                        <div class="rounded-xl bg-slate-50 p-3"><dt class="text-xs text-slate-500">Último pago</dt><dd class="font-bold text-slate-900">{{ brl($stats['last']) }}</dd><dd class="text-xs text-slate-500">{{ $stats['last_date']->format('d/m/Y') }}</dd></div>
                        <div class="rounded-xl bg-slate-50 p-3"><dt class="text-xs text-slate-500">Variação</dt>
                            <dd class="font-bold {{ ($stats['variation'] ?? 0) > 0 ? 'text-red-600' : (($stats['variation'] ?? 0) < 0 ? 'text-marca-700' : 'text-slate-900') }}">
                                {{ $stats['variation'] === null ? '—' : (($stats['variation'] > 0 ? '+' : '').number_format($stats['variation'], 1, ',', '.').'%') }}
                            </dd><dd class="text-xs text-slate-500">frente à compra anterior</dd></div>
                    </dl>
                    @if ($stats['per_measure'])
                        <p class="mt-3 text-sm text-slate-600">Último preço equivale a <strong>{{ brl($stats['per_measure']['value']) }} por {{ $stats['per_measure']['label'] }}</strong>.</p>
                    @endif
                    @if ($grafico->count() > 1)
                        <x-price-chart :itens="$grafico" />
                    @endif
                    @if ($stats['stores']->count() > 1)
                        <h3 class="mt-4 text-sm font-semibold text-slate-700">Por estabelecimento (último preço)</h3>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach ($stats['stores'] as $i => $loja)
                                <li class="flex justify-between gap-3"><span class="truncate">{{ $loja['store'] }} @if ($i === 0)<x-badge color="verde">mais barato</x-badge>@endif</span><span class="tabular-nums">{{ brl($loja['last']) }} <span class="text-xs text-slate-400">{{ $loja['date']->format('d/m') }}</span></span></li>
                            @endforeach
                        </ul>
                    @endif
                @endif
                @if ($precos->isEmpty())
                    <p class="mt-2 text-sm text-slate-500">Os preços aparecem aqui conforme você finaliza compras com este produto.</p>
                @else
                    <ul class="mt-3 divide-y divide-slate-100 text-sm">
                        @foreach ($precos as $preco)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span>
                                    <span class="font-medium text-slate-800">{{ $preco->purchase->store?->name ?? 'Sem estabelecimento' }}</span>
                                    <span class="block text-xs text-slate-500">{{ $preco->purchase->purchased_at->format('d/m/Y') }} · {{ qtd($preco->quantity) }} {{ $preco->unit }}</span>
                                </span>
                                <span class="font-semibold text-slate-900 tabular-nums">{{ brl($preco->unit_price) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="cartao">
                <h2 class="font-semibold text-slate-900">Movimentações</h2>
                @if ($movements->isEmpty())
                    <p class="mt-2 text-sm text-slate-500">Nenhuma movimentação ainda.</p>
                @else
                    <ul class="mt-3 divide-y divide-slate-100 text-sm">
                        @foreach ($movements as $m)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0">
                                    <span class="font-medium text-slate-800">{{ \App\Models\StockMovement::TYPES[$m->type] ?? $m->type }}</span>
                                    <span class="block truncate text-xs text-slate-500">{{ $m->created_at->format('d/m H:i') }}{{ $m->user ? ' · '.$m->user->firstName() : '' }}{{ $m->note ? ' · '.$m->note : '' }}</span>
                                </span>
                                <span class="shrink-0 text-right tabular-nums">
                                    <span class="font-semibold {{ (float) $m->quantity < 0 ? 'text-red-600' : 'text-marca-700' }}">{{ (float) $m->quantity > 0 ? '+' : '' }}{{ qtd($m->quantity) }}</span>
                                    <span class="block text-xs text-slate-500">fica {{ qtd($m->quantity_after) }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="space-y-5">
            <section class="cartao">
                <h2 class="font-semibold text-slate-900">Registrar</h2>
                <form method="POST" action="{{ route('despensa.produtos.mover', $product) }}" class="mt-3 space-y-3">
                    @csrf
                    <div>
                        <label for="quantidade" class="rotulo">Quantidade ({{ $product->unit }})</label>
                        <input id="quantidade" name="quantidade" value="1" inputmode="decimal" class="campo">
                        @error('quantidade') <p class="erro">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <button name="tipo" value="consumo" class="botao-secundario">Usei</button>
                        <button name="tipo" value="reposicao" class="botao">Repus</button>
                    </div>
                </form>
            </section>

            @if ($listaAberta)
                <form method="POST" action="{{ route('compras.listas.itens.store', $listaAberta) }}" class="cartao space-y-3">
                    @csrf
                    <input type="hidden" name="name" value="{{ $product->name }}">
                    <input type="hidden" name="quantity" value="{{ qtd(max($product->missingQuantity(), 1)) }}">
                    <input type="hidden" name="unit" value="{{ $product->unit }}">
                    <p class="text-sm text-slate-600">Lista aberta: <strong>{{ $listaAberta->name }}</strong></p>
                    <button class="botao-secundario w-full"><x-icon name="lista" class="size-4" /> Adicionar à lista</button>
                </form>
            @endif

            <div class="flex gap-2">
                <a href="{{ route('despensa.produtos.edit', $product) }}" class="botao-secundario flex-1">Editar</a>
                <form method="POST" action="{{ route('despensa.produtos.destroy', $product) }}" class="flex-1" onsubmit="return confirm('Excluir {{ e($product->name) }} da despensa?')">
                    @csrf @method('DELETE')
                    <button class="botao-perigo w-full">Excluir</button>
                </form>
            </div>
        </aside>
    </div>
</x-layouts.app>
