/*
 * Leitor de código de barras e QR Code pela câmera.
 * Uso: <button data-scanner="#campo" data-scanner-modo="barras|qr" data-scanner-enviar="1">
 * Ao ler, preenche o campo indicado e, se pedido, envia o formulário dele.
 *
 * Usa o leitor nativo do navegador quando existe (Chrome no Android, que é rápido
 * e lê bem) e, senão, a biblioteca ZXing. Também dá para ler a partir de uma foto,
 * o que costuma resolver quando a câmera ao vivo não foca (comum no iPhone).
 */
import { BrowserMultiFormatReader } from '@zxing/browser';
import { BarcodeFormat, DecodeHintType } from '@zxing/library';

const FORMATOS = {
    barras: [BarcodeFormat.EAN_13, BarcodeFormat.EAN_8, BarcodeFormat.UPC_A, BarcodeFormat.UPC_E, BarcodeFormat.CODE_128],
    qr: [BarcodeFormat.QR_CODE],
};
const FORMATOS_NATIVOS = {
    barras: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128'],
    qr: ['qr_code'],
};
const CAMERA = {
    audio: false,
    video: {
        facingMode: { ideal: 'environment' },
        width: { ideal: 1920 },
        height: { ideal: 1080 },
    },
};

let sessao = null;

function encerrar(s) {
    s.ativo = false;
    s.controlesZxing?.stop();
    s.stream?.getTracks().forEach((t) => t.stop());
}

function parar() {
    if (!sessao) return;
    encerrar(sessao);
    sessao = null;
}

function fechar(modal) {
    parar();
    modal.remove();
    document.body.classList.remove('overflow-hidden');
}

async function detectorNativo(modo) {
    if (!('BarcodeDetector' in window)) return null;
    try {
        const suportados = await window.BarcodeDetector.getSupportedFormats();
        const formatos = FORMATOS_NATIVOS[modo].filter((f) => suportados.includes(f));
        return formatos.length ? new window.BarcodeDetector({ formats: formatos }) : null;
    } catch {
        return null;
    }
}

function leitorZxing(modo) {
    const hints = new Map([
        [DecodeHintType.POSSIBLE_FORMATS, FORMATOS[modo]],
        [DecodeHintType.TRY_HARDER, true],
    ]);
    return new BrowserMultiFormatReader(hints, { delayBetweenScanAttempts: 150 });
}

function mensagemDeErro(erro) {
    if (!window.isSecureContext) return 'A câmera só funciona com o site em https://.';
    switch (erro?.name) {
        case 'NotAllowedError':
        case 'SecurityError':
            return 'O navegador bloqueou a câmera. Toque no cadeado ao lado do endereço, permita a câmera e tente de novo. Ou use "Ler de uma foto".';
        case 'NotFoundError':
        case 'OverconstrainedError':
            return 'Não encontrei uma câmera neste aparelho. Use "Ler de uma foto" ou digite o código.';
        case 'NotReadableError':
            return 'A câmera está sendo usada por outro app. Feche-o e tente de novo.';
        default:
            return 'Não foi possível abrir a câmera. Use "Ler de uma foto" ou digite o código.';
    }
}

/** Melhora o foco e liga a lanterna se o usuário pedir. */
function ajustarCamera(track, botaoLanterna) {
    const caps = track.getCapabilities?.() ?? {};
    if (caps.focusMode?.includes('continuous')) {
        track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
    }
    if (caps.torch) {
        let ligada = false;
        botaoLanterna.classList.remove('hidden');
        botaoLanterna.addEventListener('click', () => {
            ligada = !ligada;
            track.applyConstraints({ advanced: [{ torch: ligada }] }).catch(() => {});
            botaoLanterna.textContent = ligada ? 'Apagar luz' : 'Acender luz';
        });
    }
}

async function lerDeFoto(arquivo, modo) {
    const nativo = await detectorNativo(modo);
    if (nativo) {
        try {
            const bitmap = await createImageBitmap(arquivo);
            const [achado] = await nativo.detect(bitmap);
            if (achado?.rawValue) return achado.rawValue;
        } catch {
            // tenta com a ZXing
        }
    }
    const url = URL.createObjectURL(arquivo);
    try {
        const resultado = await leitorZxing(modo).decodeFromImageUrl(url);
        return resultado.getText();
    } catch {
        return null;
    } finally {
        URL.revokeObjectURL(url);
    }
}

