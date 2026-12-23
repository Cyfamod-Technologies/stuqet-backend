<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Requests\SellerRegistrationRequest;
use App\Services\SellerEmailVerification;
use App\Http\Resources\V2\Seller\ProductCollection;
use App\Http\Resources\V2\Seller\CommissionHistoryResource;
use App\Http\Resources\V2\Seller\SellerPaymentResource;
use App\Http\Resources\V2\ShopCollection;
use App\Http\Resources\V2\ShopDetailsCollection;
use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\CommissionHistory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use App\Utility\SearchUtility;
use Carbon\Carbon;
use DB;
use Hash;

class ShopController extends Controller
{
    public function index(Request $request)
    {
        $shop_query = Shop::query();

        if ($request->name != null && $request->name != "") {
            $shop_query->where("name", 'like', "%{$request->name}%");
            SearchUtility::store($request->name);
        }
        return new ShopCollection($shop_query->whereIn('user_id', verified_sellers_id())->paginate(10));
    }



    public function update(Request $request)
    {
        $shop = Shop::where('user_id', auth()->user()->id)->first();
        $successMessage = 'Shop info updated successfully';
        $failedMessage = 'Shop info updated failed';

        if ($request->has('name') && $request->has('address')) {
            if ($request->has('shipping_cost')) {
                $shop->shipping_cost = $request->shipping_cost;
            }
            $shop->name             = $request->name;
            $shop->address          = $request->address;
            $shop->phone            = $request->phone;
            $shop->slug             = preg_replace('/\s+/', '-', $request->name) . '-' . $shop->id;
            $shop->meta_title       = $request->meta_title;
            $shop->meta_description = $request->meta_description;
            $shop->logo             = $request->logo;
        }

        if ($request->has('delivery_pickup_longitude') && $request->has('delivery_pickup_latitude')) {

            $shop->delivery_pickup_longitude    = $request->delivery_pickup_longitude;
            $shop->delivery_pickup_latitude     = $request->delivery_pickup_latitude;
        } elseif (
            $request->has('facebook') ||
            $request->has('google') ||
            $request->has('twitter') ||
            $request->has('youtube') ||
            $request->has('instagram')
        ) {
            $shop->facebook = $request->facebook;
            $shop->instagram = $request->instagram;
            $shop->google = $request->google;
            $shop->twitter = $request->twitter;
            $shop->youtube = $request->youtube;
        } elseif (
            $request->has('cash_on_delivery_status') ||
            $request->has('bank_payment_status') ||
            $request->has('bank_name') ||
            $request->has('bank_acc_name') ||
            $request->has('bank_acc_no') ||
            $request->has('bank_routing_no')
        ) {

            $shop->cash_on_delivery_status = $request->cash_on_delivery_status;
            $shop->bank_payment_status = $request->bank_payment_status;
            $shop->bank_name = $request->bank_name;
            $shop->bank_acc_name = $request->bank_acc_name;
            $shop->bank_acc_no = $request->bank_acc_no;
            $shop->bank_routing_no = $request->bank_routing_no;

            $successMessage = 'Payment info updated successfully';
        } else {
            $shop->sliders = $request->sliders;
        }

        if ($shop->save()) {
            return $this->success(translate($successMessage));
        }

        return $this->failed(translate($failedMessage));
    }


    public function app_dashboard_counters()
    {
        $user = auth()->user();
        abort_unless($user?->user_type === 'seller' && !$user->banned, 403);
        $shop = Shop::where('user_id', $user->id)->firstOrFail();
        return response()->json([
            'products_count' => Product::where('user_id', $user->id)->where('digital', 0)->where('auction_product', 0)->where('wholesale_product', 0)->count(),
            'followers' => $shop->followers()->count(),
        ]);
    }

