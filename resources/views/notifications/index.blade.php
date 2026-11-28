@php $icones = ['oferta' => 'ofertas', 'estoque' => 'despensa', 'validade' => 'calendario']; @endphp
<x-layouts.app title="Avisos">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-2xl font-bold text-slate-900">Avisos</h1>
        @if ($avisos->whereNull('read_at')->isNotEmpty())
            <form method="POST" action="{{ route('avisos.lidos') }}">@csrf<button class="botao-secundario py-2 text-sm">Marcar todos como lidos</button></form>
        @endif
    </div>

    @if ($avisos->isEmpty())
        <div class="cartao">
            <x-empty icon="sino" title="Nenhum aviso por enquanto" text="Aqui aparecem promoções abaixo do que você costuma pagar, produtos acabando e perto do vencimento." />
        </div>
    @else
        <ul class="cartao divide-y divide-slate-100 p-0 sm:p-0">
            @foreach ($avisos as $a)
                <li>
                    <a href="{{ route('avisos.abrir', $a->id) }}" class="flex items-start gap-3 px-4 py-3.5 hover:bg-slate-50 {{ $a->read_at ? '' : 'bg-marca-50/50' }}">
                        <span class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl {{ $a->read_at ? 'bg-slate-100 text-slate-500' : 'bg-marca-100 text-marca-700' }}">
                            <x-icon :name="$icones[$a->data['tipo']] ?? 'sino'" class="size-5" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm {{ $a->read_at ? 'font-medium text-slate-700' : 'font-semibold text-slate-900' }}">{{ $a->data['titulo'] }}</span>
                            <span class="block text-sm text-slate-600">{{ $a->data['texto'] }}</span>
                            <span class="mt-0.5 block text-xs text-slate-400">{{ $a->created_at->diffForHumans() }}</span>
                        </span>
                        @unless ($a->read_at)<span class="mt-2 size-2 shrink-0 rounded-full bg-marca-600" aria-label="Não lido"></span>@endunless
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>
