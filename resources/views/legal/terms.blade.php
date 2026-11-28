@php
    $responsavel = config('app.responsavel') ?: 'o responsável pelo Minha Compra Inteligente';
    $contato = config('app.contato');
@endphp
<x-layouts.legal title="Termos de uso">
    <p class="mt-1 text-sm text-slate-500">Última atualização: 28/11/2026</p>

    <p>Estes termos valem entre você e {{ $responsavel }} para o uso do Minha Compra Inteligente. Ao criar uma conta, você concorda com eles e com a <a href="{{ route('privacidade') }}">política de privacidade</a>.</p>

    <h2>1. O serviço</h2>
    <p>O app ajuda a organizar a despensa, as listas e as despesas de mercado de uma família, comparando preços com base no que vocês mesmos registram.</p>

    <h2>2. Sua conta</h2>
    <ul>
        <li>Você deve ter 18 anos ou mais e informar dados verdadeiros.</li>
        <li>Guarde sua senha. Ações feitas com sua conta são de sua responsabilidade.</li>
        <li>Quem você convida para a família passa a ver e alterar os dados da casa. Remova quem não deve mais ter acesso.</li>
    </ul>

    <h2>3. Preços, ofertas e leituras automáticas</h2>
    <ul>
        <li>O app nunca inventa preços: mostra apenas valores registrados por você, lidos de cupons fiscais ou anunciados em encartes.</li>
        <li>Ofertas dependem da loja: preço, estoque e validade podem mudar sem aviso. Confirme na loja antes de comprar.</li>
        <li>Leituras de fotos e encartes e sugestões de receitas são feitas por inteligência artificial e podem conter erros. Por isso tudo passa por sua conferência antes de ser salvo. Confira ingredientes em caso de alergias ou restrições.</li>
        <li>Comparações e estimativas de economia são informativas e não garantem resultado.</li>
    </ul>

    <h2>4. Uso permitido</h2>
    <p>Não use o app para fins ilegais, para tentar acessar dados de outras famílias, sobrecarregar o serviço ou enviar conteúdo que não seja relacionado a compras e alimentação.</p>

    <h2>5. Disponibilidade</h2>
    <p>Trabalhamos para manter o app no ar, mas podem ocorrer interrupções para manutenção ou por falhas de terceiros (hospedagem, sites da Fazenda, serviço de IA). Recomendamos baixar backups periódicos em Perfil.</p>

    <h2>6. Encerramento</h2>
    <p>Você pode excluir sua conta quando quiser. Contas usadas em violação destes termos podem ser suspensas.</p>

    <h2>7. Mudanças</h2>
    <p>Podemos atualizar estes termos. Mudanças importantes serão avisadas no app antes de valer.</p>

    <h2>8. Lei aplicável</h2>
    <p>Estes termos seguem as leis do Brasil, incluindo o Código de Defesa do Consumidor e a LGPD.</p>

    @if ($contato)
        <h2>9. Contato</h2>
        <p>{{ $contato }}</p>
    @endif
</x-layouts.legal>
