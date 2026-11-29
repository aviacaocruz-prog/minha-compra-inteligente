<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFamily;
use App\Services\SmartList;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'name', 'brand', 'location', 'unit', 'quantity', 'min_quantity', 'package_size', 'package_unit',
    'barcode', 'expires_at', 'frozen_at', 'last_price', 'last_store_id', 'photo_path', 'notes', 'family_id',
])]
class Product extends Model
{
    use BelongsToFamily, HasFactory;

    public const LOCATIONS = [
        'despensa' => 'Despensa',
        'geladeira' => 'Geladeira',
        'freezer' => 'Freezer',
        'limpeza' => 'Limpeza',
        'higiene' => 'Higiene',
    ];

    public const UNITS = [
        'un' => 'unidade',
        'pct' => 'pacote',
        'cx' => 'caixa',
        'dz' => 'dúzia',
        'kg' => 'kg',
        'g' => 'g',
        'l' => 'litro',
        'ml' => 'ml',
    ];

    public const PACKAGE_UNITS = ['g' => 'g', 'kg' => 'kg', 'ml' => 'ml', 'l' => 'L', 'un' => 'un'];

    /** Dias de antecedência para avisar sobre vencimento. */
    public const EXPIRY_WARNING_DAYS = 7;

    /** Quando o estoque chega ao mínimo, o produto entra sozinho na lista de compras. */
    protected static function booted(): void
    {
        static::created(fn (Product $product) => app(SmartList::class)->addIfLow($product));

        static::updated(function (Product $product) {
            if (! $product->wasChanged(['quantity', 'min_quantity'])) {
                return;
            }

            if ($product->isLow()) {
                app(SmartList::class)->addIfLow($product);
            } elseif ($product->estavaBaixo()) {
                // Saiu do mínimo (comprou ou corrigiu o estoque): não precisa mais comprar.
                app(SmartList::class)->removeIfRestocked($product);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'min_quantity' => 'decimal:3',
            'package_size' => 'decimal:3',
            'last_price' => 'decimal:2',
            'expires_at' => 'date',
            'frozen_at' => 'date',
        ];
    }

    public function lastStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'last_store_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('min_quantity', '>', 0)->whereColumn('quantity', '<=', 'min_quantity');
    }

    public function scopeExpiringSoon(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')
            ->where('quantity', '>', 0)
            ->whereDate('expires_at', '<=', now()->addDays(self::EXPIRY_WARNING_DAYS));
    }

    /** Se, antes da última alteração salva, o estoque estava no mínimo ou abaixo. */
    public function estavaBaixo(): bool
    {
        $min = (float) $this->getOriginal('min_quantity');

        return $min > 0 && (float) $this->getOriginal('quantity') <= $min;
    }

    public function isLow(): bool
    {
        return (float) $this->min_quantity > 0 && (float) $this->quantity <= (float) $this->min_quantity;
    }

    public function daysToExpire(): ?int
    {
        return $this->expires_at ? (int) now()->startOfDay()->diffInDays($this->expires_at, false) : null;
    }

    public function expiryLabel(): ?string
    {
        $dias = $this->daysToExpire();

        return match (true) {
            $dias === null => null,
            $dias < 0 => 'Vencido há '.abs($dias).' '.(abs($dias) === 1 ? 'dia' : 'dias'),
            $dias === 0 => 'Vence hoje',
            $dias === 1 => 'Vence amanhã',
            $dias <= self::EXPIRY_WARNING_DAYS => "Vence em {$dias} dias",
            default => 'Validade '.$this->expires_at->format('d/m/Y'),
        };
    }

    /** Dias no freezer a partir dos quais o app sugere consumir logo. */
    public const FREEZER_WARNING_DAYS = 90;

    public function daysFrozen(): ?int
    {
        return $this->frozen_at ? (int) $this->frozen_at->diffInDays(now()->startOfDay()) : null;
    }

    public function frozenLabel(): ?string
    {
        $dias = $this->daysFrozen();

        return match (true) {
            $dias === null => null,
            $dias === 0 => 'Congelado hoje',
            $dias === 1 => 'Congelado ontem',
            $dias < 60 => "Congelado há {$dias} dias",
            default => 'Congelado há '.intdiv($dias, 30).' meses',
        };
    }

    public function unitLabel(): string
    {
        return $this->unit;
    }

    public function packageLabel(): ?string
    {
        if (! $this->package_size) {
            return null;
        }

        return qtd($this->package_size).' '.(self::PACKAGE_UNITS[$this->package_unit] ?? $this->package_unit);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    public function locationLabel(): string
    {
        return self::LOCATIONS[$this->location] ?? $this->location;
    }

    /**
     * Quanto falta para voltar ao estoque mínimo (arredonda para cima em itens contáveis).
     */
    public function missingQuantity(): float
    {
        $falta = max((float) $this->min_quantity - (float) $this->quantity, 0);

        if ($falta > 0 && in_array($this->unit, ['un', 'pct', 'cx', 'dz'], true)) {
            $falta = ceil($falta);
        }

        if ($falta === 0.0 && $this->isLow()) {
            $falta = in_array($this->unit, ['un', 'pct', 'cx', 'dz'], true) ? 1.0 : (float) $this->min_quantity;
        }

        return $falta;
    }

    /**
     * Altera o estoque e registra o movimento. Quantidade positiva repõe, negativa consome.
     */
    public function moveStock(float $delta, string $type, ?string $note = null): StockMovement
    {
        $novo = max(round((float) $this->quantity + $delta, 3), 0);
        $efetivo = $novo - (float) $this->quantity;

        $this->forceFill(['quantity' => $novo])->save();

        return $this->movements()->create([
            'family_id' => $this->family_id,
            'user_id' => Auth::id(),
            'type' => $type,
            'quantity' => $efetivo,
            'quantity_after' => $novo,
            'note' => $note,
        ]);
    }
}
