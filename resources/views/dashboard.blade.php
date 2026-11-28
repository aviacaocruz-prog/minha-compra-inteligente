@php
    $mes = now()->locale('pt_BR')->translatedFormat('F \d\e Y');
    $membros = $family->members()->count();
    $disponivel = $budget !== null ? (float) $budget - (float) ($spentThisMonth ?? 0) : null;
@endphp
<x-layouts.app title="Início">
    <div class="mb-6">
        <p class="text-sm text-slate-500">{{ ucfirst($mes) }}</p>
        <h1 class="text-2xl font-bold text-slate-900">Olá, {{ auth()->user()->firstName() }}</h1>
    </div>

    {{-- Resumo financeiro do mês --}}
    <section aria-label="Resumo do mês" class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-2xl bg-marca-600 p-5 text-white shadow-sm">
            <div class="flex items-center gap-2 text-sm text-marca-100"><x-icon name="carteira" class="size-4" /> Gastos do mês</div>
            <p class="mt-2 text-3xl font-bold tabular-nums">{{ brl($spentThisMonth ?? 0) }}</p>
            <p class="mt-1 text-xs text-marca-100">Nenhuma compra registrada ainda.</p>
        </div>
        <div class="cartao">
            <div class="flex items-center gap-2 text-sm text-slate-500"><x-icon name="cofre" class="size-4" /> Orçamento disponível</div>
            @if ($disponivel !== null)
                <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums">{{ brl($disponivel) }}</p>
                <p class="mt-1 text-xs text-slate-500">de {{ brl($budget) }} no mês</p>
            @else
                <p class="mt-2 text-2xl font-bold text-slate-300">—</p>
                <a href="{{ route('perfil') }}#familia" class="mt-1 inline-block text-xs font-semibold text-marca-700 hover:underline">Definir orçamento mensal</a>
            @endif
        </div>
        <div class="cartao">
            <div class="flex items-center gap-2 text-sm text-slate-500"><x-icon name="economia" class="size-4" /> Economia</div>
            <p class="mt-2 text-2xl font-bold text-slate-300">—</p>
            <p class="mt-1 text-xs text-slate-500">Calculada com os preços que você registrar.</p>
        </div>
    </section>

    {{-- Primeiros passos --}}
    <section class="cartao mt-6" aria-labelledby="primeiros-passos">
        <h2 id="primeiros-passos" class="font-semibold text-slate-900">Primeiros passos</h2>
        <ul class="mt-3 space-y-2.5 text-sm">
            <li class="flex items-center gap-2.5 text-slate-500">
                <x-icon name="check" class="size-5 rounded-full bg-marca-100 p-0.5 text-marca-700" />
                <span class="line-through">Criar sua família</span>
            </li>
            <li class="flex items-center gap-2.5">
                @if ($membros > 1)
                    <x-icon name="check" class="size-5 rounded-full bg-marca-100 p-0.5 text-marca-700" />
                    <span class="text-slate-500 line-through">Convidar quem mora com você</span>
                @else
                    <span class="size-5 rounded-full border-2 border-slate-300"></span>
                    <a href="{{ route('perfil') }}#convite" class="font-medium text-marca-700 hover:underline">Convidar quem mora com você</a>
                @endif
            </li>
            <li class="flex items-center gap-2.5">
                @if ($budget !== null)
                    <x-icon name="check" class="size-5 rounded-full bg-marca-100 p-0.5 text-marca-700" />
                    <span class="text-slate-500 line-through">Definir o orçamento mensal</span>
                @else
                    <span class="size-5 rounded-full border-2 border-slate-300"></span>
                    <a href="{{ route('perfil') }}#familia" class="font-medium text-marca-700 hover:underline">Definir o orçamento mensal</a>
                @endif
            </li>
            <li class="flex items-center gap-2.5">
                <span class="size-5 rounded-full border-2 border-slate-300"></span>
                <a href="{{ route('despensa') }}" class="font-medium text-marca-700 hover:underline">Cadastrar os produtos da despensa</a>
            </li>
        </ul>
    </section>

    {{-- Painéis que se preenchem com o uso --}}
    <section class="mt-6 grid gap-3 md:grid-cols-2" aria-label="Acompanhamento">
        <div class="cartao">
            <x-empty icon="alerta" title="Produtos acabando" text="Aparecem aqui quando ficarem abaixo do estoque mínimo." />
        </div>
        <div class="cartao">
            <x-empty icon="calendario" title="Alertas de vencimento" text="Avisamos dos produtos perto da validade." />
        </div>
        <div class="cartao">
            <x-empty icon="lista" title="Próximas compras" text="Suas listas de compras abertas ficam aqui." />
        </div>
        <div class="cartao">
            <x-empty icon="ofertas" title="Ofertas" text="Promoções importadas de encartes, comparadas com o que você já pagou." />
        </div>
    </section>
</x-layouts.app>
