{{-- Minh họa màn hình báo giá (không phải số liệu thật) --}}
@php($quoteUrl = $demoLinks['quote'] ?? null)
<{{ $quoteUrl ? 'a' : 'div' }} class="hv-phone" @if ($quoteUrl) href="{{ $quoteUrl }}" target="_blank" rel="noopener" @else aria-hidden="true" @endif>
    <span class="hv-phone-in">
        <span class="hv-phone-top"><b>{{ $quoteUrl ? 'Toyota Vios' : 'Báo giá' }}</b><small>Minh họa</small></span>
        @foreach ($site['services']['maintenance']['items'] ?? [] as $task)
            <span class="hv-phone-row" style="--at: {{ .18 + $loop->index * .16 }}"><span>{{ $task }}</span><i></i></span>
        @endforeach
        <span class="hv-phone-sum"><span>Tổng cộng</span><i></i></span>
        <span class="hv-phone-ok">{{ $quoteUrl ? 'Đã duyệt · 495.000 đ gồm VAT' : 'Đồng ý sửa chữa' }}</span>
        @if ($quoteUrl)
            <span class="mock-link-label">Bấm để mở báo giá mẫu ↗</span>
        @endif
    </span>
</{{ $quoteUrl ? 'a' : 'div' }}>
