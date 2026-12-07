<?php

use App\Models\Product;
use App\Services\SmartList;
use Illuminate\Database\Migrations\Migration;

/**
 * A lista passou a receber só o que acabou (0 em casa). Tira das listas abertas os itens
 * ainda não comprados de produtos que ainda têm em casa. Itens escritos à mão ficam.
 */
return new class extends Migration
{
    public function up(): void
    {
        $smart = app(SmartList::class);

        Product::withoutGlobalScope('family')
            ->where('min_quantity', '>', 0)
            ->get()
            ->unique(fn (Product $p) => $p->family_id.'|'.$p->groupKey())
            ->each(fn (Product $p) => $smart->removeIfRestocked($p));
    }

    public function down(): void
    {
        // nada a desfazer
    }
};
