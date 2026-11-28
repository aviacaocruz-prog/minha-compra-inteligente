/*
 * Leitor de código de barras e QR Code pela câmera.
 * Uso: <button data-scanner="#campo" data-scanner-modo="barras|qr" data-scanner-enviar="1">
 * Ao ler, preenche o campo indicado e, se pedido, envia o formulário dele.
 */
import { BrowserMultiFormatReader } from '@zxing/browser';
import { BarcodeFormat, DecodeHintType } from '@zxing/library';

const FORMATOS = {
    barras: [BarcodeFormat.EAN_13, BarcodeFormat.EAN_8, BarcodeFormat.UPC_A, BarcodeFormat.UPC_E, BarcodeFormat.CODE_128],
    qr: [BarcodeFormat.QR_CODE],
};

let controles = null;

function fechar(modal) {
    controles?.stop();
    controles = null;
    modal.remove();
    document.body.classList.remove('overflow-hidden');
}

async function abrir(botao) {
    const modo = botao.dataset.scannerModo === 'qr' ? 'qr' : 'barras';
    const campo = document.querySelector(botao.dataset.scanner);

    const modal = document.createElement('div');
    modal.className = 'fixed inset-0 z-50 flex flex-col bg-black/90 p-4 text-white';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-label', modo === 'qr' ? 'Ler QR Code' : 'Ler código de barras');
    modal.innerHTML = `
        <div class="mx-auto flex w-full max-w-md items-center justify-between">
            <p class="font-semibold">${modo === 'qr' ? 'Aponte para o QR Code do cupom' : 'Aponte para o código de barras'}</p>
            <button type="button" data-fechar class="rounded-lg px-3 py-1.5 text-sm font-semibold ring-1 ring-white/40">Fechar</button>
        </div>
        <div class="relative mx-auto mt-4 w-full max-w-md overflow-hidden rounded-2xl bg-black">
            <video class="aspect-[3/4] w-full object-cover" muted playsinline></video>
            <div class="pointer-events-none absolute inset-x-8 ${modo === 'qr' ? 'inset-y-16' : 'top-1/2 h-24 -translate-y-1/2'} rounded-xl border-2 border-emerald-400"></div>
        </div>
        <p data-status class="mx-auto mt-3 max-w-md text-center text-sm text-white/80">Abrindo a câmera...</p>`;
    document.body.appendChild(modal);
    document.body.classList.add('overflow-hidden');
    modal.querySelector('[data-fechar]').addEventListener('click', () => fechar(modal));

    const status = modal.querySelector('[data-status]');
    const hints = new Map([[DecodeHintType.POSSIBLE_FORMATS, FORMATOS[modo]]]);
    const leitor = new BrowserMultiFormatReader(hints);

    try {
        controles = await leitor.decodeFromConstraints(
            { video: { facingMode: { ideal: 'environment' } } },
            modal.querySelector('video'),
            (resultado) => {
                if (!resultado) return;
                const texto = resultado.getText();
                if (navigator.vibrate) navigator.vibrate(80);
                fechar(modal);
                if (campo) {
                    campo.value = texto;
                    campo.dispatchEvent(new Event('input', { bubbles: true }));
                    campo.dispatchEvent(new Event('change', { bubbles: true }));
                    if (botao.dataset.scannerEnviar) campo.form?.requestSubmit();
                }
            }
        );
        status.textContent = 'Procurando...';
    } catch (erro) {
        status.textContent = window.isSecureContext
            ? 'Não foi possível abrir a câmera. Verifique se o navegador tem permissão para usá-la.'
            : 'A câmera só funciona com o site em https://.';
    }
}

document.addEventListener('click', (e) => {
    const botao = e.target.closest('[data-scanner]');
    if (botao) {
        e.preventDefault();
        abrir(botao);
    }
});
