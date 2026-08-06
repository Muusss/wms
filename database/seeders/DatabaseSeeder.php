<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $variant = \App\Models\ProductVariant::create([
            'sku' => 'FIT-VAN'
        ]);

        \App\Models\MarketplaceSkuMapping::create([
            'marketplace_sku' => 'FIT03',
            'product_variant_id' => $variant->id,
            'sku_quantity' => 3
        ]);

        \App\Models\InventoryItem::create([
            'product_variant_id' => $variant->id,
            'quantity' => 10
        ]);
    }
}
