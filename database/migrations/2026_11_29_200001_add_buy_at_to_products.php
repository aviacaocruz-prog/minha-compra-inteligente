<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Onde compra" (mercado ou sacolão) separado de "onde fica" (geladeira, despensa...).
 * Quem estava no local "Hortifrúti" passa a ser comprado no sacolão e fica na geladeira.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('buy_at', 20)->default('mercado')->after('location');
        });

        DB::table('products')->where('location', 'hortifruti')->update(['buy_at' => 'sacolao', 'location' => 'geladeira']);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('buy_at');
        });
    }
};
