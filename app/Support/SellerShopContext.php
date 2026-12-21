<?php

namespace App\Support;

/** Request-local selection established only by authenticated server-issued sessions. */
class SellerShopContext
{
    public ?int $shopId = null;
    public ?string $category = null;
    public function clear(): void { $this->shopId = null; $this->category = null; }
}
