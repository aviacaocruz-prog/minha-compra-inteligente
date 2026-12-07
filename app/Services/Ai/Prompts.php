<?php

namespace App\Services\Ai;

/**
 * Instruções enviadas à IA. A regra principal do app vale aqui também:
 * nunca inventar preços, só transcrever o que está no documento.
 */
final class Prompts
{
    public static function receipt(): string
    {
        return <<<'TXT'
        Esta é a foto de um cupom fiscal ou nota de compra brasileira. Transcreva os dados para o JSON pedido.

        Regras:
        - Copie somente o que está impresso. Nunca estime nem invente valores.
        - Se um preço ou quantidade de um item estiver ilegível, deixe o item de fora em vez de adivinhar.
        - Valores em reais com ponto decimal (12,90 vira 12.9).
        - Itens vendidos por peso (KG) usam a unidade kg e a quantidade pesada.
        - Ignore linhas de desconto, troco, forma de pagamento e tributos; o total é o valor efetivamente pago.
        - Se a imagem não for um cupom legível, responda legivel=false e items vazio.
        TXT;
    }

    /** Texto da página de consulta da NFC-e de um estado com layout que o app ainda não conhece. */
    public static function receiptPage(string $texto): string
    {
        return <<<TXT
        Abaixo está o texto da página pública de consulta de uma NFC-e (cupom fiscal eletrônico) brasileira.
        Transcreva os dados para o JSON pedido.

        Regras:
        - Copie somente o que está no texto. Nunca estime nem invente valores.
        - Cada produto comprado é um item; ignore descontos, tributos, forma de pagamento e troco.
        - Valores em reais com ponto decimal (12,90 vira 12.9). Quantidades como 0.8500 ou 0,850 são 0.85.
        - Itens vendidos por peso (KG) usam a unidade kg e a quantidade pesada.
        - Se o preço unitário não aparecer, use o total do item dividido pela quantidade.
        - Se o texto não for de uma NFC-e com itens, responda legivel=false e items vazio.

        Texto da página:
        ---
        {$texto}
        ---
        TXT;
    }

    public static function flyer(string $hoje): string
    {
        return <<<TXT
        Este é um encarte ou folheto de ofertas de supermercado no Brasil. Hoje é {$hoje}.
        Liste cada produto em oferta com o preço anunciado.

        Regras:
        - Copie somente preços que estão impressos. Nunca estime nem invente preços.
        - Se um preço estiver cortado ou ilegível, deixe o produto de fora.
        - Quando houver dois preços (por exemplo cartão da loja e normal), use o menor e explique em conditions.
        - Preço por quilo usa unit kg; produto embalado usa un e o tamanho vai em size.
        - Datas de validade no formato AAAA-MM-DD; se o ano não aparecer, use o ano de hoje.
        TXT;
    }

    public static function recipes(string $despensa, string $preferencias): string
    {
        return <<<TXT
        Sugira até 4 receitas caseiras brasileiras para uma família, aproveitando o que ela tem em casa.
        Dê prioridade aos itens que vencem primeiro e aos congelados há mais tempo.

        O que a família tem (nome, quantidade, local, observação):
        {$despensa}

        Pedido da família: {$preferencias}

        Regras:
        - Em uses, use os nomes exatamente como aparecem na lista acima.
        - Em missing, só o que faltar de verdade (sal, óleo e água podem ser considerados disponíveis).
        - Passos curtos e claros. Não fale de preços.
        TXT;
    }
}
