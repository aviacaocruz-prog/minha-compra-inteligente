<?php

namespace App\Services\Ai;

use App\Models\Product;

/**
 * Esquemas JSON das respostas da IA (saída estruturada).
 */
final class Schemas
{
    private static function nullable(string $tipo, string $descricao): array
    {
        return ['type' => [$tipo, 'null'], 'description' => $descricao];
    }

    private static function unidade(): array
    {
        return ['type' => 'string', 'enum' => array_keys(Product::UNITS), 'description' => 'Unidade de venda: un, pct, cx, dz, kg, g, l ou ml.'];
    }

    public static function receipt(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'legivel' => ['type' => 'boolean', 'description' => 'true se a imagem é um cupom ou nota de compra legível.'],
                'store' => self::nullable('string', 'Nome do estabelecimento como aparece no cupom.'),
                'cnpj' => self::nullable('string', 'CNPJ do estabelecimento, só dígitos.'),
                'date' => self::nullable('string', 'Data da compra no formato AAAA-MM-DD.'),
                'total' => self::nullable('number', 'Valor total pago, em reais.'),
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string', 'description' => 'Descrição do item como impressa.'],
                            'code' => self::nullable('string', 'Código do produto ou de barras, se impresso.'),
                            'quantity' => ['type' => 'number'],
                            'unit' => self::unidade(),
                            'unit_price' => ['type' => 'number', 'description' => 'Preço unitário em reais.'],
                            'total' => ['type' => 'number', 'description' => 'Valor total da linha em reais.'],
                        ],
                        'required' => ['name', 'code', 'quantity', 'unit', 'unit_price', 'total'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['legivel', 'store', 'cnpj', 'date', 'total', 'items'],
            'additionalProperties' => false,
        ];
    }

    public static function flyer(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'store' => self::nullable('string', 'Loja ou rede que publicou o encarte.'),
                'valid_from' => self::nullable('string', 'Início da validade, AAAA-MM-DD.'),
                'valid_until' => self::nullable('string', 'Fim da validade, AAAA-MM-DD.'),
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string', 'description' => 'Nome do produto.'],
                            'brand' => self::nullable('string', 'Marca.'),
                            'size' => self::nullable('string', 'Tamanho da embalagem, por exemplo 5 kg ou 900 ml.'),
                            'price' => ['type' => 'number', 'description' => 'Preço da oferta em reais.'],
                            'unit' => self::unidade(),
                            'conditions' => self::nullable('string', 'Condições: leve 3 pague 2, só com cartão da loja, limite por cliente etc.'),
                        ],
                        'required' => ['name', 'brand', 'size', 'price', 'unit', 'conditions'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['store', 'valid_from', 'valid_until', 'items'],
            'additionalProperties' => false,
        ];
    }

    public static function recipes(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'recipes' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'minutes' => self::nullable('integer', 'Tempo aproximado de preparo em minutos.'),
                            'servings' => self::nullable('integer', 'Porções.'),
                            'uses' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Ingredientes que a família já tem (nomes como na lista).'],
                            'missing' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Ingredientes que faltam comprar.'],
                            'steps' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                        'required' => ['title', 'minutes', 'servings', 'uses', 'missing', 'steps'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['recipes'],
            'additionalProperties' => false,
        ];
    }
}
