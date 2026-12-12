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
        if (in_array($request->user_type, ['customer', 'delivery_boy'], true)) {
            $request->validate(['email_or_phone' => 'required|email', 'send_code_by' => 'required|in:email']);
            app(\App\Services\CustomerPasswordReset::class)->send($request->email_or_phone, $request->user_type);
            return response()->json(['result' => true, 'message' => 'If the account exists, a reset code has been sent.']);
        }
        if ($request->send_code_by == 'email') {
            $user = User::where('email', $request->email_or_phone)
                ->when($request->user_type === 'seller', fn ($query) => $query->where('user_type', 'seller'))
                ->first();
        } else {
            $user = User::where('user_type', $request->user_type)->where('phone', $request->email_or_phone)->first();
        }


        if (!$user) {
            return response()->json([
                'result' => false,
                'message' => translate('User is not found')
            ], 404);
        }

        if ($user) {
            $user->verification_code = rand(100000, 999999);
            $user->save();
            if ($request->send_code_by == 'phone') {

                $otpController = new OTPVerificationController();
                $otpController->send_code($user);
            } else {
                try {

                    $user->notify(new AppEmailVerificationNotification());
                } catch (\Exception $e) {
                }
            }
        }

        return response()->json([
            'result' => true,
            'message' => translate('A code is sent')
        ], 200);
    }

    public function confirmReset(Request $request)
    {
        $request->validate(['user_type' => 'required|in:customer,seller,delivery_boy', 'email_or_phone' => 'required|string|max:255', 'verification_code' => 'required|digits:6', 'password' => 'required|string|min:8|confirmed']);
        if (in_array($request->user_type, ['customer', 'delivery_boy'], true)) {
            $request->validate([
                'email_or_phone' => 'required|email',
                'verification_code' => 'required|digits:6',
                'password' => 'required|string|min:8|confirmed',
            ]);
            app(\App\Services\CustomerPasswordReset::class)->reset($request->email_or_phone, $request->verification_code, $request->password, $request->user_type);
            return response()->json(['result' => true, 'message' => 'Your password is reset. Please log in.']);
        }
        if ($request->user_type === 'seller') {
            $request->validate([
                'email_or_phone' => 'required|email',
                'verification_code' => 'required|digits:6',
                'password' => 'required|string|min:6|confirmed',
            ]);
        }
        $user = User::where('verification_code', $request->verification_code)
            ->when($request->user_type === 'seller', fn ($query) => $query
                ->where('user_type', 'seller')->where('email', $request->email_or_phone))
            ->first();

        if ($user != null) {
            $user->verification_code = null;
            $user->password = Hash::make($request->password);
            $user->save();
            return response()->json([
                'result' => true,
                'message' => translate('Your password is reset.Please login'),
            ], 200);
        } else {
            return response()->json([
                'result' => false,
                'message' => translate('No user is found'),
            ], 200);
        }
    }

    public function resendCode(Request $request)
    {
        $request->validate(['user_type' => 'required|in:customer,seller,delivery_boy', 'email_or_phone' => 'required|string|max:255']);
        if (in_array($request->user_type, ['customer', 'delivery_boy'], true)) {
            $request->validate(['email_or_phone' => 'required|email', 'verify_by' => 'required|in:email']);
            app(\App\Services\CustomerPasswordReset::class)->send($request->email_or_phone, $request->user_type);
            return response()->json(['result' => true, 'message' => 'If the account exists, a reset code has been sent.']);
        }

        if ($request->verify_by == 'email') {
            $user = User::where('email', $request->email_or_phone)
                ->when($request->user_type === 'seller', fn ($query) => $query->where('user_type', 'seller'))
                ->first();
        } else {
            $user = User::where('user_type', $request->user_type)->where('phone', $request->email_or_phone)->first();
        }


        if (!$user) {
            return response()->json([
                'result' => false,
                'message' => translate('User is not found')
            ], 404);
        }

        $user->verification_code = rand(100000, 999999);
        $user->save();

        if ($request->verify_by == 'email') {
            $user->notify(new AppEmailVerificationNotification());
        } else {
            $otpController = new OTPVerificationController();
            $otpController->send_code($user);
        }



        return response()->json([
            'result' => true,
            'message' => translate('A code is sent again'),
        ], 200);
    }
}
