<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ShoppingList;
use Illuminate\Support\Collection;

/**
 * Monta a lista inteligente a partir do estoque da família.
 * Sugere o que está abaixo do mínimo e o que já venceu, sem repetir itens que já estão em listas abertas.
 */
class SmartList
{
    /**
     * @return Collection<int, array{product: Product, quantity: float, reason: string}>
     */
    public function suggestions(): Collection
    {
        $emListas = $this->productsInActiveLists();

        $baixo = Product::lowStock()->orderBy('name')->get()
            ->reject(fn (Product $p) => $emListas->contains($p->id))
            ->map(fn (Product $p) => [
                'product' => $p,
                'quantity' => $p->missingQuantity(),
                'reason' => (float) $p->quantity <= 0 ? 'Acabou' : 'Abaixo do mínimo ('.qtd($p->quantity).' de '.qtd($p->min_quantity).' '.$p->unit.')',
            ]);

        $vencidos = Product::whereNotNull('expires_at')
            ->whereDate('expires_at', '<', now()->startOfDay())
            ->where('min_quantity', '>', 0)
            ->orderBy('name')->get()
            ->reject(fn (Product $p) => $emListas->contains($p->id) || $baixo->contains(fn ($s) => $s['product']->id === $p->id))
            ->map(fn (Product $p) => [
                'product' => $p,
                'quantity' => max((float) $p->min_quantity, 1),
                'reason' => 'Venceu em '.$p->expires_at->format('d/m'),
            ]);

        return $baixo->concat($vencidos)->values();
    }

    /**
     * Cria (ou completa) uma lista com as sugestões. Retorna a lista e quantos itens entraram.
     *
     * @return array{0: ShoppingList, 1: int}
     */
    public function generate(?ShoppingList $list = null, ?int $userId = null): array
    {
        $sugestoes = $this->suggestions();

        $list ??= ShoppingList::create([
            'name' => 'Lista de '.now()->format('d/m'),
            'created_by' => $userId,
            'status' => ShoppingList::OPEN,
        ]);

        foreach ($sugestoes as $s) {
            $list->addItem($s['product']->name, $s['quantity'], $s['product']->unit, $s['product']);
        }

        return [$list, $sugestoes->count()];
    }

    /**
     * Ids dos produtos que já estão em alguma lista aberta (para evitar compra duplicada).
     *
     * @return Collection<int, int>
     */
    public function productsInActiveLists(): Collection
    {
        return ShoppingList::active()->with('items:id,shopping_list_id,product_id')->get()
            ->flatMap(fn (ShoppingList $l) => $l->items->pluck('product_id'))
            ->filter()
            ->unique()
            ->values();
    }
}
