@php
    $linhas = old('items') ? collect(old('items')) : $itens->map(fn ($i) => [
        'incluir' => '1',
        'name' => trim($i['name'].' '.($i['brand'] ?? '')),
        'size' => $i['size'],
        'price' => number_format($i['price'], 2, ',', '.'),
        'unit' => $i['unit'],
        'conditions' => $i['conditions'],
        'product_id' => $i['match'],
    ]);
@endphp
<x-layouts.app title="Conferir encarte">
    <a href="{{ route('ofertas.nova') }}" class="text-sm font-medium text-marca-700 hover:underline">← Adicionar ofertas</a>
    <h1 class="mt-2 text-2xl font-bold text-slate-900">Conferir ofertas do encarte</h1>
    <p class="mt-1 mb-5 text-sm text-slate-600">Compare os preços com o encarte: a leitura automática pode errar. Desmarque o que não interessa.</p>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('ofertas.encarte.salvar') }}">
        @csrf
        <section class="cartao mb-4 grid gap-4 sm:grid-cols-2">
            <div>
                <x-input name="store_name" label="Loja" :value="$rascunho['store']" list="lojas" maxlength="80" required />
                <datalist id="lojas">@foreach ($lojas as $l)<option value="{{ $l }}">@endforeach</datalist>
            </div>
            <x-input name="valid_until" label="Válido até" type="date" :value="$rascunho['valid_until']" hint="Deixe em branco se o encarte não informa." />
        </section>

        <ul class="space-y-3">
            @foreach ($linhas as $i => $l)
                <li class="cartao p-3 sm:p-4">
                    <div class="flex items-start gap-3">
                        <input type="checkbox" name="items[{{ $i }}][incluir]" value="1" class="mt-3 size-5 shrink-0 accent-marca-600" @checked(!empty($l['incluir'])) aria-label="Incluir oferta">
                        <div class="grid min-w-0 flex-1 gap-2 sm:grid-cols-[1fr_6rem_5.5rem_7rem]">
                            <input name="items[{{ $i }}][name]" value="{{ $l['name'] }}" class="campo py-2" maxlength="120" aria-label="Produto">
                            <input name="items[{{ $i }}][size]" value="{{ $l['size'] }}" class="campo py-2" maxlength="40" placeholder="Embalagem" aria-label="Embalagem">
                            <select name="items[{{ $i }}][unit]" class="campo py-2" aria-label="Unidade">
                                @foreach (\App\Models\Product::UNITS as $u => $r)<option value="{{ $u }}" @selected(($l['unit'] ?? 'un') === $u)>{{ $u }}</option>@endforeach
                            </select>
                            <input name="items[{{ $i }}][price]" value="{{ $l['price'] }}" class="campo py-2 font-semibold" inputmode="decimal" aria-label="Preço">
                            <input name="items[{{ $i }}][conditions]" value="{{ $l['conditions'] }}" class="campo py-1.5 text-sm sm:col-span-2" maxlength="200" placeholder="Condições" aria-label="Condições">
                            <select name="items[{{ $i }}][product_id]" class="campo py-1.5 text-sm sm:col-span-2" aria-label="Produto da despensa">
                                <option value="">Sem produto da despensa</option>
                                @foreach ($produtos as $p)<option value="{{ $p->id }}" @selected((string) ($l['product_id'] ?? '') === (string) $p->id)>{{ $p->name }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="cartao sticky bottom-[calc(4.5rem+env(safe-area-inset-bottom))] mt-4 flex flex-wrap items-center justify-end gap-2 lg:bottom-4">
            <button form="form-descartar" class="botao-secundario">Descartar</button>
            <button class="botao">Salvar ofertas</button>
        </div>
    </form>
    <form method="POST" action="{{ route('ofertas.encarte.descartar') }}" id="form-descartar">@csrf</form>
</x-layouts.app>
