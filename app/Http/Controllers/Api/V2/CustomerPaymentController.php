<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerPaymentController extends Controller
{
    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user && $user->user_type === 'customer' && !$user->banned, 403, 'An active customer account is required.');
        return $user;
    }

    public function recharge(Request $request)
    {
        $user = $this->customer($request);
        $input = $request->validate(['amount' => 'required|numeric|min:500|max:500000', 'payment_type' => 'required|in:paystack']);
        return $this->initialize($user, (int) round($input['amount'] * 100), null);
    }

    public function payOrder(Request $request)
    {
        $user = $this->customer($request);
        $input = $request->validate(['order_id' => 'required|integer', 'payment_type' => 'required|in:paystack,wallet']);
        return DB::transaction(function () use ($user, $input) {
$user = User::lockForUpdate()->findOrFail($user->id);
            $order = Order::where('user_id', $user->id)->lockForUpdate()->findOrFail($input['order_id']);
            if ($order->payment_status === 'paid' || $order->delivery_status === 'cancelled') {
                throw ValidationException::withMessages(['order_id' => 'This order can no longer be paid.']);
            }
            if ($input['payment_type'] === 'paystack') return $this->initialize($user, (int) round($order->grand_total * 100), $order->id);
            abort_unless((int) get_setting('wallet_system', 0) === 1, 422, 'Wallet payments are unavailable.');
            if ($user->balance < $order->grand_total) {
                throw ValidationException::withMessages(['payment_type' => 'Insufficient wallet balance.']);
            }
            $user->balance -= $order->grand_total; $user->save();
            $wallet = new Wallet;
            $wallet->user_id = $user->id; $wallet->amount = -$order->grand_total; $wallet->payment_method = 'wallet';
            $wallet->payment_details = 'Order '.$order->code; $wallet->save();
            $this->settleOrder($order, 'wallet', 'Wallet payment');
            return response()->json(['result' => true, 'redirect_url' => null]);
        });
    }

    private function initialize(User $user, int $amount, ?int $orderId)
    {
        abort_unless(\App\Support\FoodPaymentMethods::paystackAvailable(), 422, 'Paystack payments are not configured.');
        abort_unless($user->email && $amount > 0, 422, 'A valid account email and payment amount are required.');
        $intent = ['reference' => 'stuqet-'.Str::uuid(), 'user_id' => $user->id, 'amount' => $amount, 'order_id' => $orderId];
        $intent['signature'] = hash_hmac('sha256', json_encode($intent), config('app.key'));
        $response = Http::withToken(config('paystack.secretKey'))->timeout(20)->post('https://api.paystack.co/transaction/initialize', [
            'email' => $user->email, 'amount' => $amount, 'currency' => 'NGN', 'reference' => $intent['reference'],
            'callback_url' => route('api.customer-payments.callback'), 'metadata' => json_encode(['stuqet_customer' => $intent]),
        ]);
        abort_unless($response->successful() && $response->json('status') === true && $response->json('data.authorization_url'), 502, 'Could not start payment. Please try again.');
        return response()->json(['result' => true, 'redirect_url' => $response->json('data.authorization_url')]);
    }

    private function settleOrder(Order $order, string $method, string $details): void
    {
        // Existing settlement calculates commissions and sends existing order notifications.
        order_re_payment_done($order->id, $method, $details);
        $order->orderDetails()->update(['payment_status' => 'paid']);
    }

    private function verify(string $reference): string
    {
        abort_unless(config('paystack.secretKey'), 422, 'Paystack is not configured.');
        $response = Http::withToken(config('paystack.secretKey'))->timeout(20)->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference));
        abort_unless($response->successful() && $response->json('status') === true && $response->json('data.status') === 'success', 422, 'Payment has not been confirmed.');
        $payment = $response->json('data');
        $metadata = $payment['metadata'] ?? [];
        if (is_string($metadata)) $metadata = json_decode($metadata, true) ?: [];
        $intent = $metadata['stuqet_customer'] ?? [];
        $signature = $intent['signature'] ?? ''; unset($intent['signature']);
        abort_unless(isset($intent['reference'], $intent['user_id'], $intent['amount']) && array_key_exists('order_id', $intent)
            && hash_equals(hash_hmac('sha256', json_encode($intent), config('app.key')), (string) $signature)
            && $intent['reference'] === $reference && ($payment['reference'] ?? '') === $reference
            && (int) $intent['amount'] === (int) ($payment['amount'] ?? 0) && ($payment['currency'] ?? '') === 'NGN', 422, 'Payment details do not match.');
        return DB::transaction(function () use ($intent, $reference) {
            $user = User::where('user_type', 'customer')->lockForUpdate()->findOrFail($intent['user_id']);
            if ($intent['order_id'] !== null) {
                $order = Order::where('user_id', $user->id)->lockForUpdate()->findOrFail($intent['order_id']);
                abort_unless($order->delivery_status !== 'cancelled' && (int) round($order->grand_total * 100) === (int) $intent['amount'], 422, 'This order cannot accept the payment.');
                if ($order->payment_status !== 'paid') $this->settleOrder($order, 'paystack', $reference);
                return '/account/orders/'.$order->id;
            }
            if (!Wallet::where('user_id', $user->id)->where('payment_method', 'paystack')->where('payment_details', $reference)->exists()) {
                wallet_payment_done($user->id, $intent['amount'] / 100, 'paystack', $reference);
            }
            return '/account/wallet';
        });
    }

    public function callback(Request $request)
    {
        $request->validate(['reference' => 'required|string|max:150|regex:/^[a-zA-Z0-9.=-]+$/']);
        $path = $this->verify($request->reference);
        return redirect()->away(rtrim(config('app.customer_url'), '/').$path.'?payment=success');
    }

    public function webhook(Request $request)
    {
        $signature = (string) $request->header('x-paystack-signature');
        abort_unless(config('paystack.secretKey') && hash_equals(hash_hmac('sha512', $request->getContent(), config('paystack.secretKey')), $signature), 403);
        $metadata = $request->input('data.metadata', []);
        if (is_string($metadata)) $metadata = json_decode($metadata, true) ?: [];
        if ($request->input('event') === 'charge.success' && isset($metadata['stuqet_customer'])) {
            $request->validate(['data.reference' => 'required|string|max:150|regex:/^[a-zA-Z0-9.=-]+$/']);
            $this->verify($request->input('data.reference'));
        }
        return response()->json(['result' => true]);
    }
}
