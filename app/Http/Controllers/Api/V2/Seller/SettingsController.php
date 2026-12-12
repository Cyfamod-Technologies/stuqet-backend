<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Models\Address;
use App\Models\Shop;
use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    private function seller(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->user_type === 'seller' && !$user->banned, 403, 'Sign in with an active seller account to access this page.');
        return $user;
    }

    public function updateProfile(Request $request)
    {
        $user = $this->seller($request);
        $input = $request->validate([
            'name' => 'sometimes|required|string|max:255', 'phone' => 'sometimes|required|string|max:20',
            'current_password' => 'required_with:new_password|string',
            'new_password' => 'sometimes|required|string|min:8|same:confirm_password',
            'confirm_password' => 'required_with:new_password|string',
        ]);
        if (isset($input['new_password']) && !Hash::check($input['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is incorrect.']);
        }
        if (isset($input['phone'])) $input['phone'] = \App\Support\SellerPhone::normalize($input['phone']);
        return DB::transaction(function () use ($user, $input) {
            foreach (['name', 'phone'] as $field) if (array_key_exists($field, $input)) $user->$field = $input[$field];
            if (isset($input['new_password'])) $user->password = Hash::make($input['new_password']);
            $user->save();
            if (isset($input['new_password'])) {
                // Keep this device signed in, revoke other API sessions.
                $user->tokens()->where('id', '!=', $user->currentAccessToken()?->id ?? 0)->delete();
            }
            return response()->json(['result' => true, 'message' => 'Profile updated successfully', 'user' => ['name' => $user->name, 'phone' => $user->phone]]);
        });
    }

    public function updateShop(Request $request)
    {
        $user = $this->seller($request);
        $shop = Shop::where('user_id', $user->id)->firstOrFail();
        $input = $request->validate([
            'name' => 'sometimes|required|string|max:200', 'address' => 'sometimes|required|string|max:500',
            'phone' => 'sometimes|nullable|string|max:20', 'shipping_cost' => 'sometimes|numeric|min:0',
            'meta_title' => 'sometimes|nullable|string|max:255', 'meta_description' => 'sometimes|nullable|string|max:5000',
            'logo' => 'sometimes|nullable|integer', 'sliders' => ['sometimes', 'nullable', 'regex:/^\d+(,\d+)*$/'],
            'facebook' => 'sometimes|nullable|url|max:255', 'instagram' => 'sometimes|nullable|url|max:255',
            'twitter' => 'sometimes|nullable|url|max:255', 'youtube' => 'sometimes|nullable|url|max:255', 'google' => 'sometimes|nullable|url|max:255',
            'cash_on_delivery_status' => 'sometimes|boolean', 'bank_payment_status' => 'sometimes|boolean',
            'bank_name' => 'sometimes|nullable|string|max:255', 'bank_acc_name' => 'sometimes|nullable|string|max:200',
            'bank_acc_no' => 'sometimes|nullable|string|max:50', 'bank_routing_no' => 'sometimes|nullable|string|regex:/^[0-9]{3,10}$/',
            'delivery_pickup_latitude' => 'sometimes|nullable|numeric|between:-90,90',
            'delivery_pickup_longitude' => 'sometimes|nullable|numeric|between:-180,180',
        ]);
        if (!empty($input['logo']) && (string) $input['logo'] !== (string) $shop->logo) $this->ownedImage($input['logo'], $user->id, 'logo');
        if (!empty($input['sliders'])) foreach (explode(',', $input['sliders']) as $id) $this->ownedImage($id, $user->id, 'sliders');
        if (($input['bank_payment_status'] ?? $shop->bank_payment_status) == 1) {
            foreach (['bank_name', 'bank_acc_name', 'bank_acc_no'] as $field) {
                if (trim((string) (array_key_exists($field, $input) ? $input[$field] : $shop->$field)) === '') {
                    throw ValidationException::withMessages([$field => 'Complete your bank details before enabling bank payment.']);
                }
            }
        }
        // Verification is bound to the exact saved bank code and account number.
        $bankChanged = collect(['bank_routing_no', 'bank_acc_no', 'bank_acc_name', 'bank_name'])->contains(fn ($field) => array_key_exists($field, $input) && (string) $input[$field] !== (string) $shop->$field);
        if ($bankChanged) {
            $code = (string) ($input['bank_routing_no'] ?? $shop->bank_routing_no);
            $number = (string) ($input['bank_acc_no'] ?? $shop->bank_acc_no);
            $request->validate(['bank_acc_no' => ['required', 'string', 'digits:10'], 'bank_routing_no' => ['required', 'string', 'regex:/^[0-9]{3,10}$/']]);
            $resolved = app(\App\Services\SellerBankAccount::class)->resolve($code, $number);
            $info = json_decode($shop->business_info ?? '{}', true) ?: [];
            $info['bank_verification'] = ['bank_code' => $code, 'account_number' => $number, 'account_name' => $resolved['account_name'], 'verified_at' => now()->toISOString()];
            $shop->business_info = json_encode($info);
            $input['bank_acc_name'] = $resolved['account_name'];
        }
        foreach ($input as $field => $value) $shop->$field = $value;
        // Updating one card must not erase settings belonging to another card.
        $shop->save();
        return response()->json(['result' => true, 'message' => 'Shop settings saved']);
    }

    private function ownedImage($id, $userId, string $field): void
    {
        if (!Upload::whereKey($id)->where('user_id', $userId)->where('type', 'image')->exists()) {
            throw ValidationException::withMessages([$field => 'Choose an image uploaded by your account.']);
        }
    }

    public function updateBanner(Request $request)
    {
        $user = $this->seller($request);
        $shop = Shop::where('user_id', $user->id)->firstOrFail();
        $input = $request->validate(['top_banner_image' => 'sometimes|nullable|integer', 'top_banner_link' => 'sometimes|nullable|url|max:2000']);
        if (!empty($input['top_banner_image'])) $this->ownedImage($input['top_banner_image'], $user->id, 'top_banner_image');
        foreach ($input as $field => $value) $shop->$field = $value;
        $shop->save();
        return response()->json(['result' => true, 'message' => 'Banner saved']);
    }

    private function addressData(Address $address): array
    {
        return [
            'id' => $address->id, 'address' => $address->address,
            'countryId' => $address->country_id, 'country' => $address->country?->name ?? '',
            'stateId' => $address->state_id, 'state' => $address->state?->name ?? '',
            'cityId' => $address->city_id, 'city' => $address->city?->name ?? '',
            'phone' => $address->phone ?? '', 'isDefault' => (bool) $address->set_default,
        ];
    }

    public function addresses(Request $request)
    {
        $user = $this->seller($request);
        return response()->json(['data' => Address::with(['country', 'city', 'state'])->where('user_id', $user->id)->orderByDesc('set_default')->orderByDesc('id')->get()->map(fn ($address) => $this->addressData($address))]);
    }

    public function saveAddress(Request $request)
    {
        $user = $this->seller($request);
        $countryId = is_scalar($request->input('country_id')) ? $request->input('country_id') : 0;
        $stateId = is_scalar($request->input('state_id')) ? $request->input('state_id') : 0;
        $input = $request->validate([
            'id' => 'nullable|integer', 'address' => 'required|string|max:255', 'phone' => 'required|string|max:20',
            'country_id' => ['bail', 'required', 'integer', \Illuminate\Validation\Rule::exists('countries', 'id')->where('status', 1)],
            'state_id' => ['bail', 'required', 'integer', \Illuminate\Validation\Rule::exists('states', 'id')->where('country_id', $countryId)->where('status', 1)],
            'city_id' => ['bail', 'required', 'integer', \Illuminate\Validation\Rule::exists('cities', 'id')->where('state_id', $stateId)->where('country_id', $countryId)->where('status', 1)],
        ]);
        $address = isset($input['id']) ? Address::where('user_id', $user->id)->findOrFail($input['id']) : new Address;
        $address->user_id = $user->id;
        if ($address->exists && (int) $address->city_id !== (int) $input['city_id']) $address->area_id = null;
        foreach (['address', 'country_id', 'state_id', 'city_id', 'phone'] as $field) $address->$field = $input[$field];
        if (!$address->exists) $address->set_default = Address::where('user_id', $user->id)->exists() ? 0 : 1;
        $address->save();
        return response()->json(['result' => true, 'data' => $this->addressData($address)]);
    }

    public function deleteAddress(Request $request, $id)
    {
        $user = $this->seller($request);
        Address::where('user_id', $user->id)->findOrFail($id)->delete();
        return response()->json(['result' => true]);
    }

    public function defaultAddress(Request $request, $id)
    {
        $user = $this->seller($request);
        DB::transaction(function () use ($user, $id) {
            // Serialize default changes for one account.
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $address = Address::where('user_id', $user->id)->findOrFail($id);
            Address::where('user_id', $user->id)->update(['set_default' => 0]);
            $address->set_default = 1;
            $address->save();
        });
        return response()->json(['result' => true]);
    }
}
