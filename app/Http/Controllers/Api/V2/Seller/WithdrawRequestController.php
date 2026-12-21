<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Resources\V2\Seller\SellerWithdrawResource;
use Illuminate\Http\Request;
use App\Models\SellerWithdrawRequest;
use Auth;

class WithdrawRequestController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        abort_unless(auth()->user()?->user_type === 'seller' && !auth()->user()->banned, 403, 'Sign in with an active seller account to access this page.');
        $seller_withdraw_requests = SellerWithdrawRequest::where('user_id', auth()->user()->id)->latest()->paginate(10);
        return SellerWithdrawResource::collection($seller_withdraw_requests);
    }


    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->user_type === 'seller' && !$user->banned, 403, 'Sign in with an active seller account to access this page.');
        $minimum = max(0, (float) get_setting('minimum_seller_amount_withdraw', 5000));
        $input = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'min:'.$minimum], 'message' => 'nullable|string|max:240']);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($user, $input) {
            $shop = \App\Models\Shop::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            if (!\App\Support\VerifiedSellerBank::check($shop)) throw \Illuminate\Validation\ValidationException::withMessages(['bank_acc_no' => 'Verify your bank details in shop settings before requesting a withdrawal.']);
            $reserved = SellerWithdrawRequest::where('user_id', $user->id)->where('status', 0)->sum('amount');
            $available = max(0, round($shop->admin_to_pay - $reserved, 2));
            if ($input['amount'] > $available) {
                throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'That amount exceeds your available balance after pending withdrawals.']);
            }
            $withdrawal = new SellerWithdrawRequest;
            $withdrawal->user_id = $user->id;
            if (\Illuminate\Support\Facades\Schema::hasColumn('seller_withdraw_requests', 'shop_id')) $withdrawal->shop_id = $shop->id;
            $withdrawal->amount = $input['amount'];
            $withdrawal->message = $input['message'] ?? '';
            $withdrawal->status = 0;
            $withdrawal->viewed = 0;
            $withdrawal->save();
            return response()->json(['result' => true, 'message' => 'Withdrawal request submitted'], 201);
        });
    }
}
