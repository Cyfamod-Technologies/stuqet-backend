<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Services\SellerEmailVerification;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function status(Request $request, SellerEmailVerification $verification)
    {
        $request->validate(['verification_token' => 'required|string|size:64']);
        return $verification->handle($request->verification_token, 'status');
    }

    public function confirm(Request $request, SellerEmailVerification $verification)
    {
        $request->validate(['verification_token' => 'required|string|size:64', 'purpose' => 'required|in:account,school', 'code' => 'required|digits:6']);
        return $verification->handle($request->verification_token, 'confirm', $request->purpose, $request->code);
    }

    public function resend(Request $request, SellerEmailVerification $verification)
    {
        $request->validate(['verification_token' => 'required|string|size:64', 'purpose' => 'required|in:account,school']);
        return $verification->handle($request->verification_token, 'resend', $request->purpose);
    }
}
