@extends('backend.layouts.app')

@section('content')

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0 h6">
                    {{ translate('Order chat') }}
                    @if ($order) <a href="{{ route('all_orders.show', encrypt($order->id)) }}" class="text-primary">#{{ $order->code }}</a> @endif
                </h5>
                <a href="{{ route('order_conversations.index') }}" class="btn btn-sm btn-soft-secondary">{{ translate('Back') }}</a>
            </div>
            <div class="card-body">
                <p class="text-muted fs-12 mb-3">{{ translate('Read only. Admins can monitor this chat but cannot post in it.') }}</p>
                @forelse ($messages as $message)
                    @php $role = $order ? $chat->role($order, (int) $message->user_id) : 'admin'; @endphp
                    <div class="d-flex mb-3 {{ $role == 'vendor' ? 'justify-content-end' : '' }}">
                        <div class="p-3 rounded {{ $role == 'vendor' ? 'bg-soft-primary' : 'bg-light' }}" style="max-width: 75%;">
                            <div class="fs-12 fw-600 mb-1">
                                {{ $message->user?->name ?? translate('Deleted user') }}
                                <span class="badge badge-inline {{ $role == 'vendor' ? 'badge-primary' : ($role == 'customer' ? 'badge-success' : 'badge-secondary') }}">{{ translate(ucfirst($role)) }}</span>
                            </div>
                            <div style="white-space: pre-wrap;">{{ $message->message }}</div>
                            <div class="fs-11 text-muted mt-1">{{ $message->created_at }}</div>
                        </div>
                    </div>
                @empty
                    <p class="text-center text-muted">{{ translate('No messages yet.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h5 class="mb-0 h6">{{ translate('Order') }}</h5></div>
            <div class="card-body">
                @if ($order)
                    <dl class="mb-0">
                        <dt>{{ translate('Customer') }}</dt>
                        <dd>{{ $order->user?->name ?? translate('Deleted user') }} @if ($order->user?->email) <div class="text-muted fs-12">{{ $order->user->email }}</div> @endif</dd>
                        <dt>{{ translate('Vendor') }}</dt>
                        <dd>{{ $order->shop?->name ?? $conversation->receiver?->name }} @if ($order->shop) <span class="badge badge-inline {{ $order->shop->business_category == 'food' ? 'badge-warning' : 'badge-info' }}">{{ $order->shop->business_category == 'food' ? 'Stufood' : 'Stuqet' }}</span> @endif</dd>
                        <dt>{{ translate('Placed') }}</dt>
                        <dd>{{ $order->created_at }}</dd>
                        <dt>{{ translate('Delivery status') }}</dt>
                        <dd>{{ translate(ucfirst(str_replace('_', ' ', $order->delivery_status))) }}</dd>
                        <dt>{{ translate('Payment') }}</dt>
                        <dd>{{ translate(ucfirst(str_replace('_', ' ', $order->payment_status))) }} · {{ translate(ucfirst(str_replace('_', ' ', $order->payment_type))) }}</dd>
                    </dl>
                @else
                    <p class="text-muted mb-0">{{ translate('The order of this chat was deleted.') }}</p>
                @endif
            </div>
        </div>
    </div>
</div>

@endsection
