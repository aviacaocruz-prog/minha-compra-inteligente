/*
 * Reduz as fotos no próprio celular antes de enviar, para o envio ficar rápido.
 * Vale para todo <input type="file"> que aceite imagens. O tamanho máximo do
 * maior lado pode ser ajustado com data-reduzir="1200" (padrão 1600).
 * Se algo falhar, a foto original segue normalmente (o servidor também reduz).
 */
const LIMITE_BYTES = 500 * 1024;

async function carregar(arquivo) {
    if ('createImageBitmap' in window) {
        try {
            return await createImageBitmap(arquivo, { imageOrientation: 'from-image' });
        } catch {
            // alguns navegadores não aceitam a opção; tenta pelo <img>
        }
    }
    const url = URL.createObjectURL(arquivo);
    try {
        const img = new Image();
        img.src = url;
        await img.decode();
        return img;
    } finally {
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
}

async function reduzir(arquivo, lado) {
    const imagem = await carregar(arquivo);
    const largura = imagem.width;
    const altura = imagem.height;
    const escala = Math.min(1, lado / Math.max(largura, altura));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(largura * escala);
    canvas.height = Math.round(altura * escala);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(imagem, 0, 0, canvas.width, canvas.height);
    imagem.close?.();

    const blob = await new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', 0.82));
    if (!blob || blob.size >= arquivo.size) return arquivo;
    const nome = arquivo.name.replace(/\.[^.]+$/, '') + '.jpg';
    return new File([blob], nome, { type: 'image/jpeg', lastModified: Date.now() });
}

document.addEventListener('change', async (evento) => {
    const campo = evento.target;
    if (!(campo instanceof HTMLInputElement) || campo.type !== 'file' || campo.dataset.reduzindo) return;
    const arquivos = [...(campo.files || [])];
    const precisa = arquivos.some((a) => a.type.startsWith('image/') && a.type !== 'image/gif' && a.size > LIMITE_BYTES);
    if (!precisa || typeof DataTransfer === 'undefined') return;

    const lado = Number(campo.dataset.reduzir) || 1600;
    const botoes = campo.form ? [...campo.form.querySelectorAll('button:not([type="button"])')] : [];
    botoes.forEach((b) => (b.disabled = true));
    campo.dataset.reduzindo = '1';

    try {
        const lista = new DataTransfer();
        for (const arquivo of arquivos) {
            let final = arquivo;
            if (arquivo.type.startsWith('image/') && arquivo.size > LIMITE_BYTES) {
                try {
                    final = await reduzir(arquivo, lado);
                } catch {
                    final = arquivo;
                }
            }
            lista.items.add(final);
        }
        campo.files = lista.files;
    } catch {
        // mantém os arquivos originais
    } finally {
        delete campo.dataset.reduzindo;
        botoes.forEach((b) => (b.disabled = false));
    }
});
