<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\PurchaseItem;

/**
 * Economia do mês: compara o preço pago em cada item com o preço pago na compra anterior
 * do mesmo produto. Só usa preços registrados; itens sem compra anterior não entram.
 */
class MonthlySavings
{
    /**
     * @return array{valor: float, itens: int}
     */
    public function calculate(): array
    {
        $doMes = Purchase::inMonth()->pluck('id');

        if ($doMes->isEmpty()) {
            return ['valor' => 0.0, 'itens' => 0];
        }

        $itens = PurchaseItem::whereIn('purchase_id', $doMes)->whereNotNull('product_id')->with('purchase')->get();
        $valor = 0.0;
        $comparados = 0;

        foreach ($itens as $item) {
            $anterior = PurchaseItem::where('product_id', $item->product_id)
                ->whereHas('purchase', fn ($q) => $q->where('purchased_at', '<', $item->purchase->purchased_at))
                ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->orderByDesc('purchases.purchased_at')
                ->value('purchase_items.unit_price');

            if ($anterior === null) {
                continue;
            }

            $valor += ((float) $anterior - (float) $item->unit_price) * (float) $item->quantity;
            $comparados++;
        }

        return ['valor' => round($valor, 2), 'itens' => $comparados];
    }
}
