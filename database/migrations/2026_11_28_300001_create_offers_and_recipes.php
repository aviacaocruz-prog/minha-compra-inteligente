<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('brand', 60)->nullable();
            $table->string('size', 40)->nullable();
            $table->decimal('price', 10, 2);
            $table->string('unit', 10)->default('un');
            $table->string('conditions', 200)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('source', 20)->default('manual');
            $table->timestamps();

            $table->index(['family_id', 'valid_until']);
        });

        Schema::create('recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->unsignedSmallInteger('servings')->nullable();
            $table->json('ingredients');
            $table->json('steps');
            $table->string('source', 20)->default('manual');
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->date('frozen_at')->nullable()->after('expires_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('terms_accepted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('terms_accepted_at'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('frozen_at'));
        Schema::dropIfExists('recipes');
        Schema::dropIfExists('offers');
    }
};
