<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\PreventDemoModeChanges;

class Shop extends Model
{
  use PreventDemoModeChanges;


  protected $with = ['user'];

  protected static function booted(): void
  {
        static::addGlobalScope('seller_platform', function ($q) {
            $context = app(\App\Support\SellerShopContext::class);
            if ($context->shopId) { $q->where('shops.business_category', $context->category); }
        });

    static::saved(function (Shop $shop) {
      if ($shop->wasChanged(['verification_status', 'user_id'])) {
        \Illuminate\Support\Facades\Cache::forget('verified_sellers_id');
      }
    });
    static::deleted(fn () => \Illuminate\Support\Facades\Cache::forget('verified_sellers_id'));
  }

  public function products()
  {
    return $this->hasMany(Product::class, 'user_id', 'user_id');
  }

  public function user()
  {
    return $this->belongsTo(User::class);
  }

  public function school()
  {
    return $this->belongsTo(School::class);
  }
  
  public function seller_package(){
    return $this->belongsTo(SellerPackage::class);
  }
  public function followers(){
    return $this->hasMany(FollowSeller::class);
  }
}
