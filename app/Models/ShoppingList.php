<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFamily;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable(['family_id', 'store_id', 'created_by', 'name', 'kind', 'status', 'budget', 'started_at', 'finished_at'])]
class ShoppingList extends Model
{
    use BelongsToFamily, HasFactory;

    /** A família tem uma lista só, sempre com este nome. */
    public const DEFAULT_NAME = 'Lista de compras';

    /** Tipos de lista: uma do mercado e uma do sacolão (hortifrúti), cada uma com seu nome. */
    public const KINDS = [
        'mercado' => 'Lista de compras',
        'sacolao' => 'Lista do sacolão',
        'acougue' => 'Lista do açougue',
    ];

    /** Em qual lista o produto entra, conforme "onde compra" (mercado, sacolão, açougue). */
    public static function kindFor(?Product $product): string
    {
        return array_key_exists((string) $product?->buy_at, self::KINDS) ? $product->buy_at : 'mercado';
    }

    public function scopeOfKind(Builder $query, string $kind): Builder
    {
        return $query->where('kind', $kind);
    }

    public function isSacolao(): bool
    {
        return $this->kind === 'sacolao';
    }

    public const OPEN = 'aberta';

    public const SHOPPING = 'em_compra';

    public const DONE = 'concluida';

    protected function casts(): array
    {
        return [
            'budget' => 'decimal:2',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ShoppingListItem::class)->orderBy('checked')->orderBy('name');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function purchase(): HasOne
    {
        return $this->hasOne(Purchase::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [self::OPEN, self::SHOPPING]);
    }

    public function isActive(): bool
    {
        return $this->status !== self::DONE;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::SHOPPING => 'Comprando',
            self::DONE => 'Concluída',
            default => 'Aberta',
        };
    }

    /** Total dos itens marcados com preço informado. */
    public function cartTotal(): float
    {
        return round($this->items->where('checked', true)->sum(fn ($i) => $i->lineTotal() ?? 0), 2);
    }

    /**
     * Estimativa da lista usando só o último preço pago de cada produto.
     * Itens sem preço registrado ficam de fora e são contados à parte.
     *
     * @return array{total: float, sem_preco: int}
     */
    public function estimate(): array
    {
        $total = 0.0;
        $semPreco = 0;

        foreach ($this->items as $item) {
            $preco = $item->unit_price ?? $item->product?->last_price;

            if ($preco === null) {
                $semPreco++;

                continue;
            }

            $total += (float) $preco * (float) $item->quantity;
        }

        return ['total' => round($total, 2), 'sem_preco' => $semPreco];
    }

    /**
     * Adiciona um item sem duplicar: se o produto (ou o mesmo nome) já está na lista, soma a quantidade.
     */
    public function addItem(string $name, float $quantity, string $unit = 'un', ?Product $product = null): ShoppingListItem
    {
        $existente = $this->findSameItem($name, $product);

        if ($existente) {
            $existente->update(['quantity' => (float) $existente->quantity + $quantity]);

            return $existente;
        }

        return $this->items()->create([
            'product_id' => $product?->id,
            'name' => $product?->name ?? trim($name),
            'quantity' => $quantity,
            'unit' => $product?->unit ?? $unit,
        ]);
    }

    /**
     * Lista ativa mais recente da família, ou uma nova se não houver.
     */
    public static function currentOrNew(?int $userId): self
    {
        return static::active()->ofKind('mercado')->latest('id')->first()
            ?? static::create(['name' => self::DEFAULT_NAME, 'kind' => 'mercado', 'created_by' => $userId]);
    }

    public function findSameItem(string $name, ?Product $product = null): ?ShoppingListItem
    {
        $chave = static::normalize($product?->name ?? $name);

        return $this->items()->get()->first(function (ShoppingListItem $item) use ($product, $chave) {
            if ($product && $item->product_id === $product->id) {
                return true;
            }

            return static::normalize($item->name) === $chave;
        });
    }

    public static function normalize(string $name): string
    {
        return Str::of($name)->ascii()->lower()->squish()->toString();
    }
}
