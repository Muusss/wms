<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShopeeOrderWebhookRequest;
use App\Services\OrderSyncService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

class ShopeeWebhookController extends Controller
{
    public function __construct(private readonly OrderSyncService $orderSyncService)
    {
    }

    public function store(ShopeeOrderWebhookRequest $request): JsonResponse
    {
        try {
            $result = $this->orderSyncService->processShopeeOrder($request->validated());

            /** @var \App\Models\Order $order */
            $order = $result['order'];
            $totalDeducted = (int) $order->orderItems()->sum('qty_deducted');

            $payload = [
                'status' => 'success',
                'message' => $result['is_duplicate']
                    ? 'Order already processed. Skipping duplicate webhook.'
                    : 'Order processed and stock deducted successfully.',
                'data' => [
                    'order_sn' => $order->order_sn,
                    'total_physical_items_deducted' => $totalDeducted,
                ],
            ];

            return response()->json(
                $payload,
                $result['is_duplicate'] ? 200 : 201
            );

        } catch (InsufficientStockException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);

        } catch (ModelNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Marketplace SKU mapping not found.',
            ], 404);
        }
    }
}
