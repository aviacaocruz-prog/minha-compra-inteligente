@props(['title' => null])
@php
    $menu = [
        ['rota' => 'inicio', 'rotulo' => 'Início', 'icone' => 'inicio'],
        ['rota' => 'despensa', 'rotulo' => 'Despensa', 'icone' => 'despensa'],
        ['rota' => 'compras', 'rotulo' => 'Compras', 'icone' => 'compras'],
        ['rota' => 'ofertas', 'rotulo' => 'Ofertas', 'icone' => 'ofertas'],
        ['rota' => 'perfil', 'rotulo' => 'Perfil', 'icone' => 'perfil'],
    ];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <x-head :title="$title" />
</head>
<body class="min-h-dvh bg-slate-50 lg:bg-white">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-3 focus:py-2">Pular para o conteúdo</a>

    {{-- Menu lateral (computador) --}}
    <aside class="fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-slate-200 bg-white lg:flex">
        <a href="{{ route('inicio') }}" class="flex items-center gap-3 px-6 py-6">
            <x-logo />
            <span class="leading-tight font-bold text-slate-900">Minha Compra<br><span class="text-marca-600">Inteligente</span></span>
        </a>
        <nav class="flex-1 space-y-1 px-3" aria-label="Menu principal">
            @foreach ($menu as $item)
                @php $ativo = request()->routeIs($item['rota'], $item['rota'].'.*'); @endphp
                <a href="{{ route($item['rota']) }}" @if ($ativo) aria-current="page" @endif
                   class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ $ativo ? 'bg-marca-50 text-marca-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                    <x-icon :name="$item['icone']" class="size-5" />
                    {{ $item['rotulo'] }}
                </a>
            @endforeach
            @php $ativo = request()->routeIs('avisos'); @endphp
            <a href="{{ route('avisos') }}" @if ($ativo) aria-current="page" @endif
               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ $ativo ? 'bg-marca-50 text-marca-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                <x-icon name="sino" class="size-5" />
                Avisos
                @if ($avisosNaoLidos)<span class="ml-auto rounded-full bg-marca-600 px-2 py-0.5 text-xs font-semibold text-white">{{ $avisosNaoLidos }}</span>@endif
            </a>
        </nav>
        <div class="border-t border-slate-200 p-4">
            <p class="truncate text-xs text-slate-500">Família</p>
            <p class="truncate text-sm font-semibold text-slate-800">{{ $familia->name }}</p>
            <button type="button" data-instalar class="botao-secundario mt-3 hidden w-full">
                <x-icon name="baixar" class="size-4" /> Instalar app
            </button>
        </div>
    </aside>

    {{-- Topo (celular) --}}
    <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/95 backdrop-blur lg:hidden">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('inicio') }}" class="flex min-w-0 items-center gap-2.5">
                <x-logo class="size-8 shrink-0" />
                <span class="min-w-0">
                    <span class="block truncate text-sm font-bold text-slate-900">Minha Compra Inteligente</span>
                    <span class="block truncate text-xs text-slate-500">{{ $familia->name }}</span>
                </span>
            </a>
            <div class="flex shrink-0 items-center gap-1">
                <button type="button" data-instalar class="hidden rounded-lg px-2.5 py-1.5 text-xs font-semibold text-marca-700 ring-1 ring-marca-200">
                    Instalar
                </button>
                <a href="{{ route('avisos') }}" class="relative rounded-full p-2 text-slate-600 hover:bg-slate-100" aria-label="Avisos{{ $avisosNaoLidos ? ' ('.$avisosNaoLidos.' não lidos)' : '' }}">
                    <x-icon name="sino" class="size-6" />
                    @if ($avisosNaoLidos)<span class="absolute top-0.5 right-0.5 flex min-w-4.5 items-center justify-center rounded-full bg-marca-600 px-1 text-[10px] leading-4.5 font-bold text-white">{{ $avisosNaoLidos > 9 ? '9+' : $avisosNaoLidos }}</span>@endif
                </a>
            </div>
        </div>
    </header>

    <main id="conteudo" class="pb-nav lg:pb-10 lg:pl-64">
        <div class="mx-auto max-w-5xl px-4 pt-5 sm:px-6 lg:pt-10">
            <x-flash />
            {{ $slot }}
        </div>
    </main>

    {{-- Barra inferior (celular) --}}
    <nav class="nav-inferior fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white lg:hidden" aria-label="Menu principal">
        <ul class="mx-auto grid max-w-lg grid-cols-5">
            @foreach ($menu as $item)
                @php $ativo = request()->routeIs($item['rota'], $item['rota'].'.*'); @endphp
                <li>
                    <a href="{{ route($item['rota']) }}" @if ($ativo) aria-current="page" @endif
                       class="flex flex-col items-center gap-1 py-2.5 text-[11px] font-medium {{ $ativo ? 'text-marca-700' : 'text-slate-500' }}">
                        <span class="flex h-7 w-12 items-center justify-center rounded-full {{ $ativo ? 'bg-marca-100' : '' }}">
                            <x-icon :name="$item['icone']" class="size-5" />
                        </span>
                        {{ $item['rotulo'] }}
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
    @stack('scripts')
</body>
</html>
