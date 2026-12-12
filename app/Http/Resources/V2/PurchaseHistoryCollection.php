<?php

namespace App\Http\Resources\V2;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class PurchaseHistoryCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function ($data) use ($request) {
                $pickup_point = null;
                if ($data->shipping_type == 'pickup_point' && $data->pickup_point_id) {
                    $pickup_point = $data->pickup_point;
                }

                return [
                    'id' => $data->id,
                    'shop' => $data->shop ? ['id' => $data->shop->id, 'slug' => $data->shop->slug, 'name' => $data->shop->name, 'logo' => uploaded_asset($data->shop->logo), 'phone' => $data->shop->phone] : null,
                    'delivery_option' => $data->delivery_option,
                    'placed_at' => $data->created_at?->toISOString(),
                    'timeline' => $data->status_history ?? [],
                    'total_value' => (float) $data->grand_total,
                    'subtotal_value' => (float) $data->orderDetails->sum('price'),
                    'tax_value' => (float) $data->orderDetails->sum('tax'),
                    'shipping_cost_value' => (float) $data->orderDetails->sum('shipping_cost'),
                    'discount_value' => (float) $data->coupon_discount,
                    'shop_name' => $data->shop?->name ?? config('app.name'),
                    'shop_slug' => $data->shop?->slug,
                    'shop_logo' => $data->shop ? uploaded_asset($data->shop->logo) : null,
                    'note' => $data->additional_info ?? '',
                    'tracking_code' => $data->tracking_code,
                    'items' => (new PurchaseHistoryItemsCollection($data->orderDetails))->resolve($request)['data'],
                    'code' => $data->code,
                    'user_id' => (int) $data->user_id,
                    'shipping_address' => json_decode($data->shipping_address),
                    'billing_address' => json_decode($data->billing_address ?: $data->shipping_address),
                    'seller_address' => get_seller_address($data),
                    'payment_type' => ucwords(str_replace('_', ' ',translate( $data->payment_type))),
                    'pickup_point' => $pickup_point,
                    'shipping_type' => $data->shipping_type,
                    'shipping_type_string' => $data->shipping_type != null ? ucwords(str_replace('_', ' ', translate($data->shipping_type))) : "",
                    'payment_status' => $data->payment_status,
                    'payment_status_string' => ucwords(str_replace('_', ' ', translate($data->payment_status))),
                    'delivery_status' => $data->delivery_status,
                    'cancel_reason' => $data->cancel_reason,
                    'delivery_status_string' => $data->delivery_status == translate('pending') ? translate("Order Placed") : ucwords(str_replace('_', ' ',  translate($data->delivery_status))),
                    'grand_total' => format_price(convert_price($data->grand_total)),
                    'plane_grand_total' => $data->grand_total,
                    'coupon_discount' => format_price(convert_price($data->coupon_discount)),
                    'shipping_cost' => format_price(convert_price($data->orderDetails->sum('shipping_cost'))),
                    'subtotal' => format_price(convert_price($data->orderDetails->sum('price'))),
                    'tax' => format_price(convert_price($data->orderDetails->sum('tax'))),
                    'gst_amount' => format_price(convert_price($data->orderDetails->sum('gst_amount'))),
                    'gstin' => get_seller_gstin($data),
                    'gst_applicable'=> is_numeric(optional($data->orderDetails->first())->gst_amount) ? 1 : 0,
                    'date' => Carbon::createFromTimestamp($data->date)->format('d-m-Y'),
                    'cancel_request' => $data->cancel_request == 1,
                    'manually_payable' => $data->manual_payment && $data->manual_payment_data == null,
                    'links' => [
                        'details' => ''
                    ]
                ];
            })
        ];
    }

    public function with($request)
    {
        return [
            'success' => true,
            'status' => 200
        ];
    }
}
