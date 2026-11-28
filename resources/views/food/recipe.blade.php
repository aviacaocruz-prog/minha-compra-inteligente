<x-layouts.app :title="$receita->title">
    <a href="{{ route('despensa.alimentacao') }}" class="text-sm font-medium text-marca-700 hover:underline">← Alimentação</a>
    <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ $receita->title }}</h1>
    <p class="mt-1 mb-5 text-sm text-slate-500">{{ collect([$receita->minutes ? $receita->minutes.' min' : null, $receita->servings ? $receita->servings.' porções' : null, $receita->source === 'ia' ? 'sugerida por IA' : null])->filter()->join(' · ') }}</p>

    <div class="grid gap-5 md:grid-cols-[18rem_1fr]">
        <section class="cartao">
            <h2 class="font-semibold text-slate-900">Ingredientes</h2>
            <ul class="mt-2 space-y-1.5 text-sm">
                @foreach ($ingredientes as $i)
                    <li class="flex items-start gap-2">
                        @if ($i['tem'])<x-icon name="check" class="mt-0.5 size-4 shrink-0 text-marca-600" /><span class="sr-only">Tem em casa:</span>
                        @else<span class="mt-1.5 size-2 shrink-0 rounded-full bg-amber-500" aria-hidden="true"></span><span class="sr-only">Falta:</span>@endif
                        <span>{{ $i['nome'] }}</span>
                    </li>
                @endforeach
            </ul>
            @php $faltam = $ingredientes->where('tem', false)->count(); @endphp
            @if ($faltam)
                <form method="POST" action="{{ route('despensa.receitas.lista', $receita) }}" class="mt-4">@csrf
                    <button class="botao w-full">Pôr {{ $faltam }} {{ $faltam === 1 ? 'item' : 'itens' }} na lista</button>
                </form>
            @else
                <p class="mt-4 rounded-xl bg-marca-50 px-3 py-2 text-sm text-marca-800">Você tem tudo em casa.</p>
            @endif
        </section>
        <section class="cartao">
            <h2 class="font-semibold text-slate-900">Modo de preparo</h2>
            <ol class="mt-2 list-decimal space-y-2 pl-5 text-sm text-slate-700">@foreach ($receita->steps as $p)<li>{{ $p }}</li>@endforeach</ol>
            <form method="POST" action="{{ route('despensa.receitas.destroy', $receita) }}" class="mt-6 border-t border-slate-100 pt-4">@csrf @method('DELETE')
                <button class="text-sm font-medium text-red-600 hover:underline">Excluir receita</button>
            </form>
        </section>
    </div>
</x-layouts.app>
