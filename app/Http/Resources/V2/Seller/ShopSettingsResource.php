<?php

namespace App\Http\Resources\V2\Seller;

use App\Http\Resources\V2\ShopDetailsCollection;
use App\Models\SellerWithdrawRequest;

/** Private settings additions must not be attached to the public shop resource. */
class ShopSettingsResource extends ShopDetailsCollection
{
    public function toArray($request)
    {
        $pending = (float) SellerWithdrawRequest::where('user_id', $this->user_id)->where('status', 0)->sum('amount');
        return array_merge(parent::toArray($request), [
            'bank_verified' => \App\Support\VerifiedSellerBank::check($this->resource),
            'registration_approved' => (bool) $this->registration_approval,
            'shop_visibility_status' => $this->verification_status ? 'approved' : 'awaiting_admin_verification',
            'next_step' => $this->verification_status ? null : 'Submit business verification and await admin approval for customer visibility.',
            'business_category' => $this->business_category,
            'student_status' => $this->student_status,
            'school_id' => $this->school_id,
            'commission_rate' => (float) get_setting('vendor_commission', 0),
            'followers' => $this->followers()->count(),
            'shipping_cost' => (float) $this->shipping_cost,
            'banner' => $this->top_banner_image ? uploaded_asset(explode(',', $this->top_banner_image)[0]) : null,
            'banner_link' => $this->top_banner_link ?? '',
            'minimum_withdrawal' => (float) get_setting('minimum_seller_amount_withdraw', 5000),
            'pending_withdrawal' => $pending,
            'available_balance' => max(0, round($this->admin_to_pay - $pending, 2)),
        ]);
    }
}
