<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerPlatformVerification extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['verified_at' => 'datetime', 'activated_at' => 'datetime'];
}
