<?php
namespace App\Support;

class PublicSettings
{
    public const KEYS = [
        'website_name', 'system_default_currency', 'decimal_separator', 'no_of_decimals', 'symbol_format',
        'email_verification', 'guest_checkout_activation', 'minimum_order_amount', 'minimum_order_amount_check',
        'google_recaptcha', 'recaptcha_customer_register', 'recaptcha_forgot_password', 'recaptcha_site_key',
        'has_state', 'header_logo', 'site_icon', 'app_name', 'refund_request_time',
    ];
}
