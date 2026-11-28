@php
    $linkConvite = route('convite.ver', $family->invite_code);
@endphp
<x-layouts.app title="Perfil">
    <h1 class="mb-6 text-2xl font-bold text-slate-900">Perfil</h1>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Família --}}
        <section id="familia" class="cartao lg:col-span-2" aria-labelledby="titulo-familia">
            <div class="flex items-center gap-2">
                <x-icon name="familia" class="size-5 text-marca-600" />
                <h2 id="titulo-familia" class="font-semibold text-slate-900">Família</h2>
            </div>

            @if ($isOwner)
                <form method="POST" action="{{ route('familia.update') }}" class="mt-4 grid gap-4 sm:grid-cols-[1fr_14rem_auto] sm:items-end">
                    @csrf @method('PATCH')
                    <x-input name="name" id="familia-nome" label="Nome da família" :value="$family->name" required />
                    <x-input name="monthly_budget" label="Orçamento mensal (R$)" inputmode="decimal" placeholder="Ex.: 1.500,00"
                             :value="$family->monthly_budget !== null ? number_format((float) $family->monthly_budget, 2, ',', '.') : null" />
                    <button class="botao">Salvar</button>
                </form>
            @else
                <p class="mt-3 text-sm text-slate-600">
                    Você participa de <strong>{{ $family->name }}</strong>. Quem administra é {{ $family->owner->name }}.
                </p>
            @endif

            <h3 class="mt-6 text-sm font-semibold text-slate-700">Membros ({{ $members->count() }})</h3>
            <ul class="mt-2 divide-y divide-slate-100">
                @foreach ($members as $membro)
                    <li class="flex items-center justify-between gap-3 py-2.5">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-marca-100 text-sm font-semibold text-marca-700">
                                {{ mb_strtoupper(mb_substr($membro->name, 0, 1)) }}
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-800">
                                    {{ $membro->name }} @if ($membro->id === $user->id)<span class="text-slate-400">(você)</span>@endif
                                </p>
                                <p class="truncate text-xs text-slate-500">{{ $membro->id === $family->owner_id ? 'Administrador' : 'Membro' }}</p>
                            </div>
                        </div>
                        @if ($isOwner && $membro->id !== $family->owner_id)
                            <form method="POST" action="{{ route('familia.membros.remover', $membro) }}"
                                  onsubmit="return confirm('Remover {{ e($membro->name) }} da família?')">
                                @csrf @method('DELETE')
                                <button class="text-xs font-semibold text-red-600 hover:underline">Remover</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>

            <div id="convite" class="mt-6 rounded-xl bg-marca-50 p-4">
                <h3 class="text-sm font-semibold text-marca-900">Convidar para a família</h3>
                <p class="mt-1 text-sm text-marca-800">Envie o link ou o código. Quem entrar verá o mesmo estoque, listas e despesas.</p>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <code class="rounded-lg bg-white px-3 py-2 font-mono text-base font-semibold tracking-widest text-slate-900 ring-1 ring-marca-200">{{ $family->invite_code }}</code>
                    <button type="button" class="botao-secundario" data-copiar="{{ $linkConvite }}">Copiar link</button>
                    <button type="button" class="botao hidden" data-compartilhar="{{ $linkConvite }}"
                            data-texto="Entre na nossa família no Minha Compra Inteligente:">
                        <x-icon name="compartilhar" class="size-4" /> Compartilhar
                    </button>
                </div>
                @if ($isOwner)
                    <form method="POST" action="{{ route('familia.convite.novo') }}" class="mt-3">
                        @csrf
                        <button class="text-xs font-semibold text-marca-800 hover:underline">Gerar novo código (o atual deixa de funcionar)</button>
                    </form>
                @endif
            </div>

            <div class="mt-6 flex flex-wrap gap-3">
                @if ($families->count() > 1)
                    @foreach ($families->where('id', '!=', $family->id) as $outra)
                        <form method="POST" action="{{ route('familia.trocar', $outra) }}">
                            @csrf
                            <button class="botao-secundario">Trocar para {{ $outra->name }}</button>
                        </form>
                    @endforeach
                @endif
                <a href="{{ route('familia.criar') }}" class="botao-secundario">Criar ou entrar em outra família</a>
                @unless ($isOwner)
                    <form method="POST" action="{{ route('familia.sair') }}" onsubmit="return confirm('Sair desta família?')">
                        @csrf
                        <button class="botao-perigo">Sair desta família</button>
                    </form>
                @endunless
            </div>
        </section>

        {{-- Dados pessoais --}}
        <section class="cartao" aria-labelledby="titulo-dados">
            <h2 id="titulo-dados" class="font-semibold text-slate-900">Seus dados</h2>
            <form method="POST" action="{{ route('perfil.update') }}" class="mt-4 space-y-4">
                @csrf @method('PATCH')
                <x-input name="name" label="Nome" :value="$user->name" autocomplete="name" required />
                <x-input name="email" label="E-mail" type="email" :value="$user->email" autocomplete="email" required />
                <button class="botao">Salvar dados</button>
            </form>
        </section>

        {{-- Senha --}}
        <section class="cartao" aria-labelledby="titulo-senha">
            <h2 id="titulo-senha" class="font-semibold text-slate-900">Alterar senha</h2>
            <form method="POST" action="{{ route('perfil.senha') }}" class="mt-4 space-y-4">
                @csrf @method('PUT')
                <x-input name="current_password" label="Senha atual" type="password" autocomplete="current-password" bag="password" required />
                <x-input name="password" id="nova-senha" label="Nova senha" type="password" autocomplete="new-password" bag="password" required
                         hint="Mínimo de 8 caracteres, com letras e números." />
                <x-input name="password_confirmation" id="nova-senha-confirmacao" label="Confirme a nova senha" type="password" autocomplete="new-password" bag="password" required />
                <button class="botao">Alterar senha</button>
            </form>
        </section>

        {{-- Backup e privacidade --}}
        <section class="cartao lg:col-span-2" aria-labelledby="titulo-backup">
            <h2 id="titulo-backup" class="flex items-center gap-2 font-semibold text-slate-900"><x-icon name="escudo" class="size-5 text-marca-600" /> Backup e privacidade</h2>
            <p class="mt-1 text-sm text-slate-600">Baixe uma cópia de tudo o que foi registrado em {{ $family->name }}. Guarde em um lugar seguro: o arquivo tem seus dados de compras.</p>
            <div class="mt-4 flex flex-wrap gap-3">
                <a href="{{ route('perfil.backup') }}" class="botao-secundario"><x-icon name="baixar" class="size-4" /> Backup completo (JSON)</a>
                <a href="{{ route('perfil.compras.csv') }}" class="botao-secundario"><x-icon name="baixar" class="size-4" /> Compras para planilha (CSV)</a>
            </div>
            <p class="mt-4 text-sm text-slate-600">
                Leia os <a href="{{ route('termos') }}" class="font-medium text-marca-700 underline">termos de uso</a>
                e a <a href="{{ route('privacidade') }}" class="font-medium text-marca-700 underline">política de privacidade</a>.
                @if ($user->terms_accepted_at) Você aceitou em {{ $user->terms_accepted_at->format('d/m/Y') }}. @endif
            </p>
        </section>

        {{-- Conta --}}
        <section class="cartao lg:col-span-2" aria-labelledby="titulo-conta">
            <h2 id="titulo-conta" class="font-semibold text-slate-900">Conta</h2>
            <div class="mt-4 flex flex-wrap gap-3">
                <button type="button" data-instalar class="botao hidden"><x-icon name="baixar" class="size-4" /> Instalar app</button>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="botao-secundario"><x-icon name="sair" class="size-4" /> Sair</button>
                </form>
            </div>

            <details class="mt-6 rounded-xl border border-red-200 p-4" @if ($errors->delete->any()) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-red-700">Excluir minha conta</summary>
                <p class="mt-2 text-sm text-slate-600">
                    Seus dados pessoais serão apagados. Famílias que você administra também serão excluídas, com tudo o que foi registrado nelas.
                </p>
                <form method="POST" action="{{ route('perfil.destroy') }}" class="mt-3 flex flex-wrap items-end gap-3">
                    @csrf @method('DELETE')
                    <div class="w-full sm:w-64">
                        <x-input name="password" id="excluir-senha" label="Confirme com sua senha" type="password" bag="delete" required />
                    </div>
                    <button class="botao-perigo">Excluir conta definitivamente</button>
                </form>
            </details>
        </section>
    </div>
</x-layouts.app>
