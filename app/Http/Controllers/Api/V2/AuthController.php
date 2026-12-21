<?php

/** @noinspection PhpUndefinedClassInspection */

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\OTPVerificationController;
use App\Mail\GuestAccountOpeningMailManager;
use App\Models\Address;
use Illuminate\Http\Request;
use App\Models\User;
use App\Notifications\AppEmailVerificationNotification;
use Hash;
use Socialite;
use App\Models\Cart;
use App\Rules\Recaptcha;
use App\Utility\EmailUtility;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
use Mail;

class AuthController extends Controller
{
    public function signup(Request $request)
    {
        $messages = array(
            'name.required' => translate('Name is required'),
            'email_or_phone.required' => $request->register_by == 'email' ? translate('Email is required') : translate('Phone is required'),
            'email_or_phone.email' => translate('Email must be a valid email address'),
            'email_or_phone.numeric' => translate('Phone must be a number.'),
            'email_or_phone.unique' => $request->register_by == 'email' ? translate('The email has already been taken') : translate('The phone has already been taken'),
            'password.required' => translate('Password is required'),
            'password.confirmed' => translate('Password confirmation does not match'),
            'password.min' => translate('Minimum 6 digits required for password')
        );
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'register_by' => 'required|in:email,phone',
            'phone' => 'nullable|string|max:32',
            'password' => 'required|min:6|confirmed',
            'email_or_phone' => [
                'required',
                Rule::when($request->register_by === 'email', ['email', 'unique:users,email']),
                Rule::when($request->register_by === 'phone', ['numeric', 'unique:users,phone']),
            ],
            'g-recaptcha-response' => [
                Rule::when(get_setting('google_recaptcha') == 1 && get_setting('recaptcha_customer_register') == 1 , ['required', new Recaptcha()], ['sometimes'])
            ]
        ], $messages);

        if ($validator->fails()) {
            return response()->json([
                'result' => false,
                'message' => $validator->errors()->all(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = new User();
        $user->name = $request->name;
        $user->user_type = 'customer';
        if ($request->register_by === 'email') {
            $user->phone = $request->phone;
        }
        if ($request->register_by == 'email') {

            $user->email = $request->email_or_phone;
        }
        if ($request->register_by == 'phone') {
            $user->phone = $request->email_or_phone;
        }
        $user->password = bcrypt($request->password);
        $user->verification_code = random_int(100000, 999999);
        $user->save();


        // Customer email ownership is required independently of the legacy web setting.
        $user->email_verified_at = null;
        $deliveryFailed = false;

        if ($user->email_verified_at == null) {
            if ($request->register_by == 'email') {
                try {
                    \Illuminate\Support\Facades\Cache::put('customer-email-code-expiry:'.$user->id, now()->addMinutes(10)->timestamp, 600);
                    $user->notify(new AppEmailVerificationNotification());
                } catch (\Exception $e) {
                    $deliveryFailed = true;
                }
            } else {
                $otpController = new OTPVerificationController();
                $otpController->send_code($user);
            }
        }

        $user->save();

        $tempUserId = $request->has('temp_user_id') ? $request->temp_user_id : null;
        $response = $this->loginSuccess($user, '', $tempUserId);
        $data = $response->getData(true);
        $data['delivery_failed'] = $deliveryFailed;
        return $response->setData($data);
    }

    public function resendCode()
    {
        $user = auth()->user();
        $user->verification_code = random_int(100000, 999999);
        $user->save();

        if ($user->email) {
            try {
                \Illuminate\Support\Facades\Cache::put('customer-email-code-expiry:'.$user->id, now()->addMinutes(10)->timestamp, 600);
                $user->notify(new AppEmailVerificationNotification());
            } catch (\Exception $e) {
                return response()->json(['result' => false, 'code' => 'verification_delivery_failed', 'message' => 'Verification email could not be sent. Please retry.'], 503);
            }
        } else {
            $otpController = new OTPVerificationController();
            $otpController->send_code($user);
        }

        $user->save();

        return response()->json([
            'result' => true,
            'message' => translate('Verification code is sent again'),
        ], 200);
    }

    public function confirmCode(Request $request)
    {
        $user = auth()->user();

        $request->validate(['verification_code' => 'required|digits:6']);

        if (\Illuminate\Support\Facades\Cache::get('customer-email-code-expiry:'.$user->id, 0) < now()->timestamp) return response()->json(['result' => false, 'message' => 'This verification code has expired. Request a new code.'], 422);

        if ($user->verification_code !== null && hash_equals((string) $user->verification_code, (string) $request->verification_code)) {
            $user->email_verified_at = date('Y-m-d H:i:s');
            $user->verification_code = null;
            $user->save();
            return response()->json([
                'result' => true,
                'message' => translate('Your account is now verified'),
            ], 200);
        } else {
            return response()->json([
                'result' => false,
                'message' => translate('Code does not match, you can request for resending the code'),
            ], 200);
        }
    }

    public function login(Request $request)
    {
        $request->validate(['platform' => 'sometimes|required|in:stuqet,stufood']);
        if ($request->filled('platform')) $request->validate(['user_type' => 'required|in:seller']);
        $messages = array(
            'email.required' => $request->login_by == 'email' ? translate('Email is required') : translate('Phone is required'),
            'email.email' => translate('Email must be a valid email address'),
            'email.numeric' => translate('Phone must be a number.'),
            'password.required' => translate('Password is required'),
        );
        $validator = Validator::make($request->all(), [
            'password' => 'required',
            'login_by' => 'required',
            'email' => [
                'required',
                Rule::when($request->login_by === 'email', ['email', 'required']),
                Rule::when($request->login_by === 'phone', ['numeric', 'required']),
            ],
            'g-recaptcha-response' => [
                Rule::when(get_setting('google_recaptcha') == 1 && get_setting($request['recaptcha_action']) == 1, ['required', new Recaptcha()], ['sometimes'])
            ]
        ], $messages);

        if ($validator->fails()) {
            return response()->json([
                'result' => false,
                'message' => $validator->errors()->all()
            ]);
        }

        $delivery_boy_condition = $request->has('user_type') && $request->user_type == 'delivery_boy';
        $seller_condition = $request->has('user_type') && $request->user_type == 'seller';
        $req_email = $request->email;

        if ($delivery_boy_condition) {
            $user = User::whereIn('user_type', ['delivery_boy'])
                ->where(function ($query) use ($req_email) {
                    $query->where('email', $req_email)
                        ->orWhere('phone', $req_email);
                })
                ->first();
        } elseif ($seller_condition) {
            $user = User::whereIn('user_type', ['seller'])
                ->where(function ($query) use ($req_email) {
                    $query->where('email', $req_email)
                        ->when(!str_contains($req_email, '@') && \App\Support\SellerPhone::normalize($req_email) !== '', fn ($q) => $q->orWhere('phone', \App\Support\SellerPhone::normalize($req_email)));
                })
                ->first();
        } else {
            $user = User::whereIn('user_type', $request->filled('user_type') ? ['customer'] : ['customer', 'delivery_boy'])
                ->where(function ($query) use ($req_email) {
                    $query->where('email', $req_email)
                        ->orWhere('phone', $req_email);
                })
                ->first();
        }
        if ($user != null) {
            if (!$user->banned) {
                if (Hash::check($request->password, $user->password)) {
                    if ($seller_condition && \App\Services\SellerEmailVerification::required($user)) {
                        return response()->json(app(\App\Services\SellerEmailVerification::class)->start($user), 202);
                    }
                    $registrationApprovalPending = $user->user_type == 'seller'
                        && Schema::hasColumn('shops', 'registration_approval')
                        && $user->shop
                        && (int) $user->shop->registration_approval === 0;

                    if ($registrationApprovalPending) {
                        return response()->json(['result' => false, 'message' => translate('Your seller account is under review. We will notify you once approved.'), 'code' => 'under_review', 'user' => null], 401);
                    }else{
                        if ($seller_condition && $request->filled('platform')) return app(\App\Services\SellerPlatformVerification::class)->login($user, $request->platform);
                        $tempUserId = $request->has('temp_user_id') ? $request->temp_user_id : null;
                        return $this->loginSuccess($user,'', $tempUserId);
                    }

                } else {
                    return response()->json(['result' => false, 'message' => translate('Unauthorized'), 'user' => null], 401);
                }
            } else {
                return response()->json(['result' => false, 'message' => translate('User is banned'), 'code' => 'suspended', 'user' => null], 401);
            }
        } else {
            return response()->json(['result' => false, 'message' => translate('User not found'), 'user' => null], 401);
        }
    }

    public function user(Request $request)
    {
        $user = $request->user();
        $data = $user->makeHidden(['verification_code'])->toArray();
        $data['email_verified'] = $user->email_verified_at !== null;
        $school = $user->school_id ? \App\Models\School::find($user->school_id) : null;
        $data['school'] = $school ? ['id' => $school->id, 'name' => $school->name, 'code' => $school->code] : null;
        $data['interests'] = $user->food_interests ?? [];
        $data['avatar_url'] = $user->avatar_original ? uploaded_asset($user->avatar_original) : $user->avatar;
        $ability = collect($user->currentAccessToken()?->abilities ?? [])->first(fn ($value) => str_starts_with($value, 'seller:onboarding:'));
        if ($ability) { unset($data['shop']); $data['platform'] = substr($ability, strlen('seller:onboarding:')); $data['onboarding_required'] = true; }
        return response()->json($data);
    }

    public function logout(Request $request)
    {

        $user = $request->user();
        $user->tokens()->where('id', $user->currentAccessToken()->id)->delete();

        return response()->json([
            'result' => true,
            'message' => translate('Successfully logged out')
        ]);
    }

    public function socialLogin(Request $request)
    {
        if (!$request->provider) {
            return response()->json([
                'result' => false,
                'message' => translate('User not found'),
                'user' => null
            ]);
        }

        switch ($request->social_provider) {
            case 'facebook':
                $social_user = Socialite::driver('facebook')->fields([
                    'name',
                    'first_name',
                    'last_name',
                    'email'
                ]);
                break;
            case 'google':
                $social_user = Socialite::driver('google')
                    ->scopes(['profile', 'email']);
                break;
            case 'twitter':
                $social_user = Socialite::driver('twitter');
                break;
            case 'apple':
                $social_user = Socialite::driver('sign-in-with-apple')
                    ->scopes(['name', 'email']);
                break;
            default:
                $social_user = null;
        }
        if ($social_user == null) {
            return response()->json(['result' => false, 'message' => translate('No social provider matches'), 'user' => null]);
        }

        if ($request->social_provider == 'twitter') {
            $social_user_details = $social_user->userFromTokenAndSecret($request->access_token, $request->secret_token);
        } else {
            $social_user_details = $social_user->userFromToken($request->access_token);
        }

        if ($social_user_details == null) {
            return response()->json(['result' => false, 'message' => translate('No social account matches'), 'user' => null]);
        }

        $existingUserByProviderId = User::where('provider_id', $request->provider)->first();

        if ($existingUserByProviderId) {
            $existingUserByProviderId->access_token = $social_user_details->token;
            if ($request->social_provider == 'apple') {
                $existingUserByProviderId->refresh_token = $social_user_details->refreshToken;
                if (!isset($social_user->user['is_private_email'])) {
                    $existingUserByProviderId->email = $social_user_details->email;
                }
            }
            $existingUserByProviderId->save();
            return $this->loginSuccess($existingUserByProviderId);
        } else {
            $existing_or_new_user = User::firstOrNew(
                [['email', '!=', null], 'email' => $social_user_details->email]
            );

            // $existing_or_new_user->user_type = 'customer';
            $existing_or_new_user->provider_id = $social_user_details->id;

            if (!$existing_or_new_user->exists) {
                if ($request->social_provider == 'apple') {
                    if ($request->name) {
                        $existing_or_new_user->name = $request->name;
                    } else {
                        $existing_or_new_user->name = 'Apple User';
                    }
                } else {
                    $existing_or_new_user->name = $social_user_details->name;
                }
                $existing_or_new_user->email = $social_user_details->email;
                $existing_or_new_user->email_verified_at = date('Y-m-d H:m:s');
            }

            $existing_or_new_user->save();

            return $this->loginSuccess($existing_or_new_user);
        }
    }

    // Guest user Account Create
    public function guestUserAccountCreate(Request $request)
    {
        $success = 1;
        $password = substr(hash('sha512', rand()), 0, 8);
        $isEmailVerificationEnabled = 1;

        // User Create
        $user = new User();
        $user->name = $request->name;
        $user->email = $request->email;
        $user->phone = addon_is_activated('otp_system') ? $request->phone : null;
        $user->password = Hash::make($password);
        $user->user_type = 'customer';
        $user->verification_code = random_int(100000, 999999);
        $user->email_verified_at = null;
        $user->save();

        // Account Opening and verification(if activated) eamil send
        try {
            EmailUtility::customer_registration_email('registration_from_system_email_to_customer', $user, $password);
        } catch (\Exception $e) {
            $success = 0;
            $user->delete();
        }

        if($success == 0){
            return response()->json([
                'result' => false,
                'message' => translate('Something went wrong!')
            ]);
        }

        if($isEmailVerificationEnabled == 1){
            \Illuminate\Support\Facades\Cache::put('customer-email-code-expiry:'.$user->id, now()->addMinutes(10)->timestamp, 600);
            $user->notify(new AppEmailVerificationNotification());
        }
        
        // User Address Create
        $address = new Address();
        $address->user_id       = $user->id;
        $address->address       = $request->address;
        $address->country_id    = $request->country_id;
        $address->state_id      = $request->state_id;
        $address->city_id       = $request->city_id;
        $address->postal_code   = $request->postal_code;
        $address->phone         = $request->phone;
        $address->longitude     = $request->longitude;
        $address->latitude      = $request->latitude;
        $address->save();

        if($request->has('billing_address') || ($request->has('set_billing') && $request->set_billing == 1)){
            $billing_address = new Address();
            $billing_address->user_id       = $user->id;
            $billing_address->address       = $request->billing_address ?? $request->address;
            $billing_address->country_id    = $request->billing_country_id ?? $request->country_id;
            $billing_address->state_id      = $request->billing_state_id ?? $request->state_id;
            $billing_address->city_id       = $request->billing_city_id ?? $request->city_id;
            $billing_address->postal_code   = $request->billing_postal_code ?? $request->postal_code;
            $billing_address->phone         = $request->billing_phone ?? $request->phone;
            $billing_address->longitude     = $request->billing_longitude ?? $request->longitude;
            $billing_address->latitude      = $request->billing_latitude ?? $request->latitude;
            $billing_address->save();
        }

        Cart::where('temp_user_id', $request->temp_user_id)
            ->update([
                'user_id' => $user->id,
                'temp_user_id' => null,
                'address_id' => $address->id,
                'billing_address' => isset($billing_address) ? $billing_address->id : null
            ]);

        //create token
        $user->createToken('tokens')->plainTextToken;

        return $this->loginSuccess($user);
    }

    public function loginSuccess($user, $token = null, $tempUserId = null, array $context = [])
    {

        if (!$token) {
            $abilities = ['*'];
            if ($user->user_type === 'seller' && $user->shop && ($platform = array_search($user->shop->business_category, \App\Services\SellerPlatformVerification::CATEGORIES, true))) {
                $abilities = ['seller:platform:'.$platform, 'seller:shop:'.$user->shop->id];
            }
            $token = $user->createToken('API Token', $abilities)->plainTextToken;
        }

        if($tempUserId != null){
            Cart::where('temp_user_id', $tempUserId)
                ->update([
                    'user_id' => $user->id,
                    'temp_user_id' => null
                ]);
        }

         if($user->user_type == 'seller'){
            \Log::channel('seller_login')->info('Seller Logged In', [
                'user_id' => $user->id,
                'email' => $user->email,
                'time' => now()->toDateTimeString()
            ]);
        }

        return response()->json([
            ...$context,
            'result' => true,
            'message' => translate('Successfully logged in'),
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_at' => $context['expires_at'] ?? null,
            'user' => [
                'id' => $user->id,
                'type' => $user->user_type,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'avatar_original' => uploaded_asset($user->avatar_original),
                'phone' => $user->phone,
                'business_category' => $user->user_type === 'seller' ? $user->shop?->business_category : null,
                'student_status' => $user->user_type === 'seller' ? $user->shop?->student_status : null,
                'school_id' => $user->user_type === 'seller' ? $user->shop?->school_id : $user->school_id,
                'email_verified' => $user->email_verified_at != null
            ]
        ]);
    }


    protected function loginFailed()
    {

        return response()->json([
            'result' => false,
            'message' => translate('Login Failed'),
            'access_token' => '',
            'token_type' => '',
            'expires_at' => null,
            'user' => [
                'id' => 0,
                'type' => '',
                'name' => '',
                'email' => '',
                'avatar' => '',
                'avatar_original' => '',
                'phone' => ''
            ]
        ]);
    }


    public function account_deletion()
    {
        if (auth()->user()) {
            Cart::where('user_id', auth()->user()->id)->delete();
        }
        $auth_user = auth()->user();
        $auth_user->tokens()->where('id', $auth_user->currentAccessToken()->id)->delete();
        $auth_user->customer_products()->delete();

        User::destroy(auth()->user()->id);

        return response()->json([
            "result" => true,
            "message" => translate('Your account deletion successfully done')
        ]);
    }

    public function getUserInfoByAccessToken(Request $request)
    {
        $token = PersonalAccessToken::findToken($request->access_token);
        if (!$token) {
            return $this->loginFailed();
        }
        $user = $token->tokenable;

        if ($user == null) {
            return $this->loginFailed();
        }

        return $this->loginSuccess($user, $request->access_token);
    }
}
