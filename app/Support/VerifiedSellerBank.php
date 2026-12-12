<?php
namespace App\Support;

use App\Models\Shop;

class VerifiedSellerBank
{
    public static function check(Shop $shop): bool
    {
        $info = json_decode($shop->business_info ?? '{}', true) ?: [];
        $bank = $info['bank_verification'] ?? [];
        return !empty($bank['verified_at']) && !empty($bank['account_number']) && !empty($bank['bank_code'])
            && (string) $shop->bank_acc_no === (string) $bank['account_number']
            && (string) $shop->bank_routing_no === (string) $bank['bank_code']
            && (string) $shop->bank_acc_name === (string) ($bank['account_name'] ?? '');
    }
}
