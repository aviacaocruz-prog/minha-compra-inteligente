<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('type', 20)->default('supermercado');
            $table->timestamps();

            $table->unique(['family_id', 'name']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('brand', 80)->nullable();
            $table->string('location', 20)->default('despensa');
            $table->string('unit', 10)->default('un');
            $table->decimal('quantity', 10, 3)->default(0);
            $table->decimal('min_quantity', 10, 3)->default(0);
            $table->decimal('package_size', 10, 3)->nullable();
            $table->string('package_unit', 10)->nullable();
            $table->string('barcode', 32)->nullable();
            $table->date('expires_at')->nullable();
            $table->decimal('last_price', 10, 2)->nullable();
            $table->foreignId('last_store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->string('photo_path')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['family_id', 'location']);
            $table->index(['family_id', 'barcode']);
            $table->index(['family_id', 'expires_at']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->decimal('quantity', 10, 3);
            $table->decimal('quantity_after', 10, 3);
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->index(['product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('products');
        Schema::dropIfExists('stores');
    }
};
