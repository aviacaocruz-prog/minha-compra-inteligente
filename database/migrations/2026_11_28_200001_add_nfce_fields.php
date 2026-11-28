<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->string('access_key', 44)->nullable()->after('source');
            $table->unique(['family_id', 'access_key']);
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->string('cnpj', 14)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropUnique(['family_id', 'access_key']);
            $table->dropColumn('access_key');
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn('cnpj');
        });
    }
};
