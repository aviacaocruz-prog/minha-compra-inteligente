// Registra o service worker para o app funcionar como PWA (instalável e com página offline).
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

// Botão "Instalar app": aparece quando o navegador permite instalar o PWA.
let pedidoInstalacao = null;

window.addEventListener('beforeinstallprompt', (evento) => {
    evento.preventDefault();
    pedidoInstalacao = evento;
    document.querySelectorAll('[data-instalar]').forEach((el) => el.classList.remove('hidden'));
});

document.addEventListener('click', async (evento) => {
    const botaoInstalar = evento.target.closest('[data-instalar]');
    if (botaoInstalar && pedidoInstalacao) {
        pedidoInstalacao.prompt();
        await pedidoInstalacao.userChoice;
        pedidoInstalacao = null;
        botaoInstalar.classList.add('hidden');
    }

    const botaoCopiar = evento.target.closest('[data-copiar]');
    if (botaoCopiar) {
        const texto = botaoCopiar.dataset.copiar;
        try {
            await navigator.clipboard.writeText(texto);
            const original = botaoCopiar.dataset.rotulo || botaoCopiar.textContent;
            botaoCopiar.dataset.rotulo = original;
            botaoCopiar.textContent = 'Copiado!';
            setTimeout(() => (botaoCopiar.textContent = original), 2000);
        } catch {
            window.prompt('Copie o texto abaixo:', texto);
        }
    }

    const botaoCompartilhar = evento.target.closest('[data-compartilhar]');
    if (botaoCompartilhar && navigator.share) {
        navigator.share({
            title: 'Minha Compra Inteligente',
            text: botaoCompartilhar.dataset.texto,
            url: botaoCompartilhar.dataset.compartilhar,
        }).catch(() => {});
    }
});

// Mostra o botão de compartilhar só onde o navegador oferece compartilhamento nativo.
document.addEventListener('DOMContentLoaded', () => {
    if (navigator.share) {
        document.querySelectorAll('[data-compartilhar]').forEach((el) => el.classList.remove('hidden'));
    }
});

// Formulários demorados (leitura por IA): evita envio duplo e mostra que está processando.
document.addEventListener('submit', (evento) => {
    const form = evento.target;
    if (!form.matches('[data-enviando]')) return;
    const botao = form.querySelector('button:not([type="button"])');
    if (form.dataset.enviado) {
        evento.preventDefault();
        return;
    }
    form.dataset.enviado = '1';
    if (botao) {
        botao.disabled = true;
        botao.textContent = form.dataset.enviando;
    }
});
import './fotos';

// Leitor de código de barras USB (age como teclado e aperta Enter no fim):
// nos campos marcados, o Enter só pula para o próximo campo em vez de salvar.
document.addEventListener('keydown', (evento) => {
    const campo = evento.target;
    if (evento.key !== 'Enter' || !campo.matches?.('[data-leitor-usb]')) return;
    evento.preventDefault();
    const campos = [...(campo.form?.elements || [])].filter(
        (el) => !el.disabled && el.type !== 'hidden' && el.offsetParent !== null && ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName),
    );
    campos[campos.indexOf(campo) + 1]?.focus();
});
