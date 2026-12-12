<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\FollowSellerResource;
use App\Models\FollowSeller;
use Illuminate\Http\Request;

class FollowSellerController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $followed_sellers = FollowSeller::query()
            ->with('shop.school')->whereHas('shop', function ($query) { if (request('business_category') === 'food') $query->where('business_category', 'food'); })
            ->where('user_id', auth()->user()->id)
            ->orderBy('shop_id', 'asc')
            ->paginate(10);

        return FollowSellerResource::collection($followed_sellers);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function toggle($id)
    {
        return FollowSeller::where('user_id', auth()->id())->where('shop_id', $id)->exists() ? $this->remove($id) : $this->store($id);
    }

    public function store($shop_id)
    {
        $shop = \App\Models\Shop::findOrFail($shop_id);
        abort_unless(auth()->user()->user_type === 'customer' && !auth()->user()->banned, 403, 'Sign in as an active customer to follow a seller.');
        \Illuminate\Support\Facades\DB::transaction(function () use ($shop_id) {
            \App\Models\User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            if (!FollowSeller::where('user_id', auth()->id())->where('shop_id', $shop_id)->exists()) {
                FollowSeller::insert(['user_id' => auth()->id(), 'shop_id' => $shop_id]);
            }
        });
        return response()->json(['result' => true, 'message' => 'Seller followed successfully', 'is_following' => true, 'followers' => $shop->followers()->count()]);
    }

    public function remove($shop_id)
    {
        $shop = \App\Models\Shop::findOrFail($shop_id);
        \Illuminate\Support\Facades\DB::transaction(function () use ($shop_id) {
            \App\Models\User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            FollowSeller::where('user_id', auth()->id())->where('shop_id', $shop_id)->delete();
        });
        return response()->json(['result' => true, 'message' => 'Seller unfollowed successfully', 'is_following' => false, 'followers' => $shop->followers()->count()]);
    }

    public function checkFollow($shop_id)
    {
        $followed_seller = FollowSeller::where('user_id', auth()->user()->id)->where('shop_id', $shop_id)->first();
        if ($followed_seller != null) {
            return $this->success(translate('This seller is followed'));
        }
        return $this->failed(translate('This seller is unfollowed'));
    }
    
}
