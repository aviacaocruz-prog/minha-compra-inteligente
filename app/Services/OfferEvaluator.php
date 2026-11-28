<?php

namespace App\Services;

use App\Models\Offer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Compara o preço de cada oferta com os preços que a própria família já pagou.
 * Sem histórico, não há veredito: o app não usa preços de referência inventados.
 */
class OfferEvaluator
{
    /** Desconto mínimo sobre a média para a oferta ser considerada vantajosa. */
    public const DESCONTO_MINIMO = 5.0;

    public function __construct(private readonly PriceStats $stats) {}

    /**
     * @param  Collection<int, Offer>  $ofertas
     * @return Collection<int, array{tipo: string, texto: string, economia: ?float, pct: ?float}> indexado pelo id da oferta
     */
    public function evaluate(Collection $ofertas): Collection
    {
        $ofertas = (new EloquentCollection($ofertas->all()))->loadMissing('product');
        $historico = $this->stats->history($ofertas->pluck('product_id')->filter()->unique()->values());

        return $ofertas->mapWithKeys(fn (Offer $o) => [$o->id => $this->verdict($o, $historico->get($o->product_id, collect()))]);
    }

    /**
     * @return array{tipo: string, texto: string, economia: ?float, pct: ?float}
     */
    private function verdict(Offer $oferta, Collection $itens): array
    {
        $preco = (float) $oferta->price;
        $produto = $oferta->product;

        if (! $produto) {
            return ['tipo' => 'sem_produto', 'texto' => 'Ligue a um produto da despensa para comparar com o que você já pagou.', 'economia' => null, 'pct' => null];
        }

        $itens = $itens->where('unit', $oferta->unit);
        if ($itens->isEmpty()) {
            return ['tipo' => 'sem_historico', 'texto' => 'Você ainda não registrou compras deste produto nesta unidade.', 'economia' => null, 'pct' => null];
        }

        $r = $this->stats->summarize($produto, $itens->values());
        $economia = round($r['avg'] - $preco, 2);
        $pct = $r['avg'] > 0 ? round(($r['avg'] - $preco) / $r['avg'] * 100, 1) : null;

        if ($preco < $r['min']) {
            return ['tipo' => 'menor', 'texto' => 'Menor que o menor preço que você já pagou ('.brl($r['min']).($r['min_store'] ? ' em '.$r['min_store'] : '').').', 'economia' => $economia, 'pct' => $pct];
        }

        if ($pct !== null && $pct >= self::DESCONTO_MINIMO) {
            return ['tipo' => 'abaixo', 'texto' => str_replace('.', ',', (string) $pct).'% abaixo da sua média ('.brl($r['avg']).').', 'economia' => $economia, 'pct' => $pct];
        }

        if ($preco > $r['avg']) {
            return ['tipo' => 'acima', 'texto' => 'Não compensa: sua média é '.brl($r['avg']).' e o menor foi '.brl($r['min']).'.', 'economia' => $economia, 'pct' => $pct];
        }

        return ['tipo' => 'na_media', 'texto' => 'Perto da sua média ('.brl($r['avg']).').', 'economia' => $economia, 'pct' => $pct];
    }

    public static function isGood(array $veredito): bool
    {
        return in_array($veredito['tipo'], ['menor', 'abaixo'], true);
    }
}
