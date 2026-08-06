<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ShopeeOrderWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // biasanya divalidasi via signature/secret header
    }

    public function rules(): array
    {
        return [
            'order_sn' => ['required', 'string', 'max:100'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.marketplace_sku' => ['required', 'string'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
