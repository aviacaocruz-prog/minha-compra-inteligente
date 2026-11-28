<x-layouts.app title="Estabelecimentos">
    <a href="{{ route('compras') }}" class="text-sm font-medium text-marca-700 hover:underline">← Compras</a>
    <h1 class="mt-2 mb-5 text-2xl font-bold text-slate-900">Estabelecimentos</h1>

    <form method="POST" action="{{ route('compras.estabelecimentos.store') }}" class="cartao mb-5 grid gap-3 sm:grid-cols-[1fr_14rem_auto] sm:items-end">
        @csrf
        <x-input name="name" label="Nome" placeholder="Ex.: Sacolão do bairro" required maxlength="80" />
        <x-select name="type" label="Tipo" :options="\App\Models\Store::TYPES" value="supermercado" />
        <button class="botao">Adicionar</button>
    </form>

    @if ($stores->isEmpty())
        <div class="cartao text-sm text-slate-500">Nenhum estabelecimento ainda. Eles também são criados ao finalizar uma compra.</div>
    @else
        <ul class="cartao divide-y divide-slate-100 p-0 sm:p-0">
            @foreach ($stores as $store)
                <li class="px-4 py-3 sm:px-5">
                    <details>
                        <summary class="flex cursor-pointer items-center justify-between gap-3">
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-slate-800">{{ $store->name }}</span>
                                <span class="block text-xs text-slate-500">{{ $store->typeLabel() }} · {{ $store->purchases_count }} {{ $store->purchases_count === 1 ? 'compra' : 'compras' }}</span>
                            </span>
                            <span class="text-sm font-semibold text-slate-900 tabular-nums">{{ $store->purchases_count ? brl($store->purchases_sum_total) : '' }}</span>
                        </summary>
                        <div class="mt-3 flex flex-wrap items-end gap-2">
                            <form method="POST" action="{{ route('compras.estabelecimentos.update', $store) }}" class="flex flex-1 flex-wrap items-end gap-2">
                                @csrf @method('PUT')
                                <input name="name" value="{{ $store->name }}" class="campo min-w-0 flex-1 basis-40 py-2" aria-label="Nome" required maxlength="80">
                                <select name="type" class="campo w-auto py-2" aria-label="Tipo">
                                    @foreach (\App\Models\Store::TYPES as $k => $v)<option value="{{ $k }}" @selected($store->type === $k)>{{ $v }}</option>@endforeach
                                </select>
                                <button class="botao-secundario py-2">Salvar</button>
                            </form>
                            <form method="POST" action="{{ route('compras.estabelecimentos.destroy', $store) }}" onsubmit="return confirm('Remover {{ e($store->name) }}?')">
                                @csrf @method('DELETE')
                                <button class="botao-perigo py-2">Remover</button>
                            </form>
                        </div>
                    </details>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>
