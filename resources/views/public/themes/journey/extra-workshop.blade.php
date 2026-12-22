{{-- Các bước khách thấy trên trang theo dõi; sáng dần theo tay cuộn. --}}
<ol class="hv-steps">
    @foreach (['Tiếp nhận', 'Kiểm tra', 'Duyệt báo giá', 'Đang sửa chữa', 'Giao xe'] as $step)
        <li data-hv-at="{{ $loop->index * .2 }}">{{ $step }}</li>
    @endforeach
</ol>
@isset($demoLinks['status'])
    <a class="hv-link" href="{{ $demoLinks['status'] }}" target="_blank" rel="noopener">Mở thử trang theo dõi xe ↗</a>
@endisset
