<x-layouts.guest title="Convite">
    <div class="text-center">
        <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-marca-100 text-marca-700">
            <x-icon name="familia" class="size-7" />
        </span>
        <h1 class="mt-4 text-xl font-bold text-slate-900">Convite para {{ $family->name }}</h1>
        <p class="mt-2 text-sm text-slate-600">
            {{ $family->owner->name }} convidou você para compartilhar estoque, listas de compras e despesas.
        </p>
    </div>

    @if ($family->hasMember(auth()->user()))
        <p class="mt-6 rounded-xl bg-marca-50 px-4 py-3 text-center text-sm text-marca-800">Você já faz parte desta família.</p>
    @endif

    <form method="POST" action="{{ route('convite.aceitar', $code) }}" class="mt-6">
        @csrf
        <button class="botao w-full">Entrar na família</button>
    </form>
    <a href="{{ route('inicio') }}" class="botao-secundario mt-3 w-full">Agora não</a>
</x-layouts.guest>
