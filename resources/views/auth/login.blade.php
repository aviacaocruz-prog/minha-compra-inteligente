<x-layouts.guest title="Entrar">
    <h1 class="text-xl font-bold text-slate-900">Entrar</h1>
    <p class="mt-1 text-sm text-slate-600">Controle as compras e a despensa da sua casa.</p>

    <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4">
        @csrf
        <x-input name="email" label="E-mail" type="email" autocomplete="email" required autofocus />
        <x-input name="password" label="Senha" type="password" autocomplete="current-password" required />

        <div class="flex items-center justify-between gap-3 text-sm">
            <label class="flex items-center gap-2 text-slate-600">
                <input type="checkbox" name="remember" class="size-4 rounded border-slate-300 accent-marca-600">
                Manter conectado
            </label>
            <a href="{{ route('password.request') }}" class="font-medium text-marca-700 hover:underline">Esqueci a senha</a>
        </div>

        <button class="botao w-full">Entrar</button>
    </form>

    <x-slot:footer>
        Ainda não tem conta? <a href="{{ route('register') }}" class="font-semibold text-marca-700 hover:underline">Cadastre-se grátis</a>
    </x-slot:footer>
</x-layouts.guest>
