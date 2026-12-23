<?php

namespace App\Http\Controllers\Api\V2\Seller;

use Route;

Route::group(['prefix' => 'v2/seller', 'middleware' => ['app_language']], function () {

    Route::middleware(['auth:sanctum', \App\Http\Middleware\ActiveSeller::class])->group(function () {

        Route::get('banks', [BankController::class, 'index']);
        Route::post('bank/resolve', [BankController::class, 'resolve'])->middleware('throttle:10,1');

        Route::get('products/schools', [\App\Http\Controllers\Api\V2\SchoolController::class, 'index']);

        Route::post('products/food/{id}/availability', [FoodProductController::class, 'updateAvailability']);

        // Order chat with the customer (one conversation per order).
        Route::get('orders/{id}/messages', [\App\Http\Controllers\Api\V2\Seller\OrderChatController::class, 'index']);
        Route::post('orders/{id}/messages', [\App\Http\Controllers\Api\V2\Seller\OrderChatController::class, 'store'])->middleware('throttle:60,1');

        //Order Section
        Route::controller(OrderController::class)->group(function () {
            Route::get('orders', 'getOrderList');
            Route::get('orders/details/{id}', 'getOrderDetails');
            Route::post('orders/items/{id}', 'getOrderItems');
            Route::post('orders/update-delivery-status', 'update_delivery_status');
            Route::post('orders/update-payment-status', 'update_payment_status');

            // Route::apiResource('shops', 'App\Http\Controllers\Api\V2\ShopController')->only('index');
        });

        //Shop Section
        Route::controller(ShopController::class)->group(function () {
            Route::get('payment-history', 'payment_histories');
            Route::get('commission-list', 'collection_histories');
            Route::get('profile', 'profile');
            Route::get('dashboard/category-wise-products', 'category_wise_products');
            Route::get('dashboard/sales-stat', 'sales_stat');
            Route::get('dashboard/top-12-product', 'top_12_products');
            Route::get('dashboard/dashboard-counters', 'app_dashboard_counters');
            Route::get('shop/info', 'info');
            Route::get('package/info', 'pacakge');
            // Settings updates use validated partial writes below.
            Route::get('shop-verify-form', 'getVerifyForm');
            Route::post('shop-verify-info-store', 'store_verify_info');
        });

        Route::controller(SettingsController::class)->group(function () {
            Route::post('shop-update', 'updateShop');
            Route::post('shop/banner-update', 'updateBanner');
            Route::post('profile/update', 'updateProfile');
            Route::get('addresses', 'addresses');
            Route::post('addresses', 'saveAddress');
            Route::post('addresses/destroy/{id}', 'deleteAddress');
            Route::post('addresses/set_default/{id}', 'defaultAddress');
        });

        Route::controller(SupportTicketController::class)->group(function () {
            Route::get('support/tickets', 'index');
            Route::post('support/tickets', 'store');
            Route::get('support/tickets/{id}', 'show');
            Route::post('support/tickets/{id}/reply', 'reply');
        });

        //Refund Section
        Route::controller(RefundController::class)->group(function () {
            Route::get('refunds', 'index');
            Route::post('refunds/approve', 'request_approval_vendor');
            Route::post('refunds/reject', 'reject_refund_request');
        });
        //Withdraw Request Section
        Route::controller(WithdrawRequestController::class)->group(function () {
            Route::get('withdraw-request', 'index');
            Route::post('withdraw-request/store', 'store');
        });

        //Product Section
        Route::controller(ProductController::class)->group(function () {
            Route::get('products/all', 'index');
            Route::get('products/categories', 'getCategory');
            Route::get('products/brands', 'getBrands');
            Route::get('products/taxes', 'getTaxes');
            Route::get('products/attributes', 'getAttributes');
            Route::get('products/colors', 'getColors');
            Route::post('products/add', 'store');
            Route::post('products/bulk-delete', 'bulkDestroy');
            Route::get('products/edit/{id}', 'edit');
            Route::post('products/update/{product}', 'update');
            Route::post('product/change-featured', 'change_featured_status');
            Route::post('product/change-status', 'change_status');
            Route::get('product/duplicate/{id}', 'duplicate');
            Route::get('product/delete/{id}', 'destroy');
            Route::get('products/remaining-uploads', 'remainingUploads');

            Route::get('products/reviews', 'product_reviews');
            Route::post('product/search', 'productSearch');

        });


        //Product Query Section
        Route::controller(ProductQueryController::class)->group(function () {
            Route::get('products/queries', 'product_queries');
            Route::get('products/query-show/{id}', 'product_queries_show');
            Route::post('products/query-reply/{id}', 'product_queries_reply');
        });
        // Digital Product Section
        Route::controller(DigitalProductController::class)->group(function () {
            Route::get('digital-products', 'index'); 
            Route::get('digital-products/categories', 'getCategory');
            Route::post('digital-products/store', 'store');
            Route::get('digital-products/edit/{id}', 'edit');
            Route::post('digital-products/update/{product}', 'update');
            Route::get('digital-products/destroy/{id}', 'destroy');
            Route::get('digital-products/download/{id}', 'download');

        });

        //Whole Sale Product Section
        Route::controller(WholesaleProductController::class)->group(function () {
            Route::get('wholesale-products', 'wholesale_products');
            Route::post('wholesale-product/create', 'product_store');
            Route::get('wholesale-product/edit/{id}', 'product_edit');
            Route::post('wholesale-product/update/{id}', 'product_update');
            Route::get('wholesale-product/destroy/{id}', 'product_destroy');
        });

        // Auction Product Section
        Route::controller(SellerAuctionProductController::class)->group(function () {
            Route::get('auction-products', 'index');
            Route::post('auction-products/create', 'store');
            Route::get('auction-products/edit/{id}', 'edit');
            Route::post('auction-products/update/{id}', 'update');

            Route::get('auction-product-bids/edit/{id}', 'productBids');
            Route::get('/auction-product-bids/destroy/{id}', 'bidDestroy');
            Route::get('auction-products/orders', 'getAuctionOrderList');

        });

        //Coupon Section
        Route::controller(CouponController::class)->group(function () {
            Route::get('coupon/all', 'index');
            Route::post('coupon/create', 'store');
            Route::get('coupon/edit/{id}', 'edit');
            Route::get('coupon/delete/{id}', 'destroy');
            Route::post('coupon/update/{coupon}', 'update');
            Route::get('coupon/for-product', 'coupon_for_product');
        });

        //Conversations 
        Route::controller(ConversationController::class)->group(function () {
            Route::get('conversations', 'index');
            Route::get('conversations/show/{id}', 'showMessages');
            Route::post('conversations/message/store', 'send_message_to_customer');
        });

        //Seller Package 
        Route::controller(SellerPackageController::class)->group(function () {
            Route::get('seller-packages-list', 'seller_packages_list');
            Route::post('seller-package/free-package', 'purchase_free_package');
        });

        //Seller File Upload 
        Route::controller(SellerFileUploadController::class)->group(function () {
            Route::post('file/upload', 'upload');
            Route::get('file/all', 'index');
            Route::get('file/delete/{id}', 'destroy');
        });

        // ...

        // POS
        Route::controller(PosController::class)->group(function () {
            Route::get('pos/products', 'productsList');
            Route::get('pos/get-customers', 'getCustomers');
            Route::post('pos/update-session-user', 'updateSessionUser');
            Route::get('pos/get-shipping_address/{id}', 'getShippingAddress');
            Route::post('pos/create-shipping-address', 'createShippingAddress');
            Route::post('pos/add-to-cart', 'addToCart');
            Route::post('pos/update-cart', 'updateQuantity');
            Route::get('pos/delete-cart/{id}', 'removeFromCart');
            Route::post('pos/order-place', 'orderStore');
            Route::post('pos/user-cart-data', 'getUserCartData');
            Route::get('pos/configuration', 'posConfiguration');
            Route::post('pos/configuration/update', 'posConfigurationUpdate');
            
        });

    });

    Route::post('platform/onboarding-complete', [PlatformVerificationController::class, 'onboardingComplete'])->middleware(['auth:sanctum', \App\Http\Middleware\ActiveSeller::class, 'throttle:6,1']);
    Route::get('platform/onboarding-status', [PlatformVerificationController::class, 'onboardingStatus'])->middleware(['auth:sanctum', \App\Http\Middleware\ActiveSeller::class]);
    Route::post('platform/verification/status', [PlatformVerificationController::class, 'status'])->middleware('throttle:30,1');
    Route::post('platform/verification/confirm', [PlatformVerificationController::class, 'confirm'])->middleware('throttle:10,1');
    Route::post('platform/verification/resend', [PlatformVerificationController::class, 'resend'])->middleware('throttle:6,1');

    Route::post('registration/verification/status', [EmailVerificationController::class, 'status'])->middleware('throttle:30,1');
    Route::post('registration/verification/confirm', [EmailVerificationController::class, 'confirm'])->middleware('throttle:10,1');
    Route::post('registration/verification/resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1');

    Route::post('shops/create', [ShopController::class, 'store'])->middleware('throttle:6,1');
});
