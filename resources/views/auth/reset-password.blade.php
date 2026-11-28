<x-layouts.guest title="Nova senha">
    <h1 class="text-xl font-bold text-slate-900">Criar nova senha</h1>

    <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-input name="email" label="E-mail" type="email" :value="$email" autocomplete="email" required />
        <x-input name="password" label="Nova senha" type="password" autocomplete="new-password" required
                 hint="Mínimo de 8 caracteres, com letras e números." />
        <x-input name="password_confirmation" label="Confirme a nova senha" type="password" autocomplete="new-password" required />
        <button class="botao w-full">Salvar nova senha</button>
    </form>
</x-layouts.guest>
