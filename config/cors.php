<?php

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    // Origins do not include paths or trailing slashes.
    'allowed_origins' => [
        'https://stuqet-customer.pages.dev',
        'https://stuqet-school.pages.dev',
        'https://stuqet-dashboard.pages.dev',
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'System-Key',
        'App-Language',
        'Currency-Code',
        'Currency-Exchange-Rate',
        'X-Requested-With',
    ],

    'exposed_headers' => [],
    'max_age' => 600,

    // The three web apps send Bearer tokens, not cross-origin session cookies.
    'supports_credentials' => false,
];
