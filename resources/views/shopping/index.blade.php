<x-layouts.app title="Compras">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Compras</h1>
            <p class="text-sm text-slate-500">
                Gasto no mês: <strong class="text-slate-800">{{ brl($gastoMes) }}</strong>
                @if ($orcamento !== null) de {{ brl($orcamento) }} @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('compras.cupom') }}" class="botao">Lançar cupom</a>
            <a href="{{ route('compras.precos') }}" class="botao-secundario">Comparar preços</a>
            <a href="{{ route('compras.financeiro') }}" class="botao-secundario">Financeiro</a>
            <a href="{{ route('compras.estabelecimentos') }}" class="botao-secundario">Estabelecimentos</a>
        </div>
    </div>

    {{-- Lista inteligente --}}
    <section class="mb-6 rounded-2xl border border-marca-200 bg-marca-50 p-4 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="font-semibold text-marca-900">Lista inteligente</h2>
                @if ($sugestoes->isEmpty())
                    <p class="mt-1 text-sm text-marca-800">Nada faltando agora. Produtos abaixo do estoque mínimo aparecem aqui.</p>
                @else
                    <p class="mt-1 text-sm text-marca-800">
                        {{ $sugestoes->count() }} {{ $sugestoes->count() === 1 ? 'produto precisa' : 'produtos precisam' }} de reposição:
                        {{ $sugestoes->take(4)->map(fn ($s) => $s['product']->name)->join(', ') }}{{ $sugestoes->count() > 4 ? '...' : '' }}
                    </p>
                @endif
            </div>
            @if ($sugestoes->isNotEmpty())
                <form method="POST" action="{{ route('compras.listas.gerar') }}">
                    @csrf
                    <button class="botao"><x-icon name="lista" class="size-4" /> Gerar lista</button>
                </form>
            @endif
        </div>
    </section>

    {{-- Listas ativas --}}
    <section class="mb-6" aria-labelledby="listas">
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 id="listas" class="font-semibold text-slate-900">Listas</h2>
            <div class="flex flex-wrap gap-3">
                @foreach (\App\Models\ShoppingList::KINDS as $tipo => $nomeLista)
                    @if (! $ativas->contains('kind', $tipo))
                        <form method="POST" action="{{ route('compras.listas.store') }}">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $tipo }}">
                            <button class="text-sm font-semibold text-marca-700 hover:underline">+ {{ $tipo === 'sacolao' ? 'Lista do sacolão' : 'Lista do mercado' }}</button>
                        </form>
                    @endif
                @endforeach
            </div>
        </div>
        @if ($ativas->isEmpty())
            <div class="cartao text-sm text-slate-500">Nenhuma lista aberta.</div>
        @else
            <ul class="grid gap-3 md:grid-cols-2">
                @foreach ($ativas as $lista)
                    @php $est = $lista->estimate(); $feitos = $lista->items->where('checked', true)->count(); @endphp
                    <li>
                        <a href="{{ route('compras.listas.show', $lista) }}" class="cartao block transition hover:border-marca-300">
                            <div class="flex items-start justify-between gap-2">
                                <span class="font-semibold text-slate-900">{{ $lista->name }}</span>
                                <x-badge :color="$lista->status === 'em_compra' ? 'amarelo' : 'verde'">{{ $lista->statusLabel() }}</x-badge>
                            </div>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ $lista->items_count }} {{ $lista->items_count === 1 ? 'item' : 'itens' }}
                                @if ($lista->status === 'em_compra') · {{ $feitos }} no carrinho @endif
                            </p>
                            @if ($est['total'] > 0)
                                <p class="mt-2 text-sm text-slate-700">Estimativa: <strong>{{ brl($est['total']) }}</strong>
                                    @if ($est['sem_preco'])<span class="text-xs text-slate-500">({{ $est['sem_preco'] }} sem preço registrado)</span>@endif
                                </p>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Histórico --}}
    <section aria-labelledby="historico">
        <h2 id="historico" class="mb-3 font-semibold text-slate-900">Últimas compras</h2>
        @if ($compras->isEmpty())
            <div class="cartao text-sm text-slate-500">As compras finalizadas no modo compras aparecem aqui, com o total e o estabelecimento.</div>
        @else
            <ul class="cartao divide-y divide-slate-100 p-0 sm:p-0">
                @foreach ($compras as $compra)
                    <li>
                        <a href="{{ route('compras.compras.show', $compra) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-slate-50 sm:px-5">
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-slate-800">{{ $compra->store?->name ?? 'Sem estabelecimento' }}</span>
                                <span class="block text-xs text-slate-500">{{ $compra->purchased_at->format('d/m/Y') }} · {{ $compra->items_count }} {{ $compra->items_count === 1 ? 'item' : 'itens' }}</span>
                            </span>
                            <span class="font-semibold text-slate-900 tabular-nums">{{ brl($compra->total) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
