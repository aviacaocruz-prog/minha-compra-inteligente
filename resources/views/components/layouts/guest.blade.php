@props(['title' => null])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <x-head :title="$title" />
</head>
<body class="min-h-dvh bg-gradient-to-b from-marca-50 to-white">
    <main class="mx-auto flex min-h-dvh max-w-md flex-col justify-center px-4 py-10">
        <a href="{{ route('login') }}" class="mb-8 flex flex-col items-center gap-3 text-center">
            <x-logo class="size-14" />
            <span class="text-xl font-bold text-slate-900">Minha Compra <span class="text-marca-600">Inteligente</span></span>
        </a>
        <div class="cartao p-6 sm:p-8">
            <x-flash />
            {{ $slot }}
        </div>
        @isset($footer)
            <div class="mt-6 text-center text-sm text-slate-600">{{ $footer }}</div>
        @endisset
        <p class="mt-8 text-center text-xs text-slate-500">
            <a href="{{ route('termos') }}" class="hover:underline">Termos de uso</a> ·
            <a href="{{ route('privacidade') }}" class="hover:underline">Privacidade</a>
        </p>
    </main>
</body>
</html>
