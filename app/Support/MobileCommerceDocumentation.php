<?php

namespace App\Support;

class MobileCommerceDocumentation
{
    public static function json(array $example): array
    {
        return ['schema' => self::schema($example), 'example' => $example];
    }

    private static function schema($value): array
    {
        if (is_array($value)) {
            if (array_is_list($value)) return ['type' => 'array', 'items' => $value ? self::schema($value[0]) : ['type' => 'object', 'additionalProperties' => true]];
            return ['type' => 'object', 'properties' => array_map(fn ($v) => self::schema($v), $value)];
        }
        return ['type' => is_bool($value) ? 'boolean' : (is_int($value) ? 'integer' : (is_float($value) ? 'number' : 'string'))] + ($value === null ? ['nullable' => true] : []);
    }

    public static function apply(string $uri, string $verb, array &$op): void
    {
        if (str_starts_with($uri, '/api/v2/seller/platform/verification/')) {
            $example = str_ends_with($uri, '/confirm')
                ? ['result' => true, 'code' => 'platform_onboarding_required', 'platform' => 'stufood', 'onboarding_required' => true,
                    'access_token' => '<restricted-onboarding-token>', 'token_type' => 'Bearer', 'expires_at' => '2026-12-15T12:00:00Z',
                    'user' => ['id' => 1, 'type' => 'seller', 'email' => 'seller@example.test', 'business_category' => 'product', 'email_verified' => true]]
                : ['result' => true, 'code' => 'platform_verification_required', 'platform' => 'stufood', 'verification_token' => str_repeat('x', 64),
                    'emails' => [['purpose' => 'account', 'email' => 'seller@example.test', 'verified' => false]], 'delivery_failed' => false];
            $op['responses']['200'] = ['description' => 'Destination-bound challenge status or restricted onboarding session; no destination shop activation.', 'content' => ['application/json' => self::json($example)]];
            $op['responses']['422'] = ['description' => 'Wrong, expired, replayed or wrong-platform code/token; invalid fields or resend cooldown.'];
            $op['responses']['429'] = ['description' => 'Too many challenge requests.'];
            return;
        }
        if ($uri === '/api/v2/seller/platform/onboarding-status') {
            $op['responses']['200'] = ['description' => 'Restricted destination onboarding state. Existing source shop is unchanged.', 'content' => ['application/json' => self::json([
                'result' => true, 'platform' => 'stufood', 'onboarding_required' => true, 'business_category' => 'food', 'existing_shop_category' => 'product',
                'account' => ['name' => 'Vendor', 'email' => 'seller@example.test', 'phone' => '2348031230142'], 'destination_shop' => null,
            ])]];
            return;
        }
        if ($uri === '/api/v2/seller/platform/onboarding-complete') {
            $op['description'] = 'Complete verified destination-platform onboarding using its restricted Bearer token. Create one destination shop or select an existing owned shop of that category; retries preserve shop settings. The original shop/account/school identity are unchanged. Returns a full shop-bound seller session; admin approval still controls public visibility.';
            $op['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => [
                'platform' => ['type' => 'string', 'enum' => ['stuqet', 'stufood']], 'shop_id' => ['type' => 'integer', 'minimum' => 1],
                'shop_name' => ['type' => 'string', 'maxLength' => 255], 'address' => ['type' => 'string', 'maxLength' => 500], 'phone' => ['type' => 'string', 'maxLength' => 20],
            ]], 'example' => ['platform' => 'stufood', 'shop_name' => 'Campus Kitchen', 'address' => 'Campus gate', 'phone' => '2348031230142']]]];
            $op['responses']['200'] = ['description' => 'Full destination seller session. Required shop_name/address when shop_id is omitted; phone defaults to the account phone.', 'content' => ['application/json' => self::json([
                'result' => true, 'platform' => 'stufood', 'onboarding_required' => false, 'shop_id' => 2, 'access_token' => '<full-shop-bound-token>', 'token_type' => 'Bearer', 'user' => ['id' => 1, 'type' => 'seller', 'business_category' => 'food'],
            ])]];
            $op['responses']['401'] = ['description' => 'Expired or missing onboarding session. Log in to resume.'];
            $op['responses']['403'] = ['description' => 'Requires a destination onboarding token, exact-email proof, eligible seller and approved registration.'];
            $op['responses']['422'] = ['description' => 'Invalid fields, wrong platform, foreign shop or unverified student identity.'];
            return;
        }
        if (in_array($uri, ['/api/v2/orders/{id}/messages', '/api/v2/seller/orders/{id}/messages'], true)) {
            $vendorSide = str_starts_with($uri, '/api/v2/seller/');
            $op['summary'] = $verb === 'GET' ? 'Order chat thread' : 'Send an order chat message';
            $op['description'] = ($vendorSide
                ? 'Vendor side of the order chat. Only orders of the seller (and, for shop-bound tokens, of that shop) are reachable.'
                : 'Customer side of the order chat (the order customer or its assigned rider).')
                .' One conversation per order, shared by both sides; the vendor also sees it in GET /api/v2/seller/conversations and admins can read it under Support > Order Conversations. Opening the thread marks it read for the caller; a new message marks it unread for the other side. HTML is stripped.';
            $op['parameters'] = [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer'], 'description' => 'Order ID.']];
            $op['responses']['404'] = ['description' => 'Order not found or not yours.'];
            if ($verb === 'GET') {
                $op['responses']['200'] = ['description' => 'The thread, oldest message first. messages is empty until someone writes.', 'content' => ['application/json' => self::json([
                    'orderId' => 3, 'orderCode' => '20261215-08231550', 'vendor' => ['id' => 6, 'name' => 'Hen Kitchen', 'logo' => null], 'customer' => ['id' => 15, 'name' => 'Ada'],
                    'messages' => [['id' => 1, 'mine' => !$vendorSide, 'sender' => 'customer', 'text' => 'Is it ready?', 'createdAt' => '2026-12-23T10:00:00.000000Z'], ['id' => 2, 'mine' => $vendorSide, 'sender' => 'vendor', 'text' => 'Ready in 5 min', 'createdAt' => '2026-12-23T10:01:00.000000Z']],
                ])]];
            } else {
                $op['requestBody'] = ['required' => true, 'content' => ['application/json' => self::json(['text' => 'Is it ready?'])]];
                $op['requestBody']['content']['application/json']['schema']['required'] = ['text'];
                $op['requestBody']['content']['application/json']['schema']['properties']['text']['maxLength'] = 5000;
                $op['responses']['201'] = ['description' => 'Message stored.', 'content' => ['application/json' => self::json(['result' => true, 'id' => 2])]];
                $op['responses']['422'] = ['description' => 'text is required (max 5000 characters).'];
            }
            return;
        }
        $cartPaths = ['/api/v2/carts', '/api/v2/carts/add', '/api/v2/carts/change-quantity', '/api/v2/carts/{cart}', '/api/v2/cart-summary'];
        $catalogPaths = ['/api/v2/categories', '/api/v2/seller/products/categories', '/api/v2/shops', '/api/v2/get-search-suggestions', '/api/v2/get-app-version'];
        if (!in_array($uri, array_merge($cartPaths, $catalogPaths, ['/api/v2/checkout/preview', '/api/v2/order/store']), true)) return;
        $op['description'] = 'Food contract. Authenticated cart/checkout requests are scoped to the customer Bearer token; user_id cannot select another customer. Numeric food totals use the configured store currency. See docs/mobile-api-reference.md for migration notes.';
        foreach (['401' => 'Missing or invalid authentication.', '403' => 'Account role, suspension or platform access forbids this operation.', '409' => 'different_vendor: a food cart can contain only one vendor; clear the previous cart.', '422' => 'Validation failure, unavailable food/payment method, invalid selection, insufficient stock or vendor minimum.'] as $code => $description) {
            $op['responses'][$code] = ['description' => $description];
        }
        $selection = ['size' => 'Large', 'addons' => ['Chicken'], 'delivery_option' => 'pickup', 'note' => 'Less pepper'];
        $vendor = ['id' => 6, 'name' => 'Kitchen', 'logo' => null, 'prepMinutes' => 0, 'arriveMinutes' => 0];
        $line = ['id' => 1, 'dishId' => 27, 'name' => 'Jollof rice', 'image' => null, 'variation' => 'Large · Chicken', 'quantity' => 2, 'unitPrice' => 4500.0, 'lineTotal' => 9000.0, 'note' => 'Less pepper'];
        $food = ['result' => true, 'food_cart' => ['groups' => [['vendor' => $vendor, 'items' => [$line], 'subtotal' => 9000.0, 'deliveryFee' => 0.0, 'discount' => 0.0, 'tax' => 0.0, 'total' => 9000.0, 'coupon' => null]], 'count' => 2]];
        if (in_array($uri, $cartPaths, true)) {
            $op['responses']['200'] = ['description' => 'Food cart; empty groups is a valid empty food cart. Product-only carts retain their legacy shop-list response.', 'content' => ['application/json' => self::json($food)]];
            if ($uri === '/api/v2/carts') {
                $legacy = ['data' => [['name' => 'Shop', 'owner_id' => 2, 'cart_items' => []]], 'grand_total' => 9000.0];
                $op['responses']['200']['content']['application/json'] = ['schema' => ['oneOf' => [self::schema($food), ['type' => 'object', 'additionalProperties' => true, 'description' => 'Legacy non-food shop-list response.']]], 'examples' => ['food' => ['value' => $food], 'product' => ['value' => $legacy]]];
                $op['parameters'][] = ['name' => 'listing_type', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['food']], 'description' => 'Select food response even for an empty cart.'];
            }
            if ($uri === '/api/v2/carts/add' || $uri === '/api/v2/carts/change-quantity') {
                $example = $uri === '/api/v2/carts/add' ? array_merge(['id' => 27, 'quantity' => 2, 'replace' => false], $selection) : ['id' => 1, 'quantity' => 2, 'note' => 'Less pepper'];
                $op['requestBody'] = ['required' => true, 'content' => ['application/json' => self::json($example)]];
                $op['requestBody']['content']['application/json']['schema']['required'] = ['id', 'quantity'];
                $op['description'] .= ' Add uses product ID; change-quantity uses cart-line ID. Size/add-on names must exactly match food_meta. Size price replaces base price; add-ons are added. One vendor per cart.';
            }
            if ($verb === 'DELETE') $op['responses']['200'] = ['description' => 'Owned cart line removed; updated food_cart is also returned.', 'content' => ['application/json' => self::json(['result' => true, 'message' => 'Product is successfully removed from your cart'])]];
            if ($uri === '/api/v2/cart-summary') {
                $op['responses']['422'] = ['description' => 'Food carts must use carts and checkout/preview.', 'content' => ['application/json' => self::json(['result' => false, 'code' => 'use_food_cart', 'message' => 'Use GET /api/v2/carts and GET /api/v2/checkout/preview for food totals.'])]];
                $op['responses']['200'] = ['description' => 'Legacy product-cart summary (food returns 422 use_food_cart).', 'content' => ['application/json' => self::json(['sub_total' => '₦2,000.00', 'tax' => '₦0.00', 'gst' => '₦0.00', 'shipping_cost' => '₦0.00', 'discount' => '₦0.00', 'grand_total' => '₦2,000.00', 'grand_total_value' => 2000.0, 'total_items' => 1, 'coupon_code' => '', 'coupon_applied' => false, 'club_point' => 0])]];
            }
        }
        if ($uri === '/api/v2/checkout/preview') {
            foreach (['delivery_option' => ['type' => 'string', 'enum' => ['delivery', 'pickup', 'dine_in']], 'address_id' => ['type' => 'integer', 'description' => 'Owned address ID; required for delivery.']] as $name => $schema) $op['parameters'][] = ['name' => $name, 'in' => 'query', 'required' => $name === 'delivery_option', 'schema' => $schema];
            $op['responses']['200'] = ['description' => 'Authoritative totals for selected delivery mode; payment_methods contains configured methods enabled for this shop. Wallet still requires sufficient balance; online payments depend on provider availability.', 'content' => ['application/json' => self::json(['vendor' => $vendor, 'itemCount' => 2, 'modes' => ['delivery', 'pickup'], 'mode' => 'pickup', 'address' => null, 'phone' => '', 'subtotal' => 9000.0, 'tax' => 0.0, 'deliveryFee' => 0.0, 'discount' => 0.0, 'total' => 9000.0, 'payment_methods' => ['cash_on_delivery']])]];
            $op['responses']['200']['content']['application/json']['schema']['properties']['address'] = [
                'type' => 'object', 'nullable' => true, 'description' => 'Selected existing saved address; null for pickup without an address.',
                'properties' => array_map(fn ($type) => ['type' => $type], [
                    'id' => 'integer', 'label' => 'string', 'address' => 'string', 'phone' => 'string', 'isDefault' => 'boolean',
                    'countryId' => 'integer', 'stateId' => 'integer', 'cityId' => 'integer', 'areaId' => 'integer',
                    'country' => 'string', 'state' => 'string', 'city' => 'string', 'area' => 'string', 'postal_code' => 'string',
                ]),
            ];
            $op['responses']['200']['content']['application/json']['schema']['properties']['address']['properties']['areaId']['nullable'] = true;
        }
        if ($uri === '/api/v2/order/store') {
            $op['responses']['403'] = ['description' => 'Verify the customer email before ordering.', 'content' => ['application/json' => self::json(['result' => false, 'code' => 'email_verification_required', 'message' => 'Verify your email before placing an order.'])]];
            $example = ['payment_type' => 'cash_on_delivery', 'delivery_option' => 'pickup', 'note' => 'Less pepper'];
            $op['requestBody'] = ['required' => true, 'content' => ['application/json' => self::json($example)]];
            $schema = &$op['requestBody']['content']['application/json']['schema'];
            $schema['required'] = ['payment_type', 'delivery_option'];
            $schema['properties']['payment_type']['enum'] = ['paystack', 'wallet', 'cash_on_delivery'];
            $schema['properties']['delivery_option']['enum'] = ['delivery', 'pickup', 'dine_in'];
            $schema['properties']['address_id'] = ['type' => 'integer', 'description' => 'Required for delivery; address must belong to this customer.'];
            $schema['properties']['note']['maxLength'] = 1000;
            $op['responses']['201'] = ['description' => 'Food order created; Paystack needs the separate order-payment initialization/verification flow. Never trust a client payment-success flag.', 'content' => ['application/json' => self::json(['result' => true, 'combined_order_id' => 1, 'order_ids' => [1], 'payment' => ['required' => false, 'status' => 'unpaid']])]];
        }
        if (in_array($uri, $catalogPaths, true)) {
            $fields = match ($uri) {
                '/api/v2/get-app-version' => ['app' => ['type' => 'string', 'enum' => ['customer', 'vendor'], 'default' => 'customer'], 'platform' => ['type' => 'string', 'enum' => ['android', 'ios'], 'default' => 'android']],
                '/api/v2/shops' => ['business_category' => ['type' => 'string', 'enum' => ['food', 'product', 'service']], 'school_id' => ['type' => 'integer']],
                '/api/v2/get-search-suggestions' => ['listing_type' => ['type' => 'string', 'enum' => ['food', 'product', 'service']], 'school_id' => ['type' => 'integer'], 'query_key' => ['type' => 'string']],
                default => ['listing_type' => ['type' => 'string', 'enum' => ['food', 'product', 'service'], 'description' => 'Food returns explicitly classified food categories, including categories without dishes.']],
            };
            foreach ($fields as $name => $schema) $op['parameters'][] = ['name' => $name, 'in' => 'query', 'required' => false, 'schema' => $schema];
            $example = match ($uri) {
                '/api/v2/get-app-version' => ['version' => '1.0.0'],
                '/api/v2/shops' => ['data' => [['id' => 6, 'name' => 'Kitchen', 'logo' => null, 'sliders' => [], 'business_category' => 'food']]],
                '/api/v2/get-search-suggestions' => [['id' => 1, 'query' => 'jollof', 'count' => 5, 'type' => 'search', 'type_string' => 'Search']],
                default => ['data' => [['id' => 1, 'name' => 'Rice dishes', 'parent_id' => 0]]],
            };
            $op['responses']['200'] = ['description' => 'Response example (additional catalog fields may be returned).', 'content' => ['application/json' => self::json($example)]];
        }
        // Replace inferred duplicates with the explicitly documented parameter definition.
        $parameters = [];
        foreach ($op['parameters'] as $parameter) $parameters[$parameter['in'].':'.$parameter['name']] = $parameter;
        $op['parameters'] = array_values($parameters);
    }
}
