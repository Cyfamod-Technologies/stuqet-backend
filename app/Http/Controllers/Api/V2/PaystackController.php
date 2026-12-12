<?php


namespace App\Http\Controllers\Api\V2;

use App\Models\CombinedOrder;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Paystack;

class PaystackController extends Controller
{

    public function init(Request $request)
    {
        if ($request->payment_type === 'wallet_payment') {
            $request->merge(['payment_type' => 'paystack']);
            return app(CustomerPaymentController::class)->recharge($request);
        }
        if ($request->payment_type === 'order_re_payment') {
            $request->merge(['payment_type' => 'paystack']);
            return app(CustomerPaymentController::class)->payOrder($request);
        }
        abort(422, 'Use the authenticated order/pay or wallet/recharge endpoint.');
    }

    // the callback function is in the main controller of web | paystackcontroller

    public function payment_success(Request $request)
    {
        return response()->json(['result' => false, 'message' => 'Client-submitted payment success is no longer accepted. Use the verified Paystack callback or signed webhook.'], 410);
    }
}
