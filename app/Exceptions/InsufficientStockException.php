<?php

namespace App\Exceptions;

use Exception;

class InsufficientStockException extends Exception
{
    public function __construct(string $sku, int $requested, float $available)
    {
        parent::__construct(
            "Insufficient physical stock for variant {$sku}. Requested: {$requested}, Available: {$available}."
        );
    }
}