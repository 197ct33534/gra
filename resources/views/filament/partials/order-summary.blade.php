@php
    $order = $getRecord();
    $declined = $order->quote_rejected_at && in_array($order->status->value, ['diagnosing', 'quoted'], true);
    $approved = $order->status === \App\Enums\WorkOrderStatus::CustomerApproved;
    $status = $declined ? 'Khách đã từ chối' : $order->status->getLabel();
    $time = $declined ? $order->quote_rejected_at : ($approved ? $order->quote_approved_at : null);
@endphp
<section class="garage-order" aria-label="Thông tin lệnh đã lưu">
    <div class="garage-vehicle">
        <img src="{{ asset('images/garage-sedan.webp') }}" alt="">
        <div>
            <small>{{ \App\Models\Vehicle::nameOf($order->vehicle) }}</small>
            <strong>{{ $order->vehicle?->license_plate ?: $order->code }}</strong>
        </div>
    </div>
    <div>
        <span @class(['garage-state', 'is-approved' => $approved, 'is-declined' => $declined])>{{ $status }}</span>
        @if ($time)
            <small>{{ $time->timezone(config('garage.timezone'))->format('H:i · d/m/Y') }}</small>
        @endif
        @if (filled($order->quote_reject_reason) && in_array($order->status->value, ['diagnosing', 'quoted'], true))
            <small>{{ $declined ? 'Lý do' : 'Lần trước khách từ chối' }}: {{ $order->quote_reject_reason }}</small>
        @endif
    </div>
    @if (\App\Models\User::currentCanSeeMoney() && $order->final_amount !== null)
        <div class="garage-order-total">
            <small>Tổng tiền đã lưu</small>
            <strong>{{ \App\Support\VietnameseMoney::format($order->final_amount) }}</strong>
        </div>
    @endif
</section>
