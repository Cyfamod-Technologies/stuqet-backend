@extends('backend.layouts.app')

@section('content')

<div class="card">
    <form id="sort_order_conversations" action="" method="GET">
        <div class="card-header row gutters-5">
            <div class="col text-center text-md-left">
                <h5 class="mb-md-0 h6">{{ translate('Order Conversations') }}</h5>
                <small class="text-muted">{{ translate('Chats between customers and vendors about their orders (read only).') }}</small>
            </div>
            <div class="col-md-2">
                <select class="form-control form-control-sm aiz-selectpicker" name="platform" onchange="sort_order_conversations.submit()">
                    <option value="">{{ translate('All platforms') }}</option>
                    <option value="food" @if ($platform == 'food') selected @endif>{{ translate('Stufood (food)') }}</option>
                    <option value="product" @if ($platform == 'product') selected @endif>{{ translate('Stuqet (products)') }}</option>
                </select>
            </div>
            <div class="col-md-3">
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control" name="search" value="{{ $search }}" placeholder="{{ translate('Order code, customer or shop & Enter') }}">
                </div>
            </div>
        </div>
    </form>

    <div class="card-body">
        <table class="table aiz-table mb-0">
            <thead>
                <tr>
                    <th>{{ translate('Order') }}</th>
                    <th>{{ translate('Customer') }}</th>
                    <th>{{ translate('Vendor') }}</th>
                    <th data-breakpoints="md">{{ translate('Messages') }}</th>
                    <th data-breakpoints="md">{{ translate('Last message') }}</th>
                    <th data-breakpoints="lg">{{ translate('Unread') }}</th>
                    <th class="text-right">{{ translate('Options') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($conversations as $conversation)
                    @php $order = $conversation->order; $shop = $order?->shop; @endphp
                    <tr>
                        <td>
                            @if ($order)
                                <a href="{{ route('all_orders.show', encrypt($order->id)) }}" class="fw-600 text-primary">#{{ $order->code }}</a>
                                @if ($shop)
                                    <div><span class="badge badge-inline {{ $shop->business_category == 'food' ? 'badge-warning' : 'badge-info' }}">{{ $shop->business_category == 'food' ? 'Stufood' : 'Stuqet' }}</span></div>
                                @endif
                            @else
                                {{ $conversation->title }}
                            @endif
                        </td>
                        <td>{{ $conversation->sender?->name ?? translate('Deleted user') }}</td>
                        <td>{{ $shop?->name ?? $conversation->receiver?->name ?? translate('Deleted user') }}</td>
                        <td>{{ $conversation->messages_count }}</td>
                        <td>{{ $conversation->messages_max_created_at ?? $conversation->updated_at }}</td>
                        <td>
                            @if ($conversation->receiver_viewed == 0)
                                <span class="badge badge-inline badge-secondary">{{ translate('Vendor') }}</span>
                            @endif
                            @if ($conversation->sender_viewed == 0)
                                <span class="badge badge-inline badge-secondary">{{ translate('Customer') }}</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <a class="btn btn-soft-primary btn-icon btn-circle btn-sm" href="{{ route('order_conversations.show', encrypt($conversation->id)) }}" title="{{ translate('View') }}">
                                <i class="las la-eye"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">{{ translate('No order conversations yet.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div class="aiz-pagination">
            {{ $conversations->links() }}
        </div>
    </div>
</div>

@endsection
