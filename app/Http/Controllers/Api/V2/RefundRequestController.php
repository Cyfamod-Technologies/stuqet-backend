<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\ClubPoint;
use App\Http\Resources\V2\RefundRequestCollection;
use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;

class RefundRequestController extends Controller
{

    public function get_list()
    {
        $refunds = RefundRequest::where('user_id', auth()->user()->id)->latest()->paginate(10);

        return new RefundRequestCollection($refunds);
    }

    public function send(Request $request)
    {
        $request->validate(['id' => 'required|integer', 'reason' => 'required|string|min:5|max:2000']);
        $order_detail = OrderDetail::whereHas('order', fn ($query) => $query->where('user_id', auth()->id()))->findOrFail($request->id);
        $item = (new \App\Http\Resources\V2\PurchaseHistoryItemsCollection(collect([$order_detail])))->resolve($request)['data'][0];
        abort_unless($item['refund_button'], 422, 'This item is not eligible for a refund request.');
        $refund = new RefundRequest;
        $refund->user_id = auth()->user()->id;
        $refund->order_id = $order_detail->order_id;
        $refund->order_detail_id = $order_detail->id;
        $refund->seller_id = $order_detail->seller_id;
        $refund->seller_approval = 0;
        $refund->reason = $request->reason;
        $refund->admin_approval = 0;
        $refund->admin_seen = 0;
        $refund->refund_amount = $order_detail->price + $order_detail->tax;
        $refund->refund_status = 0;
        $refund->save();

        return response()->json([
            'success' => true,
            'message' => translate('Request Sent')
        ]);


    }
}
