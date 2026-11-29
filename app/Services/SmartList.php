<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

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

        // Marcas diferentes do mesmo produto viram uma sugestão só.
        $baixo = Product::lowStock()->orderBy('name')->get()
            ->unique(fn (Product $p) => $p->groupKey())
            ->reject(fn (Product $p) => $p->siblings()->contains(fn ($s) => $emListas->contains($s->id)))
            ->map(fn (Product $p) => [
                'product' => $p,
                'quantity' => $p->missingQuantity(),
                'reason' => $p->groupQuantity() <= 0 ? 'Acabou' : 'Abaixo do mínimo ('.qtd($p->groupQuantity()).' de '.qtd($p->groupMin()).' '.$p->unit.')',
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
            'name' => ShoppingList::DEFAULT_NAME,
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

    /**
     * Coloca o produto na lista de compras assim que o estoque chega ao mínimo (ou abaixo).
     * Não repete se ele já está em alguma lista aberta. Usa a lista aberta mais recente
     * (nunca a que está em compra no mercado) ou cria uma nova.
     */
    public function addIfLow(Product $product): bool
    {
        if (! $product->isLow() || ! $product->family_id) {
            return false;
        }

        $listas = ShoppingList::withoutGlobalScope('family')->where('family_id', $product->family_id);

        $ids = $product->siblings()->pluck('id');
        $jaEsta = (clone $listas)->active()
            ->whereHas('items', fn ($q) => $q->whereIn('product_id', $ids))
            ->exists();
        if ($jaEsta) {
            // Mantém a quantidade em dia com o que falta (só em lista aberta e item ainda não comprado).
            $falta = $product->missingQuantity();
            ShoppingListItem::whereIn('product_id', $ids)->where('checked', false)
                ->whereHas('shoppingList', fn ($q) => $q->withoutGlobalScope('family')->where('family_id', $product->family_id)->whereIn('status', [ShoppingList::OPEN, ShoppingList::SHOPPING]))
                ->where('quantity', '!=', $falta)
                ->update(['quantity' => $falta]);

            return false;
        }

        // Uma lista de cada tipo (mercado ou sacolão): a aberta mais recente; se não houver,
        // a que está em compra; senão, uma nova.
        $tipo = ShoppingList::kindFor($product);
        $doTipo = (clone $listas)->ofKind($tipo);
        $lista = (clone $doTipo)->where('status', ShoppingList::OPEN)->latest('id')->first()
            ?? (clone $doTipo)->where('status', ShoppingList::SHOPPING)->latest('id')->first()
            ?? ShoppingList::create([
                'family_id' => $product->family_id,
                'name' => ShoppingList::KINDS[$tipo],
                'kind' => $tipo,
                'created_by' => Auth::id(),
                'status' => ShoppingList::OPEN,
            ]);

        $lista->addItem($product->name, $product->missingQuantity(), $product->unit, $product);

        return true;
    }

    /**
     * Quando o produto volta a ter estoque acima do mínimo, tira da lista os itens dele
     * que ainda não foram comprados (só em listas abertas, nunca na que está em compra).
     */
    public function removeIfRestocked(Product $product): int
    {
        if ($product->isLow() || ! $product->family_id) {
            return 0;
        }

        $removidos = 0;
        $ids = $product->siblings()->pluck('id');
        $listas = ShoppingList::withoutGlobalScope('family')
            ->where('family_id', $product->family_id)
            ->where('status', ShoppingList::OPEN)
            ->whereHas('items', fn ($q) => $q->whereIn('product_id', $ids)->where('checked', false))
            ->get();

        foreach ($listas as $lista) {
            $removidos += $lista->items()->whereIn('product_id', $ids)->where('checked', false)->delete();
            if (! $lista->items()->exists()) {
                $lista->delete();
            }
        }

        return $removidos;
    }

    /**
     * Garante que tudo que está no mínimo (ou abaixo) esteja na lista da família,
     * mesmo o que já estava baixo antes. Chamado ao abrir as telas de compras e o painel.
     */
    public function sync(): int
    {
        $entraram = 0;
        foreach (Product::lowStock()->orderBy('name')->get()->unique(fn (Product $p) => $p->groupKey()) as $produto) {
            $entraram += (int) $this->addIfLow($produto);
        }

        return $entraram;
    }

    /** Tira o produto (ainda não comprado) das listas do outro tipo e põe na certa, se estiver no mínimo. */
    public function moveToRightList(Product $product): void
    {
        $tipo = ShoppingList::kindFor($product);
        $ids = $product->siblings()->pluck('id');

        ShoppingList::withoutGlobalScope('family')
            ->where('family_id', $product->family_id)
            ->active()
            ->where('kind', '!=', $tipo)
            ->get()
            ->each(function (ShoppingList $lista) use ($ids) {
                $lista->items()->whereIn('product_id', $ids)->where('checked', false)->delete();
                if ($lista->status === ShoppingList::OPEN && ! $lista->items()->exists()) {
                    $lista->delete();
                }
            });

        $this->addIfLow($product);
    }
}
