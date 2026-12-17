{{-- Trang đăng nhập: cột thương hiệu bên trái (render hook SIMPLE_LAYOUT_START, chỉ cho trang Login). --}}
@php
    $board = [
        'Tiếp nhận' => [['51K-123.45', 'Bảo dưỡng'], ['30E-678.90', 'Chẩn đoán']],
        'Đang sửa' => [['51H-345.67', 'Gầm & phanh'], ['29A-246.80', 'Điện lạnh'], ['60A-112.23', 'Đồng sơn']],
        'Chờ giao' => [['51G-909.12', 'Đã thu tiền']],
    ];
@endphp
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Lora:ital,wght@1,500;1,600&display=swap" rel="stylesheet">
<aside class="vt-auth-aside" aria-label="Giới thiệu {{ config('garage.product_name') }}">
    <div class="vt-auth-top">
        <span class="vt-auth-mark">{{ config('garage.product_name') }}</span>
        <span class="vt-auth-kicker">Quản lý xưởng dịch vụ ô tô</span>
    </div>

    <div class="vt-auth-copy">
        <h2>Cả xưởng trong <em>một màn hình.</em></h2>
        <p>Tiếp nhận, báo giá, điều phối thợ, kho phụ tùng và thu tiền nối liền nhau, từ lúc xe vào cổng đến lúc bàn giao.</p>
        <ul>
            <li>Khách duyệt báo giá ngay trên điện thoại</li>
            <li>Bảng điều phối xe cập nhật theo thời gian thực</li>
            <li>Doanh thu, công nợ và lãi gộp xem trong ngày</li>
        </ul>
    </div>

    <div class="vt-board" aria-hidden="true">
        <div class="vt-board-head"><span><i></i>Bảng điều phối xe</span><small>Minh họa</small></div>
        <div class="vt-board-cols">
            @foreach ($board as $col => $cards)
                <div class="vt-col">
                    <p>{{ $col }} <b>{{ count($cards) }}</b></p>
                    @foreach ($cards as [$plate, $job])
                        <div class="vt-card {{ $col === 'Đang sửa' && $loop->first ? 'is-hot' : '' }}"><span>{{ $plate }}</span><small>{{ $job }}</small></div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</aside>
