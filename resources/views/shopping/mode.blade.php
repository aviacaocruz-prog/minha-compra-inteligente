@php
    $limite = $list->budget !== null ? (float) $list->budget : null;
@endphp
<x-layouts.app title="Modo compras">
    <div class="mb-4 flex items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold tracking-wide text-marca-700 uppercase">Modo compras</p>
            <h1 class="truncate text-xl font-bold text-slate-900">{{ $list->name }}</h1>
        </div>
        <form method="POST" action="{{ route('compras.listas.pausar', $list) }}">
            @csrf
            <button class="botao-secundario py-2 text-xs">Editar lista</button>
        </form>
    </div>

    {{-- Total fixo no topo --}}
    <div id="painel-total" class="sticky top-[61px] z-10 -mx-4 mb-4 border-b border-slate-200 bg-white/95 px-4 py-3 backdrop-blur lg:top-0"
         data-limite="{{ $limite ?? '' }}" data-restante-mes="{{ $restanteMes ?? '' }}">
        <div class="flex items-end justify-between gap-3">
            <div>
                <p class="text-xs text-slate-500">No carrinho</p>
                <p class="text-3xl font-bold text-slate-900 tabular-nums" id="total" aria-live="polite">{{ brl($list->cartTotal()) }}</p>
            </div>
            <div class="text-right text-xs text-slate-500">
                <p><span id="contagem">{{ $list->items->where('checked', true)->count() }}</span> de {{ $list->items->count() }} itens</p>
                @if ($limite !== null)<p>Limite da lista: {{ brl($limite) }}</p>@endif
                @if ($restanteMes !== null)<p>Resta no mês: {{ brl($restanteMes) }}</p>@endif
            </div>
        </div>
        <p id="alerta" role="alert" class="mt-2 hidden rounded-lg bg-red-50 px-3 py-2 text-sm font-semibold text-red-700"></p>
    </div>

    {{-- Ler o código de barras do produto no mercado (câmera ou leitor USB) --}}
    <form method="POST" action="{{ route('compras.listas.codigo', $list) }}" class="cartao mb-4 p-3">
        @csrf
        <label for="codigo-compra" class="rotulo">Achar pelo código de barras</label>
        <div class="flex gap-2">
            <input id="codigo-compra" name="codigo" class="campo py-2" inputmode="numeric" autocomplete="off" placeholder="Leia ou digite o código">
            <button class="botao-secundario py-2">Buscar</button>
            <x-scan-button target="#codigo-compra" :submit="true" label="" class="py-2" aria-label="Ler código de barras com a câmera" />
        </div>
        @if (session('erro_codigo'))
            <p class="erro mt-2">{{ session('erro_codigo') }}
                @if (session('codigo_novo'))
                    <a href="{{ route('despensa.produtos.create', ['codigo' => session('codigo_novo')]) }}" class="font-semibold underline">Cadastrar produto</a>
                @endif
            </p>
        @endif
    </form>

    <ul id="itens" class="space-y-2" data-url-base="{{ url('/compras/listas/'.$list->id.'/itens') }}">
        @foreach ($list->items as $item)
            @php $ultimo = $item->product?->last_price; @endphp
            <li id="item-{{ $item->id }}" class="item cartao scroll-mt-40 p-3 {{ $item->checked ? 'border-marca-300 bg-marca-50' : '' }} {{ session('destaque') === $item->id ? 'ring-2 ring-marca-500' : '' }}" data-id="{{ $item->id }}" @if (session('destaque') === $item->id) data-destaque @endif>
                <div class="flex items-center gap-3">
                    <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-3">
                        <input type="checkbox" class="marcar size-6 shrink-0 rounded accent-marca-600" @checked($item->checked) aria-label="Comprei {{ $item->name }}">
                        <span class="min-w-0">
                            <span class="nome block truncate font-semibold {{ $item->checked ? 'text-slate-500 line-through' : 'text-slate-900' }}">{{ $item->name }}</span>
                            @if ($ultimo !== null)
                                <span class="block text-xs text-slate-500">Última vez: {{ brl($ultimo) }}{{ $item->product->lastStore ? ' em '.$item->product->lastStore->name : '' }}</span>
                            @endif
                            @if ($item->product_id && isset($precos[$item->product_id]) && $precos[$item->product_id]['stores'] > 1)
                                <span class="block text-xs font-medium text-marca-700">Mais barato: {{ brl($precos[$item->product_id]['min']) }} em {{ $precos[$item->product_id]['min_store'] ?? 'compra sem local' }}</span>
                            @endif
                        </span>
                    </label>
                    <span class="linha shrink-0 text-right text-sm font-semibold text-slate-900 tabular-nums">{{ $item->lineTotal() !== null ? brl($item->lineTotal()) : '' }}</span>
                </div>
                <div class="mt-2 grid grid-cols-2 gap-2 pl-9">
                    <label class="text-xs text-slate-500">Qtd. ({{ $item->unit }})
                        <input class="quantidade campo mt-0.5 py-1.5" inputmode="decimal" value="{{ qtd($item->quantity) }}">
                    </label>
                    <label class="text-xs text-slate-500">Preço unit. (R$)
                        <input class="preco campo mt-0.5 py-1.5" inputmode="decimal" placeholder="0,00"
                               value="{{ $item->unit_price !== null ? number_format((float) $item->unit_price, 2, ',', '.') : '' }}">
                    </label>
                </div>
                <p class="aviso-preco mt-1 hidden pl-9 text-xs font-medium"></p>
                <p class="erro-item mt-1 hidden pl-9 text-xs text-red-600"></p>
                <span class="hidden" data-ultimo="{{ $ultimo ?? '' }}"></span>
            </li>
        @endforeach
    </ul>

    {{-- Finalizar --}}
    <form method="POST" action="{{ route('compras.listas.finalizar', $list) }}" class="cartao mt-6 space-y-4">
        @csrf
        <h2 class="font-semibold text-slate-900">Finalizar compra</h2>
        @error('finish') <p class="erro">{{ $message }}</p> @enderror
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <x-input name="store_name" label="Estabelecimento" :value="$list->store?->name" list="lojas" placeholder="Ex.: Assaí" maxlength="80" />
                <datalist id="lojas">@foreach ($stores as $s)<option value="{{ $s->name }}">@endforeach</datalist>
            </div>
            <x-select name="store_type" label="Tipo" :options="\App\Models\Store::TYPES" value="supermercado" />
        </div>
        <x-input name="purchased_at" label="Data da compra" type="date" :value="now()->format('Y-m-d')" max="{{ now()->format('Y-m-d') }}" />
        <p class="text-sm text-slate-600">
            Itens marcados entram no estoque. Itens marcados sem preço contam no estoque, mas não na despesa.
            O que não foi marcado vai para uma nova lista.
        </p>
        <button class="botao w-full">Finalizar e atualizar estoque</button>
    </form>

    <script>
        (() => {
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const lista = document.getElementById('itens');
            const base = lista.dataset.urlBase;
            const painel = document.getElementById('painel-total');
            const limite = parseFloat(painel.dataset.limite);
            const restanteMes = parseFloat(painel.dataset.restanteMes);
            const brl = (v) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
            const num = (t) => {
                if (!t) return null;
                let s = String(t).replace(/[^\d,.\-]/g, '');
                if (s.includes(',')) s = s.replace(/\./g, '').replace(',', '.');
                const n = parseFloat(s);
                return isNaN(n) ? null : n;
            };

            function recalcular() {
                let total = 0, marcados = 0;
                lista.querySelectorAll('.item').forEach((li) => {
                    const q = num(li.querySelector('.quantidade').value) || 0;
                    const p = num(li.querySelector('.preco').value);
                    const linha = p !== null ? Math.round(p * q * 100) / 100 : null;
                    li.querySelector('.linha').textContent = linha !== null ? brl(linha) : '';
                    if (li.querySelector('.marcar').checked) {
                        marcados++;
                        if (linha !== null) total += linha;
                    }
                    const ultimo = parseFloat(li.querySelector('[data-ultimo]').dataset.ultimo);
                    const aviso = li.querySelector('.aviso-preco');
                    if (p !== null && !isNaN(ultimo) && ultimo > 0 && Math.abs(p - ultimo) >= 0.01) {
                        const dif = ((p - ultimo) / ultimo) * 100;
                        aviso.textContent = (dif > 0 ? 'Mais caro' : 'Mais barato') + ' que da última vez (' + (dif > 0 ? '+' : '') + dif.toFixed(0) + '%)';
                        aviso.className = 'aviso-preco mt-1 pl-9 text-xs font-medium ' + (dif > 0 ? 'text-amber-700' : 'text-marca-700');
                    } else {
                        aviso.className = 'aviso-preco mt-1 hidden pl-9 text-xs font-medium';
                    }
                });
                total = Math.round(total * 100) / 100;
                document.getElementById('total').textContent = brl(total);
                document.getElementById('contagem').textContent = marcados;

                const alerta = document.getElementById('alerta');
                let msg = '';
                if (!isNaN(limite) && total > limite) msg = 'Orçamento da lista excedido em ' + brl(total - limite) + '.';
                else if (!isNaN(restanteMes) && total > restanteMes) msg = 'Esta compra passa o orçamento do mês em ' + brl(total - restanteMes) + '.';
                alerta.textContent = msg;
                alerta.classList.toggle('hidden', !msg);
                if (msg && navigator.vibrate && !alerta.dataset.vibrou) { navigator.vibrate(200); alerta.dataset.vibrou = '1'; }
                if (!msg) delete alerta.dataset.vibrou;
            }

            async function salvar(li, dados) {
                const erro = li.querySelector('.erro-item');
                try {
                    const res = await fetch(base + '/' + li.dataset.id, {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify(dados),
                    });
                    if (!res.ok) throw new Error();
                    erro.classList.add('hidden');
                } catch {
                    erro.textContent = 'Não foi possível salvar. Verifique a conexão; tentaremos de novo na próxima alteração.';
                    erro.classList.remove('hidden');
                }
            }

            lista.addEventListener('change', (e) => {
                const li = e.target.closest('.item');
                if (!li) return;
                if (e.target.classList.contains('marcar')) {
                    const ok = e.target.checked;
                    li.classList.toggle('bg-marca-50', ok);
                    li.classList.toggle('border-marca-300', ok);
                    const nome = li.querySelector('.nome');
                    nome.classList.toggle('line-through', ok);
                    nome.classList.toggle('text-slate-500', ok);
                    nome.classList.toggle('text-slate-900', !ok);
                    salvar(li, { checked: ok });
                } else if (e.target.classList.contains('quantidade')) {
                    salvar(li, { quantity: e.target.value });
                } else if (e.target.classList.contains('preco')) {
                    if (e.target.value && !li.querySelector('.marcar').checked) {
                        li.querySelector('.marcar').checked = true;
                        li.querySelector('.marcar').dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    salvar(li, { unit_price: e.target.value });
                }
                recalcular();
            });
            lista.addEventListener('input', recalcular);
            recalcular();

            // Produto achado pelo código: leva até ele e já abre o campo do preço.
            const destaque = lista.querySelector('[data-destaque]');
            if (destaque) {
                destaque.scrollIntoView({ block: 'center' });
                const preco = destaque.querySelector('.preco');
                preco.focus({ preventScroll: true });
                preco.select();
            }
        })();
    </script>
</x-layouts.app>
