<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fecha uma lista no modo compras: registra a despesa, repõe o estoque e guarda o preço pago.
 * Itens não marcados voltam para uma nova lista aberta, para não se perderem.
 */
class FinishPurchase
{
    /**
     * @return array{purchase: Purchase, pending: ?ShoppingList}
     */
    public function handle(ShoppingList $list, ?Store $store, Carbon $date, ?int $userId): array
    {
        return DB::transaction(function () use ($list, $store, $date, $userId) {
            $list->load('items.product');

            $comprados = $list->items->where('checked', true);
            $pendentes = $list->items->where('checked', false);

            $purchase = Purchase::create([
                'store_id' => $store?->id,
                'shopping_list_id' => $list->id,
                'user_id' => $userId,
                'purchased_at' => $date,
                'total' => 0,
                'source' => 'modo_compras',
            ]);

            $total = 0.0;

            foreach ($comprados as $item) {
                /** @var ShoppingListItem $item */
                $preco = $item->unit_price !== null ? (float) $item->unit_price : null;
                $linha = $preco !== null ? round($preco * (float) $item->quantity, 2) : 0.0;
                $total += $linha;

                if ($preco !== null) {
                    $purchase->items()->create([
                        'product_id' => $item->product_id,
                        'name' => $item->name,
                        'quantity' => $item->quantity,
                        'unit' => $item->unit,
                        'unit_price' => $preco,
                        'total' => $linha,
                    ]);
                }

                if ($item->product instanceof Product) {
                    $item->product->moveStock((float) $item->quantity, 'compra', 'Compra'.($store ? ' em '.$store->name : ''));

                    if ($preco !== null) {
                        $item->product->forceFill(['last_price' => $preco, 'last_store_id' => $store?->id])->save();
                    }
                }
            }

            $purchase->update(['total' => round($total, 2)]);

            $list->update([
                'status' => ShoppingList::DONE,
                'store_id' => $store?->id,
                'finished_at' => now(),
            ]);

            $pendente = null;

            if ($pendentes->isNotEmpty()) {
                // Uma lista só: o que não foi comprado continua na lista da família.
                $pendente = ShoppingList::active()->ofKind($list->kind)->whereKeyNot($list->id)->latest('id')->first()
                    ?? ShoppingList::create([
                        'name' => ShoppingList::KINDS[$list->kind] ?? ShoppingList::DEFAULT_NAME,
                        'kind' => $list->kind,
                        'created_by' => $userId,
                        'status' => ShoppingList::OPEN,
                    ]);

                foreach ($pendentes as $item) {
                    if ($pendente->findSameItem($item->name, $item->product)) {
                        continue;
                    }
                    $pendente->items()->create([
                        'product_id' => $item->product_id,
                        'name' => $item->name,
                        'quantity' => $item->quantity,
                        'unit' => $item->unit,
                        'notes' => $item->notes,
                    ]);
                }
            }

            return ['purchase' => $purchase, 'pending' => $pendente];
        });
    }
}
