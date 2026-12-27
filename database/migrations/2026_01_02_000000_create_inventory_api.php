<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('api_products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 40)->unique();
            $table->string('name', 120);
            $table->string('category', 80)->index();
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });
        Schema::create('api_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('api_products')->restrictOnDelete();
            $table->integer('delta');
            $table->unsignedInteger('stock_after');
            $table->unsignedInteger('product_version');
            $table->string('reason', 150);
            $table->timestamp('created_at');
            $table->unique(['product_id', 'product_version']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('api_stock_movements');
        Schema::dropIfExists('api_products');
    }
};
