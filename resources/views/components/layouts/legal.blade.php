@props(['title'])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <x-head :title="$title" />
</head>
<body class="min-h-dvh bg-white">
    <header class="border-b border-slate-200">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-4">
            <a href="{{ route('inicio') }}" class="flex items-center gap-2.5">
                <x-logo class="size-8" />
                <span class="text-sm font-bold text-slate-900">Minha Compra <span class="text-marca-600">Inteligente</span></span>
            </a>
            <nav class="flex gap-4 text-sm">
                <a href="{{ route('termos') }}" class="{{ request()->routeIs('termos') ? 'font-semibold text-marca-700' : 'text-slate-600 hover:text-slate-900' }}">Termos</a>
                <a href="{{ route('privacidade') }}" class="{{ request()->routeIs('privacidade') ? 'font-semibold text-marca-700' : 'text-slate-600 hover:text-slate-900' }}">Privacidade</a>
            </nav>
        </div>
    </header>
    <main class="legal mx-auto max-w-3xl px-4 py-8 text-[15px] leading-relaxed text-slate-700">
        <h1 class="text-2xl font-bold text-slate-900">{{ $title }}</h1>
        {{ $slot }}
    </main>
</body>
</html>
