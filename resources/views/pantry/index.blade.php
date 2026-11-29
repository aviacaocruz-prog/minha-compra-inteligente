@php
    $abas = ['' => 'Todos'] + \App\Models\Product::LOCATIONS;
@endphp
<x-layouts.app title="Despensa">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Despensa</h1>
            <p class="text-sm text-slate-500">{{ $totalProdutos }} {{ $totalProdutos === 1 ? 'produto' : 'produtos' }} em casa</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('despensa.alimentacao') }}" class="botao-secundario">
                <x-icon name="receita" class="size-4" /> Receitas e congelados
            </a>
            <a href="{{ route('despensa.produtos.create', $local ? ['local' => $local] : []) }}" class="botao">
                <x-icon name="mais" class="size-4" /> Produto
            </a>
        </div>
    </div>

    {{-- Locais --}}
    <nav class="-mx-4 mb-4 overflow-x-auto px-4" aria-label="Locais">
        <ul class="flex gap-2">
            @foreach ($abas as $chave => $rotulo)
                @php $ativo = (string) $local === (string) $chave; @endphp
                <li>
                    <a href="{{ route('despensa', array_filter(['local' => $chave, 'filtro' => $filtro, 'q' => $busca])) }}"
                       @if ($ativo) aria-current="page" @endif
                       class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium whitespace-nowrap ring-1 {{ $ativo ? 'bg-marca-600 text-white ring-marca-600' : 'bg-white text-slate-700 ring-slate-200 hover:bg-slate-50' }}">
                        {{ $rotulo }}
                        <span class="text-xs {{ $ativo ? 'text-marca-100' : 'text-slate-400' }}">{{ $chave === '' ? $totalProdutos : ($contagem[$chave] ?? 0) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="mb-5 flex flex-wrap items-center gap-2">
        <form method="GET" action="{{ route('despensa') }}" class="flex min-w-0 flex-1 basis-64 gap-2" role="search">
            @if ($local)<input type="hidden" name="local" value="{{ $local }}">@endif
            <label for="q" class="sr-only">Buscar produto</label>
            <input id="q" name="q" value="{{ $busca }}" class="campo py-2" placeholder="Buscar produto">
            <button class="botao-secundario py-2">Buscar</button>
            <x-scan-button target="#q" :submit="true" label="" class="py-2" aria-label="Buscar pelo código de barras" />
        </form>
        <a href="{{ route('despensa', array_filter(['local' => $local, 'filtro' => $filtro === 'acabando' ? null : 'acabando'])) }}"
           class="rounded-full px-3 py-1.5 text-sm font-medium ring-1 {{ $filtro === 'acabando' ? 'bg-amber-100 text-amber-900 ring-amber-300' : 'bg-white text-slate-700 ring-slate-200' }}">
            Acabando ({{ $acabando }})
        </a>
        <a href="{{ route('despensa', array_filter(['local' => $local, 'filtro' => $filtro === 'vencendo' ? null : 'vencendo'])) }}"
           class="rounded-full px-3 py-1.5 text-sm font-medium ring-1 {{ $filtro === 'vencendo' ? 'bg-amber-100 text-amber-900 ring-amber-300' : 'bg-white text-slate-700 ring-slate-200' }}">
            Vencendo ({{ $vencendo }})
        </a>
    </div>

    @if ($products->isEmpty())
        <div class="cartao flex flex-col items-center px-6 py-12 text-center">
            <span class="flex size-14 items-center justify-center rounded-2xl bg-marca-50 text-marca-600"><x-icon name="despensa" class="size-7" /></span>
            @if (preg_match('/^\d{6,14}$/', $busca))
                <h2 class="mt-4 text-lg font-semibold text-slate-900">Nenhum produto com o código {{ $busca }}</h2>
                <a href="{{ route('despensa.produtos.create', ['codigo' => $busca]) }}" class="botao mt-4"><x-icon name="mais" class="size-4" /> Cadastrar com este código</a>
            @elseif ($totalProdutos === 0)
                <h2 class="mt-4 text-lg font-semibold text-slate-900">Sua despensa está vazia</h2>
                <p class="mt-1 max-w-sm text-sm text-slate-500">Cadastre o que você tem em casa, com estoque mínimo e validade, para receber alertas e gerar listas automaticamente.</p>
                <a href="{{ route('despensa.produtos.create') }}" class="botao mt-5"><x-icon name="mais" class="size-4" /> Cadastrar primeiro produto</a>
            @else
                <h2 class="mt-4 text-lg font-semibold text-slate-900">Nenhum produto encontrado</h2>
                <a href="{{ route('despensa') }}" class="mt-3 text-sm font-semibold text-marca-700 hover:underline">Ver todos</a>
            @endif
        </div>
    @else
        @php
            // Agrupa por categoria, exceto no filtro "Vencendo" (que segue a ordem de validade).
            $grupos = $filtro === 'vencendo' ? collect(['' => $products]) : $products->groupBy(fn ($p) => $p->category ?? 'Outros');
        @endphp
        <div class="space-y-6">
        @foreach ($grupos as $categoria => $doGrupo)
        <section aria-label="{{ $categoria ?: 'Produtos' }}">
            @if ($categoria !== '' && $grupos->count() > 1)
                <h2 class="mb-2 flex items-baseline gap-2 px-1 text-sm font-semibold uppercase tracking-wide text-slate-500">
                    {{ $categoria }} <span class="text-xs font-normal normal-case tracking-normal text-slate-400">{{ $doGrupo->count() }} {{ $doGrupo->count() === 1 ? 'produto' : 'produtos' }}@if ($doGrupo->count() > 1 && $doGrupo->pluck('unit')->unique()->count() === 1) · {{ qtd($doGrupo->sum(fn ($p) => (float) $p->quantity)) }} {{ $doGrupo->first()->unit }} em casa @endif</span>
                </h2>
            @endif
        <ul class="grid gap-3 md:grid-cols-2">
            @foreach ($doGrupo as $p)
                <li class="cartao flex items-center gap-3 p-3 sm:p-4">
                    <a href="{{ route('despensa.produtos.show', $p) }}" class="flex min-w-0 flex-1 items-center gap-3">
                        @if ($p->photoUrl())
                            <img src="{{ $p->photoUrl() }}" alt="" class="size-14 shrink-0 rounded-xl object-cover" loading="lazy">
                        @else
                            <span class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-marca-50 text-lg font-bold text-marca-700">{{ mb_strtoupper(mb_substr($p->name, 0, 1)) }}</span>
                        @endif
                        <span class="min-w-0">
                            <span class="block truncate font-semibold text-slate-900">{{ $p->name }}</span>
                            <span class="block truncate text-xs text-slate-500">
                                {{ collect([$p->brand, $p->packageLabel(), $local ? null : $p->locationLabel(), $p->buy_at !== 'mercado' ? (\App\Models\Product::BUY_AT[$p->buy_at] ?? null) : null])->filter()->join(' · ') ?: $p->locationLabel() }}
                            </span>
                            <span class="mt-1 flex flex-wrap gap-1"><x-product-badges :product="$p" /></span>
                        </span>
                    </a>
                    <div class="flex shrink-0 items-center gap-1">
                        <form method="POST" action="{{ route('despensa.produtos.mover', $p) }}">
                            @csrf
                            <input type="hidden" name="tipo" value="consumo">
                            <button class="flex size-9 items-center justify-center rounded-full bg-slate-100 text-lg font-semibold text-slate-700 hover:bg-slate-200 disabled:opacity-40" aria-label="Usei 1 de {{ $p->name }}" @disabled((float) $p->quantity <= 0)>−</button>
                        </form>
                        <span class="min-w-12 text-center">
                            <span class="block text-base font-bold text-slate-900 tabular-nums">{{ qtd($p->quantity) }}</span>
                            <span class="block text-[11px] text-slate-500">{{ $p->unit }}</span>
                        </span>
                        <form method="POST" action="{{ route('despensa.produtos.mover', $p) }}">
                            @csrf
                            <input type="hidden" name="tipo" value="reposicao">
                            <button class="flex size-9 items-center justify-center rounded-full bg-marca-100 text-lg font-semibold text-marca-800 hover:bg-marca-200" aria-label="Repus 1 de {{ $p->name }}">+</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
        </section>
        @endforeach
        </div>
    @endif
</x-layouts.app>
