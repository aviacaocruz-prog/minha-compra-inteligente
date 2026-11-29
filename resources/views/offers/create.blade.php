<x-layouts.app title="Adicionar ofertas">
    <a href="{{ route('ofertas') }}" class="text-sm font-medium text-marca-700 hover:underline">← Ofertas</a>
    <h1 class="mt-2 mb-5 text-2xl font-bold text-slate-900">Adicionar ofertas</h1>

    <div class="grid gap-5 lg:grid-cols-2">
        <form method="POST" action="{{ route('ofertas.encarte') }}" enctype="multipart/form-data" class="cartao space-y-3" data-enviando="Lendo o encarte, pode levar até dois minutos…">
            @csrf
            <div class="flex items-center gap-3">
                <span class="flex size-11 items-center justify-center rounded-xl bg-marca-50 text-marca-600"><x-icon name="foto" class="size-6" /></span>
                <div>
                    <h2 class="font-semibold text-slate-900">Importar encarte</h2>
                    <p class="text-sm text-slate-600">Foto ou PDF do folheto da loja.</p>
                </div>
            </div>
            @if ($iaAtiva)
                <p class="text-sm text-slate-600">A inteligência artificial lê produtos, preços e validade. Você confere tudo antes de salvar.</p>
                <div>
                    <label for="arquivo" class="rotulo">Arquivo do encarte</label>
                    <input id="arquivo" name="arquivo" type="file" data-reduzir="2000" accept="image/jpeg,image/png,image/webp,application/pdf" class="campo py-2 file:mr-3 file:rounded-lg file:border-0 file:bg-marca-50 file:px-3 file:py-1.5 file:font-medium file:text-marca-700" required>
                    @error('arquivo') <p class="erro">{{ $message }}</p> @enderror
                </div>
                <button class="botao w-full">Ler encarte</button>
            @else
                <p class="rounded-xl bg-slate-50 px-3 py-2.5 text-sm text-slate-600">A leitura de encartes usa inteligência artificial e ainda não foi ativada neste app. Enquanto isso, cadastre as ofertas ao lado.</p>
            @endif
        </form>

        <form method="POST" action="{{ route('ofertas.store') }}" class="cartao space-y-4">
            @csrf
            <h2 class="font-semibold text-slate-900">Cadastrar uma oferta</h2>
            <x-input name="name" label="Produto" maxlength="120" required placeholder="Ex.: Arroz tipo 1" />
            <div class="grid grid-cols-2 gap-3">
                <x-input name="price" label="Preço anunciado (R$)" inputmode="decimal" required placeholder="0,00" />
                <div>
                    <label for="unit" class="rotulo">Por</label>
                    <select id="unit" name="unit" class="campo">
                        @foreach (\App\Models\Product::UNITS as $u => $r)<option value="{{ $u }}" @selected(old('unit', 'un') === $u)>{{ $r }}</option>@endforeach
                    </select>
                </div>
            </div>
            <x-input name="size" label="Embalagem (opcional)" maxlength="40" placeholder="Ex.: 5 kg" />
            <x-input name="store_name" label="Loja" list="lojas" maxlength="80" required />
            <datalist id="lojas">@foreach ($lojas as $l)<option value="{{ $l }}">@endforeach</datalist>
            <x-input name="valid_until" label="Válida até (opcional)" type="date" min="{{ today()->format('Y-m-d') }}" />
            <x-input name="conditions" label="Condições (opcional)" maxlength="200" placeholder="Ex.: só no cartão da loja, leve 3 pague 2" />
            <div>
                <label for="product_id" class="rotulo">Produto da despensa (para comparar)</label>
                <select id="product_id" name="product_id" class="campo">
                    <option value="">Nenhum</option>
                    @foreach ($produtos as $p)<option value="{{ $p->id }}" @selected((string) old('product_id') === (string) $p->id)>{{ $p->name }}</option>@endforeach
                </select>
            </div>
            <button class="botao w-full">Salvar oferta</button>
        </form>
    </div>
</x-layouts.app>
