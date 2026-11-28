@php
    $responsavel = config('app.responsavel') ?: 'o responsável pelo Minha Compra Inteligente';
    $contato = config('app.contato');
@endphp
<x-layouts.legal title="Política de privacidade">
    <p class="mt-1 text-sm text-slate-500">Última atualização: 28/11/2026</p>

    <p>Esta política explica quais dados o Minha Compra Inteligente usa, para quê e quais são os seus direitos, conforme a Lei Geral de Proteção de Dados (Lei 13.709/2018). O controlador dos dados é {{ $responsavel }}.</p>

    <h2>1. Dados que coletamos</h2>
    <ul>
        <li><strong>Conta:</strong> nome, e-mail e senha (guardada só de forma criptografada).</li>
        <li><strong>Dados da casa:</strong> produtos da despensa, listas, compras, preços pagos, estabelecimentos, ofertas e receitas que você ou sua família registram.</li>
        <li><strong>Cupons fiscais:</strong> ao ler o QR Code de uma NFC-e, o app consulta a nota no site oficial da Secretaria da Fazenda e guarda a chave de acesso, a loja, a data e os itens.</li>
        <li><strong>Fotos e arquivos:</strong> fotos de cupons e encartes são usadas só para a leitura e não ficam guardadas. Fotos de produtos que você cadastrar ficam guardadas até você removê-las.</li>
        <li><strong>Dados técnicos:</strong> registros de acesso exigidos pelo Marco Civil da Internet e um cookie de sessão necessário para manter você conectado. Não usamos cookies de publicidade.</li>
    </ul>

    <h2>2. Para que usamos</h2>
    <ul>
        <li>Prestar o serviço: controlar estoque, montar listas, registrar despesas e comparar preços (base legal: execução de contrato).</li>
        <li>Enviar avisos dentro do app, como produtos acabando, vencendo ou promoções abaixo do que você costuma pagar.</li>
        <li>Manter o app seguro e cumprir obrigações legais.</li>
    </ul>
    <p>Não vendemos seus dados e não os usamos para publicidade.</p>

    <h2>3. Com quem compartilhamos</h2>
    <ul>
        <li><strong>Sua família no app:</strong> os dados da casa são vistos por todos os membros da família que você criou ou em que entrou.</li>
        <li><strong>Inteligência artificial:</strong> quando você pede a leitura de uma foto de cupom, de um encarte ou sugestões de receitas, o conteúdo é enviado à Anthropic (Claude), que o processa em nosso nome e não o usa para treinar modelos.</li>
        <li><strong>Hospedagem:</strong> os dados ficam em servidores contratados para rodar o app.</li>
        <li><strong>Autoridades:</strong> somente quando exigido por lei ou ordem judicial.</li>
    </ul>

    <h2>4. Por quanto tempo guardamos</h2>
    <p>Enquanto sua conta existir. Ao excluir a conta, seus dados pessoais são apagados e as famílias que você administra são excluídas com tudo o que foi registrado nelas. Cópias de segurança da hospedagem são apagadas no ciclo normal de rotação. Registros de acesso são mantidos pelo prazo exigido em lei.</p>

    <h2>5. Seus direitos</h2>
    <p>Você pode, a qualquer momento:</p>
    <ul>
        <li>Ver e corrigir seus dados em <strong>Perfil</strong>.</li>
        <li>Baixar uma cópia de todos os dados da família em <strong>Perfil › Backup e privacidade</strong> (portabilidade).</li>
        <li>Excluir sua conta em <strong>Perfil › Conta</strong>.</li>
        <li>Pedir informações sobre o uso dos seus dados ou revogar consentimentos{{ $contato ? ' pelo contato '.$contato : ' pelo contato do responsável pelo app' }}.</li>
    </ul>

    <h2>6. Segurança</h2>
    <p>Usamos conexão criptografada (HTTPS), senhas com hash, separação dos dados por família e limite de tentativas de login. Nenhum sistema é totalmente imune a falhas; se houver um incidente relevante, avisaremos os afetados e a ANPD.</p>

    <h2>7. Crianças</h2>
    <p>O app é destinado a maiores de 18 anos. Menores podem usar a conta da família sob responsabilidade dos pais ou responsáveis.</p>

    <h2>8. Mudanças nesta política</h2>
    <p>Se mudarmos algo importante, avisaremos dentro do app antes de a mudança valer.</p>

    <h2>9. Contato</h2>
    <p>{{ $contato ? 'Dúvidas e pedidos sobre seus dados: '.$contato.'.' : 'Dúvidas e pedidos sobre seus dados podem ser enviados ao responsável pelo app.' }}</p>
</x-layouts.legal>
