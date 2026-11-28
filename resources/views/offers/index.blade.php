@php
    $estilos = [
        'menor' => ['verde', 'Menor preço'],
        'abaixo' => ['verde', 'Vale a pena'],
        'na_media' => ['slate', 'Preço normal'],
        'acima' => ['vermelho', 'Não compensa'],
        'sem_historico' => ['slate', 'Sem histórico'],
        'sem_produto' => ['slate', 'Sem comparação'],
    ];
@endphp
<x-layouts.app title="Ofertas">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Ofertas</h1>
            <p class="mt-1 text-sm text-slate-600">Preços anunciados pelas lojas, comparados com o que sua família já pagou.</p>
        </div>
        <a href="{{ route('ofertas.nova') }}" class="botao"><x-icon name="mais" class="size-4" /> Adicionar ofertas</a>
    </div>

    @if ($vantajosas > 0)
        <a href="{{ route('ofertas', ['filtro' => 'vantajosas']) }}" class="mb-4 flex items-center gap-3 rounded-2xl bg-marca-600 px-4 py-3 text-white hover:bg-marca-700">
            <x-icon name="economia" class="size-6 shrink-0" />
            <span class="text-sm"><strong class="font-semibold">{{ $vantajosas }} {{ $vantajosas === 1 ? 'promoção vantajosa' : 'promoções vantajosas' }}</strong> pelo seu histórico de preços</span>
        </a>
    @endif

    <nav class="mb-4 flex gap-2 overflow-x-auto" aria-label="Filtrar ofertas">
        @foreach (\App\Http\Controllers\OfferController::FILTROS as $chave => $rotulo)
            <a href="{{ route('ofertas', $chave === 'todas' ? [] : ['filtro' => $chave]) }}" @if ($filtro === $chave) aria-current="page" @endif
               class="shrink-0 rounded-full px-3.5 py-1.5 text-sm font-medium {{ $filtro === $chave ? 'bg-marca-600 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' }}">{{ $rotulo }}</a>
        @endforeach
    </nav>

    @if ($ofertas->isEmpty())
        <div class="cartao">
            <x-empty icon="ofertas" :title="$filtro === 'vantajosas' ? 'Nenhuma oferta abaixo do seu histórico agora' : ($filtro === 'encerradas' ? 'Nenhuma oferta encerrada' : 'Nenhuma oferta cadastrada')"
                     text="{{ $iaAtiva ? 'Envie a foto ou o PDF de um encarte e o app lista os produtos e preços para você conferir.' : 'Cadastre as promoções que encontrar e o app compara com o que você já pagou.' }}">
                <a href="{{ route('ofertas.nova') }}" class="mt-3 inline-block text-sm font-semibold text-marca-700 hover:underline">Adicionar ofertas</a>
            </x-empty>
        </div>
    @else
        <ul class="grid gap-3 md:grid-cols-2">
            @foreach ($ofertas as $o)
                @php $v = $vereditos[$o->id]; [$cor, $rotulo] = $estilos[$v['tipo']]; @endphp
                <li class="cartao flex flex-col gap-3 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-900">{{ $o->fullName() }}</p>
                            <p class="text-xs text-slate-500">{{ collect([$o->store?->name, $o->validityLabel()])->filter()->join(' · ') }}</p>
                        </div>
                        <p class="shrink-0 text-right text-xl font-bold text-slate-900 tabular-nums">{{ brl($o->price) }}<span class="block text-xs font-normal text-slate-500">por {{ $o->unit }}</span></p>
                    </div>
                    @if ($o->conditions)<p class="rounded-lg bg-amber-50 px-2.5 py-1.5 text-xs text-amber-800">{{ $o->conditions }}</p>@endif
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <x-badge :color="$cor">{{ $rotulo }}</x-badge>
                        @if ($o->product_id && $precisa->contains($o->product_id))<x-badge color="amarelo">Você precisa</x-badge>@endif
                        <span class="text-slate-600">{{ $v['texto'] }}</span>
                    </div>
                    <div class="mt-auto flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                        <form method="POST" action="{{ route('ofertas.update', $o) }}" class="flex min-w-0 flex-1 basis-48 gap-2">
                            @csrf @method('PATCH')
                            <label for="produto-{{ $o->id }}" class="sr-only">Produto da despensa</label>
                            <select id="produto-{{ $o->id }}" name="product_id" class="campo min-w-0 flex-1 py-1.5 text-sm" onchange="this.form.submit()">
                                <option value="">Ligar a um produto…</option>
                                @foreach ($produtos as $p)<option value="{{ $p->id }}" @selected($o->product_id === $p->id)>{{ $p->name }}</option>@endforeach
                            </select>
                        </form>
                        @if ($filtro !== 'encerradas')
                            <form method="POST" action="{{ route('ofertas.lista', $o) }}">@csrf<button class="botao-secundario py-1.5 text-sm">+ Lista</button></form>
                        @endif
                        <form method="POST" action="{{ route('ofertas.destroy', $o) }}">@csrf @method('DELETE')
                            <button class="rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Remover oferta"><x-icon name="lixo" class="size-4" /></button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
        <p class="mt-4 text-xs text-slate-500">A comparação usa só os preços que você registrou, na mesma unidade. Sem histórico, o app não opina.</p>
    @endif
</x-layouts.app>
