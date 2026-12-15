<div class="border-bottom-dashed2 pb-2">
    <div class="text-color font-weight-bold mb-1">{{ translate('Shop Address') }}</div>
    <div class="text-break" style="white-space: pre-line;">{{ filled($shop->address) ? $shop->address : translate('Not provided') }}</div>
    @if(filled($shop->phone))
        <div class="text-break">{{ translate('Shop Phone') }}: {{ $shop->phone }}</div>
    @endif
</div>
