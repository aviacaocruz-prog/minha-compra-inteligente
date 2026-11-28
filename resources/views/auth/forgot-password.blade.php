<x-layouts.guest title="Esqueci a senha">
    <h1 class="text-xl font-bold text-slate-900">Esqueci a senha</h1>
    <p class="mt-1 text-sm text-slate-600">Informe seu e-mail e enviaremos um link para criar uma nova senha.</p>

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
        @csrf
        <x-input name="email" label="E-mail" type="email" autocomplete="email" required autofocus />
        <button class="botao w-full">Enviar link</button>
    </form>

    <x-slot:footer>
        <a href="{{ route('login') }}" class="font-semibold text-marca-700 hover:underline">Voltar para entrar</a>
    </x-slot:footer>
</x-layouts.guest>
