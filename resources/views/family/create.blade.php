<x-layouts.guest title="Sua família">
    <h1 class="text-xl font-bold text-slate-900">Olá, {{ auth()->user()->firstName() }}!</h1>
    <p class="mt-1 text-sm text-slate-600">
        Estoque, listas e despesas são compartilhados com a sua família.
        Crie uma nova ou entre na de alguém com o código de convite.
    </p>

    <form method="POST" action="{{ route('familia.store') }}" class="mt-6 space-y-3">
        @csrf
        <x-input name="name" label="Nome da família" placeholder="Ex.: Família Silva" required />
        <button class="botao w-full"><x-icon name="mais" class="size-4" /> Criar minha família</button>
    </form>

    <div class="my-6 flex items-center gap-3 text-xs font-medium tracking-wide text-slate-400 uppercase">
        <span class="h-px flex-1 bg-slate-200"></span> ou <span class="h-px flex-1 bg-slate-200"></span>
    </div>

    <form method="POST" action="{{ route('familia.entrar') }}" class="space-y-3">
        @csrf
        <div>
            <label for="code" class="rotulo">Código de convite</label>
            <input id="code" name="code" value="{{ old('code') }}" class="campo font-mono tracking-widest uppercase" placeholder="ABCD123456" autocomplete="off" required>
        </div>
        <button class="botao-secundario w-full"><x-icon name="familia" class="size-4" /> Entrar na família</button>
    </form>

    <x-slot:footer>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="font-medium text-slate-500 hover:text-slate-700">Sair da conta</button>
        </form>
    </x-slot:footer>
</x-layouts.guest>
