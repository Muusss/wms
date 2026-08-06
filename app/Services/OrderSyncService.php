<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\InventoryItem;
use App\Models\MarketplaceSkuMapping;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderSyncService
{
    /**
     * Proses webhook order dari marketplace menjadi potongan stok fisik.
     *
     * Mengembalikan array:
     *   - ['order' => Order, 'is_duplicate' => false] untuk order baru
     *   - ['order' => Order, 'is_duplicate' => true]  untuk webhook duplikat
     *
     * @throws InsufficientStockException
     */
    public function processShopeeOrder(array $payload): array
    {
        $isDuplicate = false;

        try {
            $order = DB::transaction(function () use ($payload, &$isDuplicate) {

                // --- 1. IDEMPOTENCY CHECK ---
                // Kunci baris order_sn ini juga (jika sudah ada) supaya tidak ada
                // proses lain yang membaca "belum ada" di waktu bersamaan.
                $existingOrder = Order::where('order_sn', $payload['order_sn'])
                    ->lockForUpdate()
                    ->first();

                if ($existingOrder) {
                    Log::info("Duplicate webhook ignored for order_sn: {$payload['order_sn']}");
                    $isDuplicate = true;
                    return $existingOrder;
                }

                // --- 2. TRANSLATE SKU + HITUNG KEBUTUHAN FISIK ---
                // physicalRequirements: [product_variant_id => total_qty_fisik]
                $physicalRequirements = [];
                $skuLabels = []; // untuk pesan error yang informatif

                foreach ($payload['items'] as $item) {
                    $mapping = MarketplaceSkuMapping::with('productVariant')
                        ->where('marketplace_sku', $item['marketplace_sku'])
                        ->firstOrFail(); // 404 jika mapping tidak ditemukan

                    $variantId = $mapping->product_variant_id;
                    $physicalQty = $mapping->sku_quantity * $item['quantity'];

                    $physicalRequirements[$variantId] =
                        ($physicalRequirements[$variantId] ?? 0) + $physicalQty;

                    $skuLabels[$variantId] = $mapping->productVariant->sku;
                }

                // --- 3. PESSIMISTIC LOCKING: KUNCI BARIS STOK YANG TERLIBAT ---
                // lockForUpdate() = SELECT ... FOR UPDATE di dalam transaksi.
                // Transaksi lain yang membaca baris yang sama akan BLOCKED
                // sampai transaksi ini commit/rollback → mencegah overselling.
                $inventoryRows = InventoryItem::whereIn(
                        'product_variant_id',
                        array_keys($physicalRequirements)
                    )
                    ->orderBy('product_variant_id') // urutan konsisten → kurangi deadlock
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('product_variant_id');

                // --- 4. VALIDASI STOK ---
                foreach ($physicalRequirements as $variantId => $requiredQty) {
                    $available = $inventoryRows[$variantId]->quantity ?? 0;

                    if ($available < $requiredQty) {
                        // Exception di dalam DB::transaction() akan otomatis ROLLBACK.
                        throw new InsufficientStockException(
                            $skuLabels[$variantId],
                            $requiredQty,
                            (float) $available
                        );
                    }
                }

                // --- 5. POTONG STOK ---
                foreach ($physicalRequirements as $variantId => $requiredQty) {
                    $inventoryRows[$variantId]->decrement('quantity', $requiredQty);
                }

                // --- 6. SIMPAN ORDER + ORDER ITEMS ---
                $order = Order::create([
                    'order_sn' => $payload['order_sn'],
                    'warehouse_id' => $payload['warehouse_id'],
                    'status' => 'processed',
                ]);

                foreach ($physicalRequirements as $variantId => $requiredQty) {
                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_variant_id' => $variantId,
                        'qty_deducted' => $requiredQty,
                    ]);
                }

                return $order;
            });

            return ['order' => $order, 'is_duplicate' => $isDuplicate];
        } catch (QueryException $e) {
            // Safety net: kalau dua request lolos idempotency check bersamaan,
            // DB unique constraint pada order_sn akan menolak insert kedua.
            if ($this->isDuplicateOrderSnError($e)) {
                $existing = Order::where('order_sn', $payload['order_sn'])->first();
                Log::info("Duplicate webhook caught by DB unique for order_sn: {$payload['order_sn']}");
                return ['order' => $existing, 'is_duplicate' => true];
            }
            throw $e;
        }
    }

    /**
     * Deteksi SQLException karena unique violation pada kolom order_sn.
     */
    private function isDuplicateOrderSnError(QueryException $e): bool
    {
        // SQLSTATE 23000 = integrity constraint violation (MySQL/Postgres/SQLite)
        return $e->getCode() === '23000'
            && str_contains($e->getMessage(), 'order_sn');
    }
}
