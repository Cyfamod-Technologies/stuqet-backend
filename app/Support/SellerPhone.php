<?php
namespace App\Support;

class SellerPhone
{
    public static function normalize(?string $phone): string
    {
        return preg_replace('/\D+/', '', $phone ?? '');
    }
}
