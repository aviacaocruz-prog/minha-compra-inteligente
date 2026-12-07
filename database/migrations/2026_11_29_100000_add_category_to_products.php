<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('category', 60)->nullable()->after('name');
            $table->index(['family_id', 'category']);
        });

        // Produtos já cadastrados ganham a categoria pela primeira palavra do nome (o usuário pode mudar).
        DB::table('products')->select(['id', 'name'])->orderBy('id')->each(function ($p) {
            DB::table('products')->where('id', $p->id)->update(['category' => Product::guessCategory($p->name)]);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['family_id', 'category']);
            $table->dropColumn('category');
        });
    }
};
