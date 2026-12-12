<?php

namespace App\Http\Controllers\Api\V2;

use App\Notifications\AppEmailVerificationNotification;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\PasswordReset;
use App\Notifications\PasswordResetRequest;
use Illuminate\Support\Str;
use App\Http\Controllers\OTPVerificationController;
use App\Rules\Recaptcha;
use Hash;
use Illuminate\Validation\Rule;

class PasswordResetController extends Controller
{
    public function forgetRequest(Request $request)
    {
        $request->validate(['user_type' => 'required|in:customer,seller,delivery_boy', 'email_or_phone' => 'required|string|max:255']);

         // validate recaptcha
        $request->validate([
            'g-recaptcha-response' => [
                Rule::when(get_setting('google_recaptcha') == 1 && get_setting('recaptcha_forgot_password') == 1, ['required', new Recaptcha()], ['sometimes'])
            ],
        ]);
        $request->validate(['email_or_phone' => 'required|email', 'send_code_by' => 'required|in:email']);
        app(\App\Services\CustomerPasswordReset::class)->send($request->email_or_phone, $request->user_type);
        return response()->json(['result' => true, 'message' => 'If the account exists, a reset code has been sent.']);
    }

    public function confirmReset(Request $request)
    {
        $request->validate(['user_type' => 'required|in:customer,seller,delivery_boy', 'email_or_phone' => 'required|string|max:255', 'verification_code' => 'required|digits:6', 'password' => 'required|string|min:8|confirmed']);
        $request->validate(['email_or_phone' => 'required|email']);
        app(\App\Services\CustomerPasswordReset::class)->reset($request->email_or_phone, $request->verification_code, $request->password, $request->user_type);
        return response()->json(['result' => true, 'message' => 'Your password is reset. Please log in.']);
    }

    public function resendCode(Request $request)
    {
        $request->validate(['user_type' => 'required|in:customer,seller,delivery_boy', 'email_or_phone' => 'required|string|max:255']);
        $request->validate(['email_or_phone' => 'required|email', 'verify_by' => 'required|in:email']);
        app(\App\Services\CustomerPasswordReset::class)->send($request->email_or_phone, $request->user_type);
        return response()->json(['result' => true, 'message' => 'If the account exists, a reset code has been sent.']);
    }
}