    public function sales_stat()
    {
        $zone = config('app.timezone'); $days = [];
        for ($i = 0; $i < 7; $i++) { $date = now($zone)->subDays($i); $days[$date->format('Y-m-d')] = ['date' => $date->format('M-d'), 'total' => 0, 'gross_sales' => 0, 'seller_earnings' => 0]; }
        Order::where('seller_id', auth()->id())->where('delivery_status', 'delivered')->orderBy('id')->chunkById(200, function ($orders) use (&$days, $zone) {
            $earnings = CommissionHistory::where('seller_id', auth()->id())->whereIn('order_id', $orders->pluck('id'))->selectRaw('order_id, SUM(seller_earning) as earning')->groupBy('order_id')->pluck('earning', 'order_id');
            foreach ($orders as $order) {
                $at = $order->delivered_date;
                if (!$at) $at = collect($order->status_history ?? [])->last(fn ($event) => ($event['status'] ?? null) === 'delivered')['at'] ?? null;
                if (!$at) continue; // Creation time is not delivery time.
                $key = Carbon::parse($at, $zone)->setTimezone($zone)->format('Y-m-d');
                if (!isset($days[$key])) continue;
                $days[$key]['gross_sales'] += (float) $order->grand_total;
                $days[$key]['seller_earnings'] += (float) ($earnings[$order->id] ?? 0);
                $days[$key]['total'] = $days[$key]['seller_earnings'];
            }
        });
        return response()->json(array_combine(range(1, 7), array_values($days)));
    }

    public function category_wise_products()
    {
        $category_wise_product = [];
        $new_array = [];
        foreach (Category::all() as $key => $category) {
            if (count($category->products->where('user_id', auth()->user()->id)) > 0) {
                $category_wise_product['name'] = $category->getTranslation('name');
                $category_wise_product['banner'] = uploaded_asset($category->banner);
                $category_wise_product['cnt_product'] = count($category->products->where('user_id', auth()->user()->id));

                $new_array[] = $category_wise_product;
            }
        }

        return Response()->json($new_array);
    }

    public function top_12_products()
    {
        $products = filter_products(Product::where('user_id',  auth()->user()->id)
            ->orderBy('num_of_sale', 'desc'))
            ->limit(12)
            ->get();

        return new ProductCollection($products);
    }

    public function info()
    {
        abort_unless(auth()->user()?->user_type === 'seller' && !auth()->user()->banned, 403, 'Sign in with an active seller account to access this page.');
        // dd(auth()->user()->shop);
        return new \App\Http\Resources\V2\Seller\ShopSettingsResource(Shop::where('user_id', auth()->id())->firstOrFail());
    }

    public function pacakge()
    {
        $shop = auth()->user()->shop;

        return response()->json([
            'result' => true,
            'id' => $shop->id,
            'package_name' => $shop?->seller_package?->name,
            'package_img' => uploaded_asset($shop?->seller_package?->logo)

        ]);
    }

    public function profile()
    {
        abort_unless(auth()->user()?->user_type === 'seller' && !auth()->user()->banned, 403, 'Sign in with an active seller account to access this page.');
        $user = auth()->user();


        return response()->json([
            'result' => true,
            'id' => $user->id,
            'type' => $user->user_type,
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $user->avatar,
            'avatar_original' => uploaded_asset($user->avatar_original),
            'phone' => $user->phone

        ]);
    }

    public function payment_histories()
    {
        abort_unless(auth()->user()?->user_type === 'seller' && !auth()->user()->banned, 403, 'Sign in with an active seller account to access this page.');
        $payments = Payment::where('seller_id', auth()->user()->id)->orderByDesc('created_at')->orderByDesc('id')->paginate(10);
        return SellerPaymentResource::collection($payments);
    }

    public function collection_histories()
    {
        abort_unless(auth()->user()?->user_type === 'seller' && !auth()->user()->banned, 403, 'Sign in with an active seller account to access this page.');
        $commission_history = CommissionHistory::with('order')->where('seller_id', auth()->user()->id)->orderBy('created_at', 'desc')->orderByDesc('id')->paginate(10);
        return CommissionHistoryResource::collection($commission_history);
    }