async function abrir(botao) {
    parar();
    const modo = botao.dataset.scannerModo === 'qr' ? 'qr' : 'barras';
    const campo = document.querySelector(botao.dataset.scanner);

    const modal = document.createElement('div');
    modal.className = 'fixed inset-0 z-50 flex flex-col overflow-y-auto bg-black/90 p-4 text-white';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-label', modo === 'qr' ? 'Ler QR Code' : 'Ler código de barras');
    modal.innerHTML = `
        <div class="mx-auto flex w-full max-w-md items-center justify-between gap-3">
            <p class="font-semibold">${modo === 'qr' ? 'Aponte para o QR Code do cupom' : 'Aponte para o código de barras'}</p>
            <button type="button" data-fechar class="rounded-lg px-3 py-1.5 text-sm font-semibold ring-1 ring-white/40">Fechar</button>
        </div>
        <div class="relative mx-auto mt-4 w-full max-w-md overflow-hidden rounded-2xl bg-black">
            <video class="aspect-[3/4] w-full object-cover" muted playsinline autoplay></video>
            <div class="pointer-events-none absolute inset-x-6 ${modo === 'qr' ? 'inset-y-16' : 'top-1/2 h-28 -translate-y-1/2'} rounded-xl border-2 border-emerald-400"></div>
        </div>
        <p data-status class="mx-auto mt-3 max-w-md text-center text-sm text-white/80">Abrindo a câmera...</p>
        <p class="mx-auto mt-1 max-w-md text-center text-xs text-white/60">${modo === 'qr' ? '' : 'Deixe o código reto, a um palmo de distância, com boa luz.'}</p>
        <div class="mx-auto mt-4 flex w-full max-w-md flex-wrap justify-center gap-2">
            <button type="button" data-lanterna class="hidden rounded-lg px-3 py-2 text-sm font-semibold ring-1 ring-white/40">Acender luz</button>
            <label class="cursor-pointer rounded-lg bg-white px-3 py-2 text-sm font-semibold text-slate-900">
                Ler de uma foto
                <input type="file" accept="image/*" capture="environment" class="sr-only" data-foto>
            </label>
        </div>`;
    document.body.appendChild(modal);
    document.body.classList.add('overflow-hidden');
    modal.querySelector('[data-fechar]').addEventListener('click', () => fechar(modal));

    const status = modal.querySelector('[data-status]');
    const video = modal.querySelector('video');

    const concluir = (texto) => {
        texto = String(texto || '').trim();
        if (!texto) return;
        if (navigator.vibrate) navigator.vibrate(80);
        fechar(modal);
        if (campo) {
            campo.value = texto;
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.dispatchEvent(new Event('change', { bubbles: true }));
            if (botao.dataset.scannerEnviar) campo.form?.requestSubmit();
        }
    };

    modal.querySelector('[data-foto]').addEventListener('change', async (e) => {
        const arquivo = e.target.files?.[0];
        if (!arquivo) return;
        status.textContent = 'Lendo a foto...';
        const texto = await lerDeFoto(arquivo, modo);
        if (texto) {
            concluir(texto);
        } else {
            status.textContent = 'Não consegui ler o código nesta foto. Tente de mais perto, com o código reto e nítido.';
            e.target.value = '';
        }
    });

    const minhaSessao = { ativo: true };
    sessao = minhaSessao;

    try {
        const nativo = await detectorNativo(modo);
        if (nativo) {
            const stream = await navigator.mediaDevices.getUserMedia(CAMERA);
            minhaSessao.stream = stream;
            if (!minhaSessao.ativo) return encerrar(minhaSessao);
            video.srcObject = stream;
            await video.play().catch(() => {});
            ajustarCamera(stream.getVideoTracks()[0], modal.querySelector('[data-lanterna]'));
            status.textContent = 'Procurando...';

            const procurar = async () => {
                if (!minhaSessao.ativo) return;
                try {
                    if (video.readyState >= 2) {
                        const [achado] = await nativo.detect(video);
                        if (achado?.rawValue) return concluir(achado.rawValue);
                    }
                } catch {
                    // quadro ruim, tenta o próximo
                }
                setTimeout(procurar, 120);
            };
            procurar();
            return;
        }

        minhaSessao.controlesZxing = await leitorZxing(modo).decodeFromConstraints(CAMERA, video, (resultado) => {
            if (resultado && minhaSessao.ativo) concluir(resultado.getText());
        });
        if (!minhaSessao.ativo) return encerrar(minhaSessao);
        const track = video.srcObject?.getVideoTracks?.()[0];
        if (track) ajustarCamera(track, modal.querySelector('[data-lanterna]'));
        status.textContent = 'Procurando...';
    } catch (erro) {
        status.textContent = mensagemDeErro(erro);
    }
}

document.addEventListener('click', (e) => {
    const botao = e.target.closest('[data-scanner]');
    if (botao) {
        e.preventDefault();
        abrir(botao);
    }
});
