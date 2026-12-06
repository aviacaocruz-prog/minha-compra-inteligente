<x-layouts.app title="Cupom fiscal">
    <a href="{{ route('compras') }}" class="text-sm font-medium text-marca-700 hover:underline">← Compras</a>
    <h1 class="mt-2 text-2xl font-bold text-slate-900">Lançar cupom fiscal</h1>
    <p class="mt-1 mb-5 text-sm text-slate-600">Leia o QR Code da NFC-e. Os itens aparecem para você conferir antes de entrar no estoque e nas despesas.</p>

    @if ($colarUrl)
        <div class="cartao mb-5 space-y-3 ring-2 ring-marca-300">
            <h2 class="font-semibold text-slate-900">Esta nota precisa de você por um minuto</h2>
            <ol class="list-decimal space-y-1 pl-5 text-sm text-slate-700">
                <li>Toque em <strong>Abrir a nota</strong>. O site da Fazenda abre em outra aba.</li>
                <li>Marque <strong>"Não sou um robô"</strong> e toque em <strong>Visualizar</strong>.</li>
                <li>Com os produtos na tela, segure o dedo no texto, toque em <strong>Selecionar tudo</strong> e depois em <strong>Copiar</strong>.</li>
                <li>Volte para esta aba, cole na caixa abaixo e toque em <strong>Ler texto da nota</strong>.</li>
            </ol>
            <a href="{{ $colarUrl }}" target="_blank" rel="noopener noreferrer" class="botao inline-flex">Abrir a nota</a>
            <form method="POST" action="{{ route('compras.cupom.colar') }}" class="space-y-3" data-enviando="Lendo os itens…">
                @csrf
                <label for="texto" class="rotulo">Texto da nota</label>
                <textarea id="texto" name="texto" rows="6" class="campo" placeholder="Cole aqui o texto copiado da página da nota">{{ old('texto') }}</textarea>
                @error('texto') <p class="erro">{{ $message }}</p> @enderror
                <button class="botao w-full">Ler texto da nota</button>
            </form>
        </div>
    @endif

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
            <form method="POST" action="{{ route('compras.cupom.foto') }}" enctype="multipart/form-data" class="cartao" data-enviando="Lendo a foto, pode levar até um minuto…">
                @csrf
                <h2 class="font-semibold text-slate-900">Cupom sem QR Code ou de papel?</h2>
                @if ($iaAtiva)
                    <p class="mt-1 text-sm text-slate-600">Tire uma foto do cupom inteiro. A inteligência artificial transcreve os itens e você confere tudo antes de salvar.</p>
                    <label for="foto" class="rotulo mt-3">Foto do cupom</label>
                    <input id="foto" name="foto" type="file" data-reduzir="2000" accept="image/jpeg,image/png,image/webp,application/pdf" capture="environment" class="campo py-2 file:mr-3 file:rounded-lg file:border-0 file:bg-marca-50 file:px-3 file:py-1.5 file:font-medium file:text-marca-700" required>
                    @error('foto') <p class="erro">{{ $message }}</p> @enderror
                    <button class="botao mt-3">Ler foto</button>
                @else
                    <p class="mt-1 text-sm text-slate-600">A leitura de fotos usa inteligência artificial e ainda não foi ativada neste app. Enquanto isso, lance os itens à mão.</p>
                @endif
            </form>
            @unless ($colarUrl)
                <details class="cartao" @if ($errors->has('texto')) open @endif>
                    <summary class="cursor-pointer font-semibold text-slate-900">Colar o texto da nota</summary>
                    <p class="mt-1 text-sm text-slate-600">Abriu a nota no site da Fazenda? Selecione tudo, copie e cole aqui.</p>
                    <form method="POST" action="{{ route('compras.cupom.colar') }}" class="mt-3 space-y-3" data-enviando="Lendo os itens…">
                        @csrf
                        <textarea name="texto" rows="5" class="campo" placeholder="Cole aqui o texto copiado da página da nota">{{ old('texto') }}</textarea>
                        @error('texto') <p class="erro">{{ $message }}</p> @enderror
                        <button class="botao-secundario">Ler texto da nota</button>
                    </form>
                </details>
            @endunless
            <form method="POST" action="{{ route('compras.cupom.manual') }}" class="cartao">
                @csrf
                <h2 class="font-semibold text-slate-900">Lançar à mão</h2>
                <p class="mt-1 text-sm text-slate-600">Para uma feira ou compra sem cupom.</p>
                <button class="botao-secundario mt-3">Lançar manualmente</button>
            </form>
            <div class="cartao text-sm text-slate-600">
                <h2 class="font-semibold text-slate-900">Como funciona</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li>O app consulta a nota no site oficial da Secretaria da Fazenda do seu estado.</li>
                    <li>Você confere cada item e escolhe se ele entra na despensa.</li>
                    <li>O mesmo cupom não é lançado duas vezes.</li>
                    <li>Fotos de cupom não ficam guardadas: são usadas só para a leitura.</li>
                </ul>
            </div>
        </div>
    </div>
</x-layouts.app>
