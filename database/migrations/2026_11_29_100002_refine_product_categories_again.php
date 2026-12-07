<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Repete a correção das categorias (agora também "Leite coco" e "Leite pó"). (ex.: "Leite em pó" tinha
 * ficado em "Leite"). Só mexe nas que o app escolheu; as escritas pelo usuário ficam.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')->select(['id', 'name', 'category'])->orderBy('id')->each(function ($p) {
            $nova = Product::guessCategory($p->name);
            if ($p->category === Product::firstWordCategory($p->name) && $nova !== $p->category) {
                DB::table('products')->where('id', $p->id)->update(['category' => $nova]);
            }
        });
    }

    public function down(): void
    {
        //
    }
};
