<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFamily;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['family_id', 'product_id', 'user_id', 'type', 'quantity', 'quantity_after', 'note'])]
class StockMovement extends Model
{
    use BelongsToFamily;

    public const TYPES = [
        'consumo' => 'Consumo',
        'reposicao' => 'Reposição',
        'compra' => 'Compra',
        'ajuste' => 'Ajuste',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'quantity_after' => 'decimal:3',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
