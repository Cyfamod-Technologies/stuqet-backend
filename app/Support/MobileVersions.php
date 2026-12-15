<?php

namespace App\Support;

class MobileVersions
{
    public const FIELDS = [
        'customer_android_min_version' => ['customer', 'android', 'Customer Android'],
        'customer_ios_min_version' => ['customer', 'ios', 'Customer iOS'],
        'vendor_android_min_version' => ['vendor', 'android', 'Vendor Android'],
        'vendor_ios_min_version' => ['vendor', 'ios', 'Vendor iOS'],
    ];

    public static function minimum(string $app, string $platform): string
    {
        return (string) get_setting($app.'_'.$platform.'_min_version', config('mobile.'.$app.'.'.$platform, '1.0.0'));
    }
}