    public function store(SellerRegistrationRequest $request)
    {
        try {
            $user = DB::transaction(function () use ($request) {
                $isStudent = $request->student_status === 'student';
                $user = new User;
                $user->name = $request->name;
                $user->email = $request->email;
                $user->school_email = $isStudent ? $request->school_email : null;
                $user->phone = \App\Support\SellerPhone::normalize(($request->country_code ?? '').$request->phone);
                $user->user_type = 'seller';
                $user->password = Hash::make($request->password);
                $user->email_verified_at = null;
                $user->verification_code = null;
                $user->save();

                $shop = new Shop;
                $shop->user_id = $user->id;
                $shop->phone = $user->phone;
                $shop->name = $request->shop_name;
                $shop->address = $request->address;
                $shop->business_category = $request->business_category;
                // Cash is opt-in per shop (bug sheet TSK 00280): the vendor turns it on in payout settings.
                $shop->cash_on_delivery_status = 0;
                $shop->student_status = $isStudent ? 'student' : 'non_student';
                $shop->school_id = $isStudent ? $request->school_id : null;
                if (Schema::hasColumn('shops', 'registration_approval')) $shop->registration_approval = 0;
                $shop->slug = preg_replace('/\s+/', '-', str_replace('/', ' ', $request->shop_name));
                $businessInfo = ['registration_email_verification_required' => true];
                if ($isStudent) $businessInfo['school_email'] = strtolower(trim($request->school_email));
                $shop->business_info = json_encode($businessInfo);
                $shop->save();
                return $user;
            });
        } catch (\Illuminate\Database\QueryException $error) {
            if (in_array((string) $error->getCode(), ['23000', '23505'], true) && str_contains($error->getMessage(), 'school_email')) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'school_email' => 'This school email is already linked to another account. Please log in or contact support.',
                ]);
            }
            throw $error;
        }
        return response()->json(app(SellerEmailVerification::class)->start($user), 201);
    }


    public function getVerifyForm()
    {
        return response()->json(json_decode(BusinessSetting::where('type', 'verification_form')->value('value') ?? '[]', true) ?: []);
    }

    public function store_verify_info(Request $request)
    {
        $shop = Shop::where('user_id', auth()->id())->firstOrFail();
        abort_if((bool) $shop->verification_status, 422, 'This shop is already verified.');
        $form = json_decode(BusinessSetting::where('type', 'verification_form')->value('value') ?? '[]', true) ?: [];
        abort_if(!$form, 422, 'Shop verification is not configured.');
        $rules = [];
        foreach ($form as $i => $element) {
            $field = 'element_'.$i;
            $options = is_array($element['options'] ?? null) ? $element['options'] : (json_decode($element['options'] ?? '[]', true) ?: []);
            $rules[$field] = match ($element['type']) {
                'text' => ['required', 'string', 'max:2000'],
                'select', 'radio' => ['required', \Illuminate\Validation\Rule::in($options)],
                'multi_select' => ['required', 'array', 'min:1'],
                'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
                default => ['prohibited'],
            };
            if ($element['type'] === 'multi_select') $rules[$field.'.*'] = [\Illuminate\Validation\Rule::in($options)];
        }
        $input = $request->validate($rules);
        return DB::transaction(function () use ($input, $form) {
            $shop = Shop::where('user_id', auth()->id())->lockForUpdate()->firstOrFail();
            abort_if((bool) $shop->verification_status, 422, 'This shop is already verified.');
            $data = [];
            foreach ($form as $i => $element) {
                $value = $input['element_'.$i];
                if ($element['type'] === 'file') $value = $value->store('uploads/verification_form');
                elseif ($element['type'] === 'multi_select') $value = json_encode($value);
                $data[] = ['type' => $element['type'] === 'radio' ? 'select' : $element['type'], 'label' => $element['label'], 'value' => $value];
            }
            $shop->verification_info = json_encode($data); $shop->save();
            return $this->success('Your shop verification request has been submitted successfully!');
        });
    }
}
