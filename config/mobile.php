<?php
return [
    'customer' => ['android' => env('CUSTOMER_ANDROID_MIN_VERSION', '1.0.0'), 'ios' => env('CUSTOMER_IOS_MIN_VERSION', '1.0.0')],
    'vendor' => ['android' => env('VENDOR_ANDROID_MIN_VERSION', '1.0.0'), 'ios' => env('VENDOR_IOS_MIN_VERSION', '1.0.0')],
];
