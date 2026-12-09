<?php

// Điền dữ liệu đã xác nhận trước khi public. Giá gồm đơn vị, ảnh dùng đường dẫn trong public/.
// Chỉ đăng đánh giá có sự đồng ý của khách. Để trống để hiển thị trạng thái chờ.
return [
    'phone' => null,
    'address' => null,
    'hours' => env('GARAGE_PUBLIC_HOURS'),
    'maps' => env('GARAGE_PUBLIC_MAPS_URL'),
    'zalo' => null,
    'hero' => 'workshop.webp',
    'team' => 'mechanic.webp',
    'stats' => [
        'Năm hoạt động' => null,
        'Xe mỗi tháng' => null,
        'Điểm đánh giá' => null,
        'Bảo hành' => null,
        'Hãng xe phục vụ' => null,
    ],
    'services' => [
        'maintenance' => ['price' => null, 'duration' => null, 'items' => ['Thay dầu và lọc', 'Kiểm tra phanh', 'Kiểm tra các mức dung dịch']],
        'repair' => ['price' => null, 'duration' => null, 'items' => ['Chẩn đoán động cơ', 'Kiểm tra hệ thống treo', 'Kiểm tra điện và điều hòa']],
        'bodywork' => ['price' => null, 'duration' => null, 'items' => ['Xử lý vết móp', 'Phục hồi thân vỏ', 'Sơn lại theo vị trí']],
    ],
    'reviews' => [
        ['name' => null, 'car' => null, 'service' => null, 'quote' => null],
        ['name' => null, 'car' => null, 'service' => null, 'quote' => null],
    ],
    'menu' => ['dich-vu' => 'Dịch vụ', 'vi-sao' => 'Vì sao chọn chúng tôi', 'danh-gia' => 'Đánh giá', 'lien-he' => 'Liên hệ'],
];
