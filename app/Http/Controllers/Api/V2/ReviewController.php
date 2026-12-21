<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\ReviewCollection;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Review;
use App\Models\Product;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class ReviewController extends Controller
{
    public function index($id)
    {
        return new ReviewCollection(Review::where('product_id', $id)->where('status', 1)->orderBy('updated_at', 'desc')->paginate(10));
    }

    public function mine()
    {
        $reviews = Review::with('product')->where('user_id', auth()->id())->latest()->get();
        $written = $reviews->map(fn ($review) => [
            'id' => $review->id, 'productId' => (int) $review->product_id, 'productName' => $review->product?->name ?? 'Unavailable product',
            'productSlug' => $review->product?->slug ?? '', 'imageUrl' => $review->product ? uploaded_asset($review->product->thumbnail_img) : '',
            'rating' => (int) $review->rating, 'comment' => $review->comment ?? '', 'date' => $review->created_at->toISOString(),
        ]);
        $pending = OrderDetail::with(['product', 'order'])->whereHas('order', fn ($query) => $query->where('user_id', auth()->id()))
            ->where('delivery_status', 'delivered')->whereNotIn('product_id', $reviews->pluck('product_id'))->latest()->get()
            ->filter(fn ($line) => $line->product !== null)->unique('product_id')->values()->map(fn ($line) => [
                'productId' => (int) $line->product_id, 'productName' => $line->product->name, 'productSlug' => $line->product->slug,
                'imageUrl' => uploaded_asset($line->product->thumbnail_img), 'orderCode' => $line->order->code,
                'deliveredOn' => $line->order->delivered_date ?: $line->updated_at->toISOString(),
            ]);
        return response()->json(['pending' => $pending, 'written' => $written]);
    }

    public function submit(Request $request)
    {
        $request->validate(['product_id' => 'required|integer', 'rating' => 'required|integer|between:1,5', 'comment' => 'required|string|max:5000']);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            $product = Product::lockForUpdate()->findOrFail($request->product_id);
            $user = User::find(auth()->user()->id);

            $reviewable = false;

            foreach ($product->orderDetails as $key => $orderDetail) {
                if($orderDetail->order != null && $orderDetail->order->user_id == auth()->user()->id && $orderDetail->delivery_status == 'delivered' && \App\Models\Review::where('user_id', auth()->user()->id)->where('product_id', $product->id)->first() == null){
                    $reviewable = true;
                }
            }

            if(!$reviewable){
                return response()->json([
                    'result' => false,
                    'message' => translate('You cannot review this product')
                ]);
            }

            $review = new \App\Models\Review;
            $review->product_id = $request->product_id;
            $review->user_id = auth()->user()->id;
            $review->photos = $request->image_ids;
            $review->rating = $request->rating;
            $review->comment = $request->comment;
            $review->viewed = 0;
            $review->save();

            $orderIds = Order::where('user_id', auth()->user()->id)->pluck('id');
                if (Schema::hasColumn('order_details', 'reviewed')) {
                    OrderDetail::whereIn('order_id', $orderIds)
                        ->where('product_id', $request->product_id)
                        ->update(['reviewed' => 1]);
                }

            $count = Review::where('product_id', $product->id)->where('status', 1)->count();
            if($count > 0){
                $product->rating = Review::where('product_id', $product->id)->where('status', 1)->sum('rating')/$count;
            }
            else {
                $product->rating = 0;
            }
            $product->save();

            if($product->added_by == 'seller' && $product->user?->shop){
                $seller = $product->seller_shop;
                $seller->rating = (($seller->rating*$seller->num_of_reviews)+$review->rating)/($seller->num_of_reviews + 1);
                $seller->num_of_reviews += 1;
                $seller->save();
            }

            return response()->json([
                'result' => true,
                'message' => translate('Review  Submitted')
            ]);
        });
    }
}
