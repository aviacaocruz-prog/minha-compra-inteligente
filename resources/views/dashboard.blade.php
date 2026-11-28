@php
    $mes = now()->locale('pt_BR')->translatedFormat('F \d\e Y');
    $membros = $family->members()->count();
    $disponivel = $budget !== null ? (float) $budget - (float) $spentThisMonth : null;
    $percentual = $budget !== null && (float) $budget > 0 ? min(100, round($spentThisMonth / (float) $budget * 100)) : null;
@endphp
<x-layouts.app title="Início">
    <div class="mb-6">
        <p class="text-sm text-slate-500">{{ ucfirst($mes) }}</p>
        <h1 class="text-2xl font-bold text-slate-900">Olá, {{ auth()->user()->firstName() }}</h1>
    </div>

    {{-- Resumo financeiro do mês --}}
    <section aria-label="Resumo do mês" class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-2xl bg-marca-600 p-5 text-white shadow-sm">
            <div class="flex items-center gap-2 text-sm text-marca-100"><x-icon name="carteira" class="size-4" /> Gastos do mês</div>
            <p class="mt-2 text-3xl font-bold tabular-nums">{{ brl($spentThisMonth) }}</p>
            <p class="mt-1 text-xs text-marca-100">
                @if ($purchasesThisMonth === 0) Nenhuma compra registrada ainda.
                @else {{ $purchasesThisMonth }} {{ $purchasesThisMonth === 1 ? 'compra' : 'compras' }} no mês @endif
            </p>
            @if ($percentual !== null)
                <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-marca-800/40" role="progressbar" aria-valuenow="{{ $percentual }}" aria-valuemin="0" aria-valuemax="100" aria-label="Orçamento usado">
                    <div class="h-full rounded-full {{ $percentual >= 100 ? 'bg-red-300' : 'bg-white' }}" style="width: {{ $percentual }}%"></div>
                </div>
            @endif
        </div>
        <div class="cartao">
            <div class="flex items-center gap-2 text-sm text-slate-500"><x-icon name="cofre" class="size-4" /> Orçamento disponível</div>
            @if ($disponivel !== null)
                <p class="mt-2 text-2xl font-bold tabular-nums {{ $disponivel < 0 ? 'text-red-600' : 'text-slate-900' }}">{{ brl($disponivel) }}</p>
                <p class="mt-1 text-xs text-slate-500">de {{ brl($budget) }} no mês</p>
            @else
                <p class="mt-2 text-2xl font-bold text-slate-300">—</p>
                <a href="{{ route('perfil') }}#familia" class="mt-1 inline-block text-xs font-semibold text-marca-700 hover:underline">Definir orçamento mensal</a>
            @endif
        </div>
        <div class="cartao">
            <div class="flex items-center gap-2 text-sm text-slate-500"><x-icon name="economia" class="size-4" /> Economia</div>
            @if ($saved['itens'] > 0)
                <p class="mt-2 text-2xl font-bold tabular-nums {{ $saved['valor'] < 0 ? 'text-red-600' : 'text-marca-700' }}">{{ brl($saved['valor']) }}</p>
                <p class="mt-1 text-xs text-slate-500">Comparando {{ $saved['itens'] }} {{ $saved['itens'] === 1 ? 'item' : 'itens' }} com o preço da compra anterior.</p>
            @else
                <p class="mt-2 text-2xl font-bold text-slate-300">—</p>
                <p class="mt-1 text-xs text-slate-500">Aparece quando você comprar de novo algo que já tem preço registrado.</p>
            @endif
        </div>
    </section>

    {{-- Primeiros passos (some quando tudo estiver feito) --}}
    @if ($membros <= 1 || $budget === null || $productCount === 0)
    <section class="cartao mt-6" aria-labelledby="primeiros-passos">
        <h2 id="primeiros-passos" class="font-semibold text-slate-900">Primeiros passos</h2>
        <ul class="mt-3 space-y-2.5 text-sm">
            <li class="flex items-center gap-2.5 text-slate-500">
                <x-icon name="check" class="size-5 rounded-full bg-marca-100 p-0.5 text-marca-700" />
                <span class="line-through">Criar sua família</span>
            </li>
            <li class="flex items-center gap-2.5">
                @if ($membros > 1)
                    <x-icon name="check" class="size-5 rounded-full bg-marca-100 p-0.5 text-marca-700" />
                    <span class="text-slate-500 line-through">Convidar quem mora com você</span>
                @else
                    <span class="size-5 rounded-full border-2 border-slate-300"></span>
                    <a href="{{ route('perfil') }}#convite" class="font-medium text-marca-700 hover:underline">Convidar quem mora com você</a>
                @endif
            </li>
            <li class="flex items-center gap-2.5">
                @if ($budget !== null)
                    <x-icon name="check" class="size-5 rounded-full bg-marca-100 p-0.5 text-marca-700" />
                    <span class="text-slate-500 line-through">Definir o orçamento mensal</span>
                @else
                    <span class="size-5 rounded-full border-2 border-slate-300"></span>
                    <a href="{{ route('perfil') }}#familia" class="font-medium text-marca-700 hover:underline">Definir o orçamento mensal</a>
                @endif
            </li>
            <li class="flex items-center gap-2.5">
                @if ($productCount > 0)
                    <x-icon name="check" class="size-5 rounded-full bg-marca-100 p-0.5 text-marca-700" />
                    <span class="text-slate-500 line-through">Cadastrar os produtos da despensa</span>
                @else
                    <span class="size-5 rounded-full border-2 border-slate-300"></span>
                    <a href="{{ route('despensa.produtos.create') }}" class="font-medium text-marca-700 hover:underline">Cadastrar os produtos da despensa</a>
                @endif
            </li>
        </ul>
    </section>
    @endif

    {{-- Painéis que se preenchem com o uso --}}
    <section class="mt-6 grid gap-3 md:grid-cols-2" aria-label="Acompanhamento">
        <div class="cartao">
            @if ($lowStock->isEmpty())
                <x-empty icon="alerta" title="Produtos acabando" text="Aparecem aqui quando ficarem abaixo do estoque mínimo." />
            @else
                <div class="flex items-center justify-between gap-2">
                    <h2 class="flex items-center gap-2 font-semibold text-slate-900"><x-icon name="alerta" class="size-5 text-amber-600" /> Acabando ({{ $lowStockCount }})</h2>
                    <form method="POST" action="{{ route('compras.listas.gerar') }}">
                        @csrf
                        <button class="text-sm font-semibold text-marca-700 hover:underline">Gerar lista</button>
                    </form>
                </div>
                <ul class="mt-2 divide-y divide-slate-100 text-sm">
                    @foreach ($lowStock as $p)
                        <li><a href="{{ route('despensa.produtos.show', $p) }}" class="flex justify-between gap-2 py-2 hover:text-marca-700">
                            <span class="truncate">{{ $p->name }}</span>
                            <span class="shrink-0 text-slate-500 tabular-nums">{{ qtd($p->quantity) }} / {{ qtd($p->min_quantity) }} {{ $p->unit }}</span>
                        </a></li>
                    @endforeach
                </ul>
            @endif
        </div>
        <div class="cartao">
            @if ($expiring->isEmpty())
                <x-empty icon="calendario" title="Alertas de vencimento" text="Avisamos dos produtos que vencem nos próximos {{ \App\Models\Product::EXPIRY_WARNING_DAYS }} dias." />
            @else
                <h2 class="flex items-center gap-2 font-semibold text-slate-900"><x-icon name="calendario" class="size-5 text-amber-600" /> Vencendo ({{ $expiringCount }})</h2>
                <ul class="mt-2 divide-y divide-slate-100 text-sm">
                    @foreach ($expiring as $p)
                        <li><a href="{{ route('despensa.produtos.show', $p) }}" class="flex justify-between gap-2 py-2 hover:text-marca-700">
                            <span class="truncate">{{ $p->name }}</span>
                            <span class="shrink-0 {{ $p->daysToExpire() < 0 ? 'text-red-600' : 'text-amber-700' }}">{{ $p->expiryLabel() }}</span>
                        </a></li>
                    @endforeach
                </ul>
            @endif
        </div>
        <div class="cartao">
            @if ($lists->isEmpty())
                <x-empty icon="lista" title="Próximas compras" text="Suas listas de compras abertas ficam aqui." />
            @else
                <h2 class="flex items-center gap-2 font-semibold text-slate-900"><x-icon name="lista" class="size-5 text-marca-600" /> Próximas compras</h2>
                <ul class="mt-2 divide-y divide-slate-100 text-sm">
                    @foreach ($lists as $l)
                        <li><a href="{{ route('compras.listas.show', $l) }}" class="flex justify-between gap-2 py-2 hover:text-marca-700">
                            <span class="truncate">{{ $l->name }}</span>
                            <span class="shrink-0 text-slate-500">{{ $l->items_count }} {{ $l->items_count === 1 ? 'item' : 'itens' }}</span>
                        </a></li>
                    @endforeach
                </ul>
            @endif
        </div>
        <div class="cartao">
            @if ($goodOffers->isEmpty())
                <x-empty icon="ofertas" title="Ofertas" :text="$offerCount ? $offerCount.' em vigor, nenhuma abaixo do que você costuma pagar.' : 'Importe encartes ou cadastre promoções e o app compara com o que você já pagou.'">
                    <a href="{{ route($offerCount ? 'ofertas' : 'ofertas.nova') }}" class="mt-2 inline-block text-sm font-semibold text-marca-700 hover:underline">{{ $offerCount ? 'Ver ofertas' : 'Adicionar ofertas' }}</a>
                </x-empty>
            @else
                <h2 class="flex items-center gap-2 font-semibold text-slate-900"><x-icon name="ofertas" class="size-5 text-marca-600" /> Ofertas que valem a pena</h2>
                <ul class="mt-2 divide-y divide-slate-100 text-sm">
                    @foreach ($goodOffers as $o)
                        <li class="flex justify-between gap-2 py-2">
                            <span class="min-w-0"><span class="block truncate">{{ $o->name }}</span><span class="block truncate text-xs text-slate-500">{{ $o->store?->name }}</span></span>
                            <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ brl($o->price) }}</span>@if ($offerVerdicts[$o->id]['pct'])<span class="block text-xs text-marca-700">{{ number_format($offerVerdicts[$o->id]['pct'], 0, ',', '.') }}% abaixo</span>@endif</span>
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('ofertas', ['filtro' => 'vantajosas']) }}" class="mt-2 inline-block text-sm font-semibold text-marca-700 hover:underline">Ver {{ $goodOfferCount }} {{ $goodOfferCount === 1 ? 'oferta' : 'ofertas' }}</a>
            @endif
        </div>
    </section>
</x-layouts.app>
