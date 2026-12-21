<?php

namespace App\Models;

use App\Models\User;
use App\Models\Address;
use Illuminate\Database\Eloquent\Model;

class Cart extends Model
{

    protected $guarded = [];
    protected $casts = ['food_selection' => 'array'];
    protected $fillable = ['address_id','price','tax','shipping_cost','discount','product_referral_code','coupon_code','coupon_applied','quantity','user_id','temp_user_id','owner_id','product_id','variation'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function address()
    {
        return $this->belongsTo(Address::class);
    }

    public function scopeForListingType($query, $type)
    {
        return in_array($type, ['product', 'food', 'service'], true)
            ? $query->whereHas('product', fn ($q) => $q->where('listing_type', $type)) : $query;
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }
}
