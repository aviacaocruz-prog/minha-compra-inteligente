<x-layouts.app title="Cupom fiscal">
    <a href="{{ route('compras') }}" class="text-sm font-medium text-marca-700 hover:underline">← Compras</a>
    <h1 class="mt-2 text-2xl font-bold text-slate-900">Lançar cupom fiscal</h1>
    <p class="mt-1 mb-5 text-sm text-slate-600">Leia o QR Code da NFC-e. Os itens aparecem para você conferir antes de entrar no estoque e nas despesas.</p>

    <div class="grid gap-5 lg:grid-cols-2">
        <form method="POST" action="{{ route('compras.cupom.ler') }}" class="cartao space-y-4">
            @csrf
            <div class="flex flex-col items-center gap-3 rounded-xl bg-marca-50 px-4 py-6 text-center">
                <span class="flex size-14 items-center justify-center rounded-2xl bg-white text-marca-600 ring-1 ring-marca-200">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/></svg>
                </span>
                <x-scan-button target="#url" mode="qr" :submit="true" label="Ler QR Code com a câmera" class="botao border-0 bg-marca-600 text-white hover:bg-marca-700" />
                <p class="text-xs text-marca-800">O QR Code fica no fim do cupom, perto de "Consulte pela chave de acesso".</p>
            </div>
            <div>
                <label for="url" class="rotulo">Ou cole o endereço do QR Code</label>
                <input id="url" name="url" value="{{ old('url') }}" class="campo" placeholder="https://www.fazenda...gov.br/nfce/qrcode?p=..." inputmode="url" autocomplete="off">
                @error('url') <p class="erro">{{ $message }}</p> @enderror
            </div>
            <button class="botao w-full">Ler cupom</button>
        </form>

        <div class="space-y-5">
            <form method="POST" action="{{ route('compras.cupom.manual') }}" class="cartao">
                @csrf
                <h2 class="font-semibold text-slate-900">Sem QR Code?</h2>
                <p class="mt-1 text-sm text-slate-600">Lance os itens à mão, por exemplo de uma feira ou de um cupom antigo.</p>
                <button class="botao-secundario mt-3">Lançar manualmente</button>
            </form>
            <div class="cartao text-sm text-slate-600">
                <h2 class="font-semibold text-slate-900">Como funciona</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li>O app consulta a nota no site oficial da Secretaria da Fazenda do seu estado.</li>
                    <li>Você confere cada item e escolhe se ele entra na despensa.</li>
                    <li>O mesmo cupom não é lançado duas vezes.</li>
                    <li>Ler a foto de um cupom em papel (OCR) chega na próxima etapa.</li>
                </ul>
            </div>
        </div>
    </div>
</x-layouts.app>
