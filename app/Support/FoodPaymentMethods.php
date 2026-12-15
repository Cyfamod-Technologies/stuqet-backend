<?php

namespace App\Support;

use App\Models\Shop;

class FoodPaymentMethods
{
    public static function paystackAvailable(): bool
    {
        // The existing server-initialized redirect flow uses the configured secret key.
        return get_activate_payment_methods()->contains('name', 'paystack') && filled(config('paystack.secretKey'));
    }

    public static function available(Shop $shop): array
    {
        $methods = [];
        if (self::paystackAvailable()) $methods[] = 'paystack';
        if ((int) get_setting('wallet_system', 0) === 1) $methods[] = 'wallet';
        if ((int) get_setting('cash_payment', 0) === 1 && $shop->cash_on_delivery_status) $methods[] = 'cash_on_delivery';
        return $methods;
    }
}
