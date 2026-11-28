<x-layouts.app title="Compra">
    <a href="{{ route('compras') }}" class="text-sm font-medium text-marca-700 hover:underline">← Compras</a>

    <div class="mt-2 mb-5">
        <h1 class="text-2xl font-bold text-slate-900">{{ $purchase->store?->name ?? 'Compra sem estabelecimento' }}</h1>
        <p class="text-sm text-slate-500">
            {{ $purchase->purchased_at->format('d/m/Y H:i') }}{{ $purchase->user ? ' · por '.$purchase->user->firstName() : '' }}
        </p>
    </div>

    <section class="cartao p-0 sm:p-0">
        @if ($purchase->items->isEmpty())
            <p class="p-5 text-sm text-slate-500">Nenhum item com preço foi registrado nesta compra.</p>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($purchase->items as $item)
                    <li class="flex items-center justify-between gap-3 px-4 py-3 sm:px-5">
                        <span class="min-w-0">
                            @if ($item->product)
                                <a href="{{ route('despensa.produtos.show', $item->product) }}" class="block truncate font-medium text-slate-800 hover:underline">{{ $item->name }}</a>
                            @else
                                <span class="block truncate font-medium text-slate-800">{{ $item->name }}</span>
                            @endif
                            <span class="block text-xs text-slate-500">{{ qtd($item->quantity) }} {{ $item->unit }} × {{ brl($item->unit_price) }}</span>
                        </span>
                        <span class="font-semibold text-slate-900 tabular-nums">{{ brl($item->total) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
        <div class="flex items-center justify-between border-t border-slate-200 px-4 py-4 sm:px-5">
            <span class="font-semibold text-slate-700">Total</span>
            <span class="text-xl font-bold text-slate-900 tabular-nums">{{ brl($purchase->total) }}</span>
        </div>
    </section>
</x-layouts.app>
