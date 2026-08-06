<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('marketplace_sku_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('marketplace_sku')->index();
            $table->foreignId('product_variant_id')->constrained();
            $table->unsignedInteger('sku_quantity')->default(1);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('marketplace_sku_mappings');
    }
};
