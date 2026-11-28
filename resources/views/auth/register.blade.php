<x-layouts.guest title="Criar conta">
    <h1 class="text-xl font-bold text-slate-900">Criar conta</h1>
    <p class="mt-1 text-sm text-slate-600">Depois você cria sua família ou entra em uma com o código de convite.</p>

    <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-4">
        @csrf
        <x-input name="name" label="Nome" autocomplete="name" required autofocus />
        <x-input name="email" label="E-mail" type="email" autocomplete="email" required />
        <x-input name="password" label="Senha" type="password" autocomplete="new-password" required
                 hint="Mínimo de 8 caracteres, com letras e números." />
        <x-input name="password_confirmation" label="Confirme a senha" type="password" autocomplete="new-password" required />

        <div>
            <label class="flex items-start gap-2 text-sm text-slate-600">
                <input type="checkbox" name="terms" value="1" @checked(old('terms')) class="mt-0.5 size-4 rounded border-slate-300 accent-marca-600">
                <span>Li e aceito os <a href="{{ route('termos') }}" target="_blank" class="font-medium text-marca-700 underline">termos de uso</a> e a <a href="{{ route('privacidade') }}" target="_blank" class="font-medium text-marca-700 underline">política de privacidade</a>.</span>
            </label>
            @error('terms') <p class="erro">{{ $message }}</p> @enderror
        </div>

        <button class="botao w-full">Criar conta</button>
    </form>

    <x-slot:footer>
        Já tem conta? <a href="{{ route('login') }}" class="font-semibold text-marca-700 hover:underline">Entrar</a>
    </x-slot:footer>
</x-layouts.guest>
