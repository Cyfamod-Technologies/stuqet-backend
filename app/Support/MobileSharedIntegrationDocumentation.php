<?php

namespace App\Support;

/** Document shared services as mobile contracts, without parallel Stufood endpoints. */
class MobileSharedIntegrationDocumentation
{
    private static function response(array $example, string $description): array
    {
        return ['description' => $description, 'content' => ['application/json' => MobileCommerceDocumentation::json($example)]];
    }

    private static function body(array &$op, array $example, array $required): void
    {
        $json = MobileCommerceDocumentation::json($example);
        $json['schema']['required'] = $required;
        $op['requestBody'] = ['required' => true, 'content' => ['application/json' => $json]];
    }

    public static function apply(string $uri, string $verb, array &$op): void
    {
        $lookup = match ($uri) {
            '/api/v2/countries' => ['id' => 41, 'code' => 'NG', 'name' => 'Nigeria', 'status' => 1],
            '/api/v2/states', '/api/v2/states-by-country/{country_id}' => ['id' => 51, 'country_id' => 41, 'name' => 'Lagos'],
            '/api/v2/cities', '/api/v2/cities-by-state/{state_id}', '/api/v2/cities-by-country/{country_id}' => ['id' => 61, 'country_id' => 41, 'state_id' => 51, 'name' => 'Yaba', 'cost' => 0.0],
            '/api/v2/areas-by-city/{city_id}' => ['id' => 71, 'city_id' => 61, 'name' => 'Campus gate', 'cost' => 0.0],
            default => null,
        };
        if ($lookup !== null) {
            $op['description'] = 'Shared existing address catalog used by the web profile and Stufood. Returns active records. IDs are illustrative; always use IDs from the response. Choose country, then state, then city; clear dependent selections when the parent changes. Optional name filters the response.';
            $op['responses']['200'] = self::response(['data' => [$lookup], 'success' => true, 'status' => 200], 'Existing location records. An empty data array is valid.');
            return;
        }
        $seller = str_starts_with($uri, '/api/v2/seller/addresses');
        $customer = str_starts_with($uri, '/api/v2/user/shipping/');
        if ($seller || $customer) {
            $op['description'] = 'Existing account-owned address book; shared country/state/city IDs and tables. Uses the same contract as the web profile. No separate Stufood location database or signup is required.';
            $op['responses']['401'] = ['description' => 'Missing or invalid Bearer token.'];
            $op['responses']['403'] = ['description' => 'Account role or platform restrictions.'];
            $op['responses']['404'] = ['description' => 'Address not found for the authenticated account.'];
            $op['responses']['422'] = ['description' => 'Invalid address fields or location hierarchy.'];
            $saved = $seller
                ? ['id' => 12, 'address' => 'Main gate', 'countryId' => 41, 'country' => 'Nigeria', 'stateId' => 51, 'state' => 'Lagos', 'cityId' => 61, 'city' => 'Yaba', 'phone' => '+2348000000000', 'isDefault' => true]
                : ['id' => 12, 'user_id' => 1, 'label' => 'Campus', 'address' => 'Main gate', 'country_id' => 41, 'state_id' => 51, 'city_id' => 61, 'area_id' => 0, 'country_name' => 'Nigeria', 'state_name' => 'Lagos', 'city_name' => 'Yaba', 'area_name' => null, 'postal_code' => '', 'phone' => '+2348000000000', 'set_default' => 1, 'set_billing' => 0, 'valid' => true];
            if (($seller && $verb === 'GET') || $uri === '/api/v2/user/shipping/address') {
                $op['responses']['200'] = self::response(['data' => [$saved]], 'Saved addresses owned by the current account; names are resolved from existing location relationships.');
            } elseif (($uri === '/api/v2/seller/addresses' && $verb === 'POST') || in_array($uri, ['/api/v2/user/shipping/create', '/api/v2/user/shipping/update'], true)) {
                $example = ['address' => 'Main gate', 'phone' => '+2348000000000', 'country_id' => 41, 'state_id' => 51, 'city_id' => 61];
                if ($seller || str_ends_with($uri, '/update')) $example['id'] = 12;
                $required = ['address', 'phone', 'country_id', 'state_id', 'city_id'];
                if (!$seller && str_ends_with($uri, '/update')) $required[] = 'id';
                if (!$seller) $example += ['label' => 'Campus', 'area_id' => null, 'postal_code' => ''];
                self::body($op, $example, $required);
                if ($seller) $op['description'] .= ' Omit id to create; include an owned id to edit. First seller address becomes default. Shop settings address is a separate free-text field.';
                else $op['description'] .= ' area_id is required only if the selected city has active areas; use areas-by-city to discover them.';
                $result = $seller ? ['result' => true, 'data' => $saved] : ['result' => true, 'message' => 'Shipping information has been saved'];
                if (str_ends_with($uri, '/create')) $result['id'] = 12;
                $op['responses']['200'] = self::response($result, 'Saved in the existing addresses table. Pass the customer address id to food checkout.');
            } elseif ($uri === '/api/v2/user/shipping/make_default') {
                self::body($op, ['id' => 12, 'set_billing' => false], ['id']);
                $op['responses']['200'] = self::response(['result' => true, 'message' => 'Default address updated'], 'Default shipping or billing address updated.');
            } elseif (str_contains($uri, '/destroy/') || str_contains($uri, '/set_default/') || $verb === 'DELETE') {
                $op['responses']['200'] = self::response(['result' => true], 'Owned address deleted or set as default.');
            }
            return;
        }
        if ($uri === '/api/v2/auth/resend_code') {
            $op['description'] = 'Send the current account a verification code through the existing Laravel mail notification and configured SMTP transport. Bearer token required; no SMTP fields or credentials belong in the app.';
            $op['responses']['200'] = self::response(['result' => true, 'message' => 'Verification code is sent again'], 'Verification code sent using existing mail configuration.');
            $op['responses']['503'] = self::response(['result' => false, 'code' => 'verification_delivery_failed', 'message' => 'Verification email could not be sent. Please retry.'], 'Configured mail delivery failed.');
            return;
        }
        if ($uri === '/api/v2/auth/confirm_code') {
            $op['description'] = 'Confirm the authenticated customer account email code from the existing mail service. Vendor registration uses its existing seller registration verification endpoints instead.';
            self::body($op, ['verification_code' => '123456'], ['verification_code']);
            $op['requestBody']['content']['application/json']['schema']['properties']['verification_code'] = ['type' => 'string', 'pattern' => '^[0-9]{6}$'];
            $op['responses']['200'] = self::response(['result' => true, 'message' => 'Email verified'], 'Check result: an incorrect code may also return HTTP 200 with result=false.');
            return;
        }
        if ($uri === '/api/v2/payment-types') {
            $op['description'] = 'Existing configured mobile online payment discovery (raw array). No gateway keys are returned. Use checkout/preview.payment_methods for the selected food shop, including wallet and cash. Empty array means no supported online gateway is available.';
            $op['responses']['200'] = self::response([['payment_type' => 'paystack', 'payment_type_key' => 'paystack', 'image' => 'https://example.test/public/assets/img/cards/paystack.png', 'name' => 'Paystack', 'title' => 'paystack', 'offline_payment_id' => 0, 'details' => '']], 'Online gateway metadata; list=offline returns an empty array.');
            return;
        }
        if ($uri === '/api/v2/order/pay' || $uri === '/api/v2/wallet/recharge') {
            $order = $uri === '/api/v2/order/pay';
            $op['description'] = 'Existing server-side payment integration; reuses configured gateway credentials and settlement. Open redirect_url in a browser/in-app browser. Only the backend callback/webhook verifies and settles payment. No payment secrets or client success flags are accepted.';
            $example = $order ? ['order_id' => 24, 'payment_type' => 'paystack'] : ['amount' => 500, 'payment_type' => 'paystack'];
            self::body($op, $example, array_keys($example));
            $op['requestBody']['content']['application/json']['schema']['properties']['payment_type']['enum'] = $order ? ['paystack', 'wallet'] : ['paystack'];
            if (!$order) $op['requestBody']['content']['application/json']['schema']['properties']['amount'] += ['minimum' => 500, 'maximum' => 500000, 'description' => 'NGN major units; backend converts to minor units.'];
            $op['responses']['200'] = self::response(['result' => true, 'redirect_url' => 'https://checkout.paystack.com/example'], 'Paystack returns checkout URL; a successful wallet order payment returns redirect_url=null.');
            $op['responses']['401'] = ['description' => 'Customer Bearer token required.'];
            $op['responses']['403'] = ['description' => 'Active customer account required.'];
            $op['responses']['404'] = ['description' => 'Order not owned by this customer.'];
            $op['responses']['422'] = ['description' => 'Unavailable gateway/wallet, insufficient balance or invalid/already paid order.'];
            $op['responses']['502'] = ['description' => 'Gateway initialization failed.'];
            return;
        }
        if ($uri === '/api/v2/orders/{id}/payment-status') {
            $op['description'] = 'Read server-confirmed payment status for an owned order after the existing payment redirect. Never mark an order paid from a browser success screen.';
            $op['responses']['200'] = self::response(['id' => 24, 'payment_status' => 'paid', 'delivery_status' => 'pending'], 'Payment state from the existing orders table.');
        }
    }
}
