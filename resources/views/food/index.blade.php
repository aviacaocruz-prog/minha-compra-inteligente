<x-layouts.app title="Alimentação">
    <a href="{{ route('despensa') }}" class="text-sm font-medium text-marca-700 hover:underline">← Despensa</a>
    <h1 class="mt-2 text-2xl font-bold text-slate-900">Alimentação</h1>
    <p class="mt-1 mb-5 text-sm text-slate-600">Receitas com o que você já tem e controle do que está no freezer.</p>

    <div class="grid gap-5 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-5">
            <section class="cartao">
                <div class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-marca-50 text-marca-600"><x-icon name="receita" class="size-6" /></span>
                    <div>
                        <h2 class="font-semibold text-slate-900">O que cozinhar hoje?</h2>
                        <p class="text-sm text-slate-600">Sugestões que aproveitam primeiro o que vence antes.</p>
                    </div>
                </div>
                @if ($iaAtiva)
                    <form method="POST" action="{{ route('despensa.alimentacao.sugerir') }}" class="mt-4 flex flex-wrap gap-2" data-enviando="Pensando nas receitas…">
                        @csrf
                        <label for="pedido" class="sr-only">Pedido</label>
                        <input id="pedido" name="pedido" value="{{ old('pedido') }}" maxlength="200" class="campo min-w-0 flex-1 basis-56" placeholder="Ex.: jantar rápido, sem forno, para 4 pessoas">
                        <button class="botao">Sugerir receitas</button>
                    </form>
                @else
                    <p class="mt-3 rounded-xl bg-slate-50 px-3 py-2.5 text-sm text-slate-600">As sugestões usam inteligência artificial, que ainda não foi ativada neste app. Você pode guardar suas próprias receitas abaixo.</p>
                @endif
                @error('pedido') <p class="erro">{{ $message }}</p> @enderror
            </section>

            @if ($sugestoes)
                <section id="sugestoes" class="space-y-3">
                    <h2 class="font-semibold text-slate-900">Sugestões</h2>
                    @foreach ($sugestoes as $i => $r)
                        <article class="cartao">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <h3 class="font-semibold text-slate-900">{{ $r['title'] }}</h3>
                                    <p class="text-xs text-slate-500">{{ collect([$r['minutes'] ? $r['minutes'].' min' : null, $r['servings'] ? $r['servings'].' porções' : null])->filter()->join(' · ') }}</p>
                                </div>
                                <form method="POST" action="{{ route('despensa.receitas.store') }}">@csrf<input type="hidden" name="sugestao" value="{{ $i }}"><button class="botao-secundario py-1.5 text-sm">Salvar receita</button></form>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @foreach ($r['uses'] as $ing)<x-badge color="verde">{{ $ing }}</x-badge>@endforeach
                                @foreach ($r['missing'] as $ing)<x-badge color="amarelo">Falta: {{ $ing }}</x-badge>@endforeach
                            </div>
                            <details class="mt-3 text-sm text-slate-700">
                                <summary class="cursor-pointer font-medium text-marca-700">Modo de preparo</summary>
                                <ol class="mt-2 list-decimal space-y-1 pl-5">@foreach ($r['steps'] as $passo)<li>{{ $passo }}</li>@endforeach</ol>
                            </details>
                        </article>
                    @endforeach
                    <p class="text-xs text-slate-500">Sugestões geradas por inteligência artificial. Confira ingredientes e alergias antes de preparar.</p>
                </section>
            @endif

            <section class="cartao">
                <h2 class="font-semibold text-slate-900">Receitas da família</h2>
                @if ($receitas->isEmpty())
                    <p class="mt-1 text-sm text-slate-500">Nenhuma receita guardada ainda.</p>
                @else
                    <ul class="mt-2 divide-y divide-slate-100">
                        @foreach ($receitas as $r)
                            <li><a href="{{ route('despensa.receitas.show', $r) }}" class="flex items-center justify-between gap-3 py-2.5 hover:text-marca-700">
                                <span class="font-medium">{{ $r->title }}</span>
                                <span class="shrink-0 text-xs text-slate-500">{{ count($r->ingredients) }} ingredientes{{ $r->minutes ? ' · '.$r->minutes.' min' : '' }}</span>
                            </a></li>
                        @endforeach
                    </ul>
                @endif
                <details class="mt-3" @if ($errors->hasAny(['title', 'ingredients', 'steps'])) open @endif>
                    <summary class="cursor-pointer text-sm font-semibold text-marca-700">+ Guardar uma receita</summary>
                    <form method="POST" action="{{ route('despensa.receitas.store') }}" class="mt-3 space-y-3">
                        @csrf
                        <x-input name="title" label="Nome" maxlength="120" required />
                        <div class="grid grid-cols-2 gap-3">
                            <x-input name="minutes" label="Tempo (min)" type="number" min="1" />
                            <x-input name="servings" label="Porções" type="number" min="1" />
                        </div>
                        <div>
                            <label for="ingredients" class="rotulo">Ingredientes (um por linha)</label>
                            <textarea id="ingredients" name="ingredients" rows="4" class="campo" required>{{ old('ingredients') }}</textarea>
                            @error('ingredients') <p class="erro">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="steps" class="rotulo">Modo de preparo (um passo por linha)</label>
                            <textarea id="steps" name="steps" rows="5" class="campo" required>{{ old('steps') }}</textarea>
                            @error('steps') <p class="erro">{{ $message }}</p> @enderror
                        </div>
                        <button class="botao">Salvar receita</button>
                    </form>
                </details>
            </section>
        </div>

        <aside class="space-y-5">
            <section class="cartao">
                <h2 class="flex items-center gap-2 font-semibold text-slate-900"><x-icon name="floco" class="size-5 text-sky-600" /> Congelados</h2>
                @if ($congelados->isEmpty())
                    <p class="mt-1 text-sm text-slate-500">Nada no freezer. Cadastre produtos com o local "Freezer" e a data em que congelou.</p>
                @else
                    <ul class="mt-2 divide-y divide-slate-100">
                        @foreach ($congelados as $p)
                            @php $antigo = ($p->daysFrozen() ?? 0) >= \App\Models\Product::FREEZER_WARNING_DAYS; @endphp
                            <li><a href="{{ route('despensa.produtos.show', $p) }}" class="block py-2.5 hover:text-marca-700">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="font-medium">{{ $p->name }}</span>
                                    <span class="shrink-0 text-sm text-slate-600 tabular-nums">{{ qtd($p->quantity) }} {{ $p->unit }}</span>
                                </span>
                                <span class="mt-0.5 flex flex-wrap gap-1.5 text-xs">
                                    @if ($p->frozenLabel())<x-badge :color="$antigo ? 'amarelo' : 'slate'">{{ $p->frozenLabel() }}</x-badge>@else<span class="text-slate-400">Sem data de congelamento</span>@endif
                                    @if ($p->expiryLabel())<x-badge :color="($p->daysToExpire() ?? 99) <= 7 ? 'vermelho' : 'slate'">{{ $p->expiryLabel() }}</x-badge>@endif
                                </span>
                            </a></li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-slate-500">Em amarelo: há mais de 3 meses no freezer, vale usar logo.</p>
                @endif
            </section>

            @if ($vencendo->isNotEmpty())
                <section class="cartao">
                    <h2 class="flex items-center gap-2 font-semibold text-slate-900"><x-icon name="alerta" class="size-5 text-amber-600" /> Use primeiro</h2>
                    <ul class="mt-2 space-y-1.5 text-sm">
                        @foreach ($vencendo as $p)
                            <li class="flex justify-between gap-2"><a href="{{ route('despensa.produtos.show', $p) }}" class="hover:underline">{{ $p->name }}</a><span class="shrink-0 text-xs text-slate-500">{{ $p->expiryLabel() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.app>
