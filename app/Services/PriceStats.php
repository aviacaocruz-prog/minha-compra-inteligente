<?php

namespace App\Services;

use App\Models\Product;
use App\Models\PurchaseItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Estatísticas de preço de um produto, calculadas só com os preços que a família pagou.
 */
class PriceStats
{
    /**
     * Itens de compra de vários produtos de uma vez, do mais antigo para o mais recente.
     *
     * @param  Collection<int, int>  $productIds
     * @return Collection<int, Collection<int, PurchaseItem>>
     */
    public function history(Collection $productIds): Collection
    {
        if ($productIds->isEmpty()) {
            return collect();
        }

        return PurchaseItem::query()
            ->select('purchase_items.*', 'purchases.purchased_at', 'purchases.store_id')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereIn('purchase_items.product_id', $productIds)
            ->where('purchases.family_id', auth()->user()->current_family_id)
            ->orderBy('purchases.purchased_at')
            ->orderBy('purchase_items.id')
            ->with('purchase.store')
            ->get()
            ->groupBy('product_id');
    }

    /**
     * @param  Collection<int, PurchaseItem>  $itens
     * @return array{count: int, last: ?float, last_store: ?string, last_date: ?Carbon, min: ?float, min_store: ?string, min_date: ?Carbon, avg: ?float, max: ?float, variation: ?float, per_measure: ?array{value: float, label: string}, stores: Collection<int, array{store: string, last: float, date: Carbon, min: float, count: int}>}
     */
    public function summarize(Product $product, Collection $itens): array
    {
        if ($itens->isEmpty()) {
            return [
                'count' => 0, 'last' => null, 'last_store' => null, 'last_date' => null,
                'min' => null, 'min_store' => null, 'min_date' => null, 'avg' => null, 'max' => null,
                'variation' => null, 'per_measure' => null, 'stores' => collect(),
            ];
        }

        $ultimo = $itens->last();
        $anterior = $itens->count() > 1 ? $itens->slice(-2, 1)->first() : null;
        $menor = $itens->sortBy([['unit_price', 'asc'], ['purchased_at', 'desc']])->first();

        $variacao = $anterior && (float) $anterior->unit_price > 0
            ? round(((float) $ultimo->unit_price - (float) $anterior->unit_price) / (float) $anterior->unit_price * 100, 1)
            : null;

        $lojas = $itens->groupBy(fn ($i) => $i->purchase->store?->name ?? 'Sem estabelecimento')
            ->map(fn ($grupo, $loja) => [
                'store' => $loja,
                'last' => (float) $grupo->last()->unit_price,
                'date' => $grupo->last()->purchase->purchased_at,
                'min' => (float) $grupo->min('unit_price'),
                'count' => $grupo->count(),
            ])
            ->sortBy('last')
            ->values();

        return [
            'count' => $itens->count(),
            'last' => (float) $ultimo->unit_price,
            'last_store' => $ultimo->purchase->store?->name,
            'last_date' => $ultimo->purchase->purchased_at,
            'min' => (float) $menor->unit_price,
            'min_store' => $menor->purchase->store?->name,
            'min_date' => $menor->purchase->purchased_at,
            'avg' => round((float) $itens->avg('unit_price'), 2),
            'max' => (float) $itens->max('unit_price'),
            'variation' => $variacao,
            'per_measure' => $this->perMeasure($product, (float) $ultimo->unit_price),
            'stores' => $lojas,
        ];
    }

    /**
     * Preço por kg, litro ou unidade, para comparar embalagens diferentes.
     *
     * @return array{value: float, label: string}|null
     */
    public function perMeasure(Product $product, float $preco): ?array
    {
        return match ($product->unit) {
            'kg' => ['value' => $preco, 'label' => 'kg'],
            'l' => ['value' => $preco, 'label' => 'litro'],
            'g' => ['value' => round($preco * 1000, 2), 'label' => 'kg'],
            'ml' => ['value' => round($preco * 1000, 2), 'label' => 'litro'],
            'dz' => ['value' => round($preco / 12, 2), 'label' => 'unidade'],
            default => $this->perPackage($product, $preco),
        };
    }

    /**
     * @return array{value: float, label: string}|null
     */
    private function perPackage(Product $product, float $preco): ?array
    {
        $tamanho = (float) $product->package_size;

        if ($tamanho <= 0) {
            return null;
        }

        return match ($product->package_unit) {
            'kg' => ['value' => round($preco / $tamanho, 2), 'label' => 'kg'],
            'g' => ['value' => round($preco / $tamanho * 1000, 2), 'label' => 'kg'],
            'l' => ['value' => round($preco / $tamanho, 2), 'label' => 'litro'],
            'ml' => ['value' => round($preco / $tamanho * 1000, 2), 'label' => 'litro'],
            'un' => ['value' => round($preco / $tamanho, 2), 'label' => 'unidade'],
            default => null,
        };
    }
}
