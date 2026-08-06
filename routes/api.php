<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ShopeeWebhookController;

Route::post('/webhooks/shopee/orders', [ShopeeWebhookController::class, 'store']);
