@php
    $editando = $product->exists;
    $num = fn ($v) => $v === null ? null : qtd($v);
@endphp
<x-layouts.app :title="$editando ? 'Editar produto' : 'Novo produto'">
    <a href="{{ $editando ? route('despensa.produtos.show', $product) : route('despensa') }}" class="text-sm font-medium text-marca-700 hover:underline">← Voltar</a>
    <h1 class="mt-2 mb-5 text-2xl font-bold text-slate-900">{{ $editando ? 'Editar '.$product->name : 'Novo produto' }}</h1>

    <form method="POST" enctype="multipart/form-data"
          action="{{ $editando ? route('despensa.produtos.update', $product) : route('despensa.produtos.store') }}"
          class="grid gap-5 lg:grid-cols-[1fr_20rem]">
        @csrf
        @if ($editando) @method('PUT') @endif

        <div class="space-y-5">
            <section class="cartao space-y-4">
                <h2 class="font-semibold text-slate-900">Produto</h2>
                <x-input name="name" label="Nome" :value="$product->name" placeholder="Ex.: Arroz branco tipo 1" required maxlength="120" />
                <div>
                    <x-input name="category" label="Categoria (opcional)" :value="$product->category" list="categorias" maxlength="60" placeholder="Ex.: Molho, Feijão, Açúcar" />
                    <p class="mt-1 text-xs text-slate-500">Agrupa os produtos na despensa. Se deixar vazio, o app usa a primeira palavra do nome.</p>
                    <datalist id="categorias">
                        @foreach ($categorias as $c)
                            <option value="{{ $c }}"></option>
                        @endforeach
                    </datalist>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="brand" label="Marca (opcional)" :value="$product->brand" maxlength="80" />
                    <x-select name="location" label="Onde fica" :options="\App\Models\Product::LOCATIONS" :value="$product->location" />
                </div>
                <div>
                    <x-select name="buy_at" label="Onde compra" :options="\App\Models\Product::BUY_AT" :value="$product->buy_at ?? 'mercado'" />
                    <p class="mt-1 text-xs text-slate-500">Frutas, verduras e legumes: escolha Sacolão para irem para a lista do sacolão.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-[1fr_8rem]">
                    <x-input name="package_size" label="Peso ou volume da embalagem (opcional)" :value="$num($product->package_size)" inputmode="decimal" placeholder="Ex.: 5" />
                    <x-select name="package_unit" label="Medida" :options="\App\Models\Product::PACKAGE_UNITS" :value="$product->package_unit ?? 'kg'" />
                </div>
                <div class="flex items-end gap-2">
                    <div class="min-w-0 flex-1">
                        <x-input name="barcode" label="Código de barras (opcional)" :value="$product->barcode" inputmode="numeric" pattern="[0-9]*" maxlength="14" data-leitor-usb />
                    </div>
                    <x-scan-button target="#barcode" class="mb-px" />
                </div>
            </section>

            <section class="cartao space-y-4">
                <h2 class="font-semibold text-slate-900">Estoque</h2>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                    <x-input name="quantity" label="Quantidade em casa" :value="$num($product->quantity)" inputmode="decimal" required />
                    <x-select name="unit" label="Unidade" :options="\App\Models\Product::UNITS" :value="$product->unit" />
                    <x-input name="min_quantity" label="Estoque mínimo" :value="$num($product->min_quantity)" inputmode="decimal"
                             hint="Abaixo disso, entra na lista." />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="expires_at" label="Validade (opcional)" type="date" :value="$product->expires_at?->format('Y-m-d')" />
                    <x-input name="frozen_at" label="Congelado em (opcional)" type="date" :value="$product->frozen_at?->format('Y-m-d')"
                             max="{{ today()->format('Y-m-d') }}" hint="Para controlar há quanto tempo está no freezer." />
                </div>
            </section>

            <section class="cartao space-y-4">
                <h2 class="font-semibold text-slate-900">Último preço pago (opcional)</h2>
                <p class="-mt-2 text-sm text-slate-500">Informe só se você souber. O app usa esses valores para comparar preços e nunca preenche sozinho.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="last_price" label="Preço (R$)" :value="$product->last_price !== null ? number_format((float) $product->last_price, 2, ',', '.') : null" inputmode="decimal" placeholder="Ex.: 24,90" />
                    <div>
                        <x-input name="store_name" label="Onde comprou" :value="$product->lastStore?->name" list="lojas" placeholder="Ex.: Atacadão" maxlength="80" />
                        <datalist id="lojas">@foreach ($stores as $s)<option value="{{ $s }}">@endforeach</datalist>
                    </div>
                </div>
            </section>
        </div>

        <aside class="space-y-5">
            <section class="cartao space-y-3">
                <h2 class="font-semibold text-slate-900">Foto</h2>
                @if ($product->photoUrl())
                    <img src="{{ $product->photoUrl() }}" alt="Foto atual" class="aspect-square w-full rounded-xl object-cover">
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        <input type="checkbox" name="remove_photo" value="1" class="size-4 accent-marca-600"> Remover foto
                    </label>
                @endif
                <label for="photo" class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-600 hover:border-marca-400 hover:bg-marca-50">
                    <x-icon name="mais" class="size-6 text-marca-600" />
                    <span>Tirar foto ou escolher imagem</span>
                    <span id="photo-nome" class="text-xs text-slate-400"></span>
                </label>
                <input id="photo" name="photo" type="file" accept="image/*" capture="environment" data-reduzir="1200" class="sr-only"
                       onchange="document.getElementById('photo-nome').textContent = this.files[0]?.name || ''">
                @error('photo') <p class="erro">{{ $message }}</p> @enderror
            </section>

            <section class="cartao">
                <label for="notes" class="rotulo">Observações (opcional)</label>
                <textarea id="notes" name="notes" rows="3" maxlength="500" class="campo">{{ old('notes', $product->notes) }}</textarea>
            </section>

            <button class="botao w-full">{{ $editando ? 'Salvar alterações' : 'Cadastrar produto' }}</button>
        </aside>
    </form>
</x-layouts.app>
