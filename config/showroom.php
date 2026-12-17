<?php

// Điền dữ liệu đã xác nhận trước khi public. Giá gồm đơn vị, ảnh dùng đường dẫn trong public/.
// Chỉ đăng đánh giá có sự đồng ý của khách. Để trống để ẩn mục tương ứng.
$site = [
    'sample' => false,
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

// Chỉ dùng trên bản trình diễn. Không đưa thông tin mẫu vào cấu hình vận hành.
if (env('GARAGE_PREVIEW', false)) {
    $site = array_replace_recursive($site, [
        'sample' => true,
        'phone' => '0000 888 686',
        'zalo' => '0000888686',
        'address' => '123 Đường Xe Hơi, Quận 7, TP. Hồ Chí Minh',
        'maps' => 'https://www.google.com/maps/search/?api=1&query=Quan+7+Ho+Chi+Minh',
        'hours' => 'Thứ 2 – Thứ 7, 07:30 – 18:00',
        'stats' => [
            'Năm hoạt động' => '12 năm',
            'Xe mỗi tháng' => '180 xe',
            'Điểm đánh giá' => '4,8/5',
            'Bảo hành' => '6 tháng',
            'Hãng xe phục vụ' => 'Toyota, Mazda, Kia, Hyundai',
        ],
        'services' => [
            'maintenance' => ['price' => '450.000 đ', 'duration' => '60 – 90 phút'],
            'repair' => ['price' => '350.000 đ', 'duration' => '2 – 4 giờ'],
            'bodywork' => ['price' => '900.000 đ', 'duration' => '1 – 3 ngày'],
        ],
        'reviews' => [
            ['name' => 'Anh Minh', 'car' => 'Toyota Vios', 'service' => 'Bảo dưỡng định kỳ',
                'quote' => 'Tôi đặt lịch trước nên đến là được nhận xe. Thợ giải thích rõ món nào cần thay, món nào còn dùng được.'],
            ['name' => 'Chị Lan', 'car' => 'Mazda CX-5', 'service' => 'Đồng sơn',
                'quote' => 'Cửa xe bị xước một đường khá dài. Lúc nhận xe tôi phải nhìn kỹ mới nhận ra chỗ vừa sơn lại.'],
        ],
    ]);
}

return $site;
