@php
    $data = !empty($rascunho['date']) ? \Illuminate\Support\Carbon::parse($rascunho['date']) : now();
    $linhas = old('items') ? collect(old('items')) : $itens->map(fn ($i) => [
        'incluir' => '1',
        'name' => $i['name'],
        'quantity' => qtd($i['quantity']),
        'unit' => $i['unit'],
        'unit_price' => number_format($i['unit_price'], 2, ',', '.'),
        'destino' => $i['match'] ? (string) $i['match'] : 'novo',
        'local' => 'despensa',
        'code' => \App\Models\Product::gtin($i['code'] ?? null),
    ]);
    // Linhas em branco para lançar à mão.
    $extras = $linhas->isEmpty() ? 5 : 2;
    for ($k = 0; $k < $extras; $k++) {
        $linhas->push(['incluir' => '', 'name' => '', 'quantity' => '1', 'unit' => 'un', 'unit_price' => '', 'destino' => 'novo', 'local' => 'despensa']);
    }
@endphp
<x-layouts.app title="Revisar cupom">
    <a href="{{ route('compras.cupom') }}" class="text-sm font-medium text-marca-700 hover:underline">← Cupom fiscal</a>
    <h1 class="mt-2 text-2xl font-bold text-slate-900">Conferir itens</h1>
    <p class="mt-1 mb-5 text-sm text-slate-600">Nada é salvo até você confirmar. Desmarque o que não quer lançar e ajuste o que precisar.</p>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('compras.cupom.salvar') }}" id="form-cupom">
        @csrf
        <section class="cartao mb-4 grid gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <x-input name="store_name" label="Estabelecimento" :value="$rascunho['store']" list="lojas" maxlength="80" />
                <datalist id="lojas">@foreach ($lojas as $l)<option value="{{ $l }}">@endforeach</datalist>
                @if (!empty($rascunho['cnpj']))<p class="mt-1 text-xs text-slate-500">CNPJ {{ $rascunho['cnpj'] }}</p>@endif
            </div>
            <x-input name="purchased_at" label="Data" type="date" :value="$data->format('Y-m-d')" max="{{ now()->format('Y-m-d') }}" required />
        </section>

        <ul class="space-y-3" id="linhas">
            @foreach ($linhas as $i => $l)
                <li class="linha cartao p-3 sm:p-4">
                    <div class="flex items-start gap-3">
                        <input type="checkbox" name="items[{{ $i }}][incluir]" value="1" class="incluir mt-3 size-5 shrink-0 accent-marca-600" @checked(!empty($l['incluir'])) aria-label="Incluir item">
                        <div class="grid min-w-0 flex-1 gap-2 sm:grid-cols-[1fr_5rem_5.5rem_7rem]">
                            <input name="items[{{ $i }}][name]" value="{{ $l['name'] }}" class="campo py-2" placeholder="Nome do item" maxlength="120" aria-label="Nome">
                            @if (!empty($l['code']))<input type="hidden" name="items[{{ $i }}][code]" value="{{ $l['code'] }}">@endif
                            <input name="items[{{ $i }}][quantity]" value="{{ $l['quantity'] }}" class="qtd campo py-2" inputmode="decimal" aria-label="Quantidade">
                            <select name="items[{{ $i }}][unit]" class="campo py-2" aria-label="Unidade">
                                @foreach (\App\Models\Product::UNITS as $u => $r)<option value="{{ $u }}" @selected(($l['unit'] ?? 'un') === $u)>{{ $u }}</option>@endforeach
                            </select>
                            <input name="items[{{ $i }}][unit_price]" value="{{ $l['unit_price'] }}" class="preco campo py-2" inputmode="decimal" placeholder="Preço unit." aria-label="Preço unitário">
                            <div class="flex flex-wrap items-center gap-2 sm:col-span-4">
                                @if (!empty($l['code']))<span class="w-full text-xs text-slate-500">Código de barras: {{ $l['code'] }}</span>@endif
                                <label class="text-xs text-slate-500" for="destino-{{ $i }}">Na despensa:</label>
                                <select id="destino-{{ $i }}" name="items[{{ $i }}][destino]" class="destino campo w-auto min-w-0 flex-1 py-1.5 text-sm">
                                    <option value="novo" @selected(($l['destino'] ?? '') === 'novo')>Criar produto novo</option>
                                    <option value="despesa" @selected(($l['destino'] ?? '') === 'despesa')>Só despesa (não entra no estoque)</option>
                                    @if ($produtos->isNotEmpty())
                                        <optgroup label="Somar a um produto que já existe">
                                            @foreach ($produtos as $p)<option value="{{ $p->id }}" @selected((string) ($l['destino'] ?? '') === (string) $p->id)>{{ $p->name }}</option>@endforeach
                                        </optgroup>
                                    @endif
                                </select>
                                <select name="items[{{ $i }}][local]" class="local campo w-auto py-1.5 text-sm {{ ($l['destino'] ?? '') === 'novo' ? '' : 'hidden' }}" aria-label="Local">
                                    @foreach (\App\Models\Product::LOCATIONS as $k => $v)<option value="{{ $k }}" @selected(($l['local'] ?? $localPadrao) === $k)>{{ $v }}</option>@endforeach
                                </select>
                                <span class="total-linha ml-auto text-sm font-semibold text-slate-900 tabular-nums"></span>
                            </div>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        <section class="cartao sticky bottom-[calc(4.5rem+env(safe-area-inset-bottom))] mt-4 flex flex-wrap items-center justify-between gap-3 lg:bottom-4">
            <div>
                <p class="text-xs text-slate-500">Total dos itens marcados</p>
                <p id="total" class="text-2xl font-bold text-slate-900 tabular-nums">R$ 0,00</p>
                @if (!empty($rascunho['total']))
                    <p id="total-nota" class="text-xs text-slate-500" data-valor="{{ $rascunho['total'] }}">Total da nota: {{ brl($rascunho['total']) }}<span id="diferenca"></span></p>
                @endif
            </div>
            <div class="flex gap-2">
                <button form="form-descartar" class="botao-secundario">Descartar</button>
                <button class="botao">Salvar cupom</button>
            </div>
        </section>
    </form>
    <form method="POST" action="{{ route('compras.cupom.descartar') }}" id="form-descartar">@csrf</form>

    <script>
        (() => {
            const brl = (v) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
            const num = (t) => { let s = String(t || '').replace(/[^\d,.\-]/g, ''); if (s.includes(',')) s = s.replace(/\./g, '').replace(',', '.'); const n = parseFloat(s); return isNaN(n) ? null : n; };
            function recalcular() {
                let total = 0;
                document.querySelectorAll('.linha').forEach((li) => {
                    const q = num(li.querySelector('.qtd').value), p = num(li.querySelector('.preco').value);
                    const t = q !== null && p !== null ? Math.round(q * p * 100) / 100 : null;
                    li.querySelector('.total-linha').textContent = t !== null ? brl(t) : '';
                    const ativo = li.querySelector('.incluir').checked;
                    li.classList.toggle('opacity-50', !ativo);
                    if (ativo && t !== null) total += t;
                    li.querySelector('.local').classList.toggle('hidden', li.querySelector('.destino').value !== 'novo');
                });
                total = Math.round(total * 100) / 100;
                document.getElementById('total').textContent = brl(total);
                const nota = document.getElementById('total-nota');
                if (nota) {
                    const dif = Math.round((total - parseFloat(nota.dataset.valor)) * 100) / 100;
                    document.getElementById('diferenca').textContent = Math.abs(dif) >= 0.01 ? ' · diferença de ' + brl(dif) + ' (descontos ou itens desmarcados)' : ' · confere';
                }
            }
            document.getElementById('linhas').addEventListener('input', (e) => {
                const li = e.target.closest('.linha');
                if (li && e.target.name?.endsWith('[name]') && e.target.value.trim()) li.querySelector('.incluir').checked = true;
                recalcular();
            });
            document.getElementById('linhas').addEventListener('change', recalcular);
            recalcular();
        })();
    </script>
</x-layouts.app>
