<?php

// Điền dữ liệu đã xác nhận trước khi public. Giá gồm đơn vị, ảnh dùng đường dẫn trong public/.
// Chỉ đăng đánh giá có sự đồng ý của khách. Để trống để ẩn mục tương ứng.
$site = [
    'sample' => false,
    'phone' => env('GARAGE_PUBLIC_PHONE'),
    'address' => env('GARAGE_PUBLIC_ADDRESS'),
    'hours' => env('GARAGE_PUBLIC_HOURS'),
    'maps' => env('GARAGE_PUBLIC_MAPS_URL'),
    'zalo' => env('GARAGE_PUBLIC_ZALO'),
    'facebook' => env('GARAGE_PUBLIC_FACEBOOK'),
    // Ảnh thật của gara: thả file jpg/png/webp vào thư mục này trong public/ là trang tự hiện.
    // Ảnh mặt tiền đặt tên "mat-tien.jpg"; các ảnh khác lấy tên file làm chú thích ("01 Thay dầu Vios.jpg").
    'photo_dir' => 'gara',
    // Hai ảnh minh họa dùng khi gara chưa có ảnh thật.
    'hero' => 'workshop.webp',
    'team' => 'mechanic.webp',
    'stats' => [
        'Năm hoạt động' => null,
        'Xe mỗi tháng' => null,
        'Điểm đánh giá' => null,
        'Bảo hành' => null,
        'Hãng xe phục vụ' => env('GARAGE_PUBLIC_BRANDS'),
    ],
    // Giá và thời gian theo nhóm dịch vụ. Tên, mô tả, hạng mục lấy từ config/service_catalog.php,
    // muốn sửa riêng cho gara thì thêm 'detail' hoặc 'items' vào đây.
    'services' => [
        'maintenance' => ['price' => null, 'duration' => null],
        'repair' => ['price' => null, 'duration' => null],
        'bodywork' => ['price' => null, 'duration' => null],
    ],
    'reviews' => [
        ['name' => null, 'car' => null, 'service' => null, 'quote' => null],
        ['name' => null, 'car' => null, 'service' => null, 'quote' => null],
    ],
    'menu' => ['dich-vu' => 'Dịch vụ', 'hinh-anh' => 'Hình ảnh', 'vi-sao' => 'Vì sao chọn chúng tôi', 'danh-gia' => 'Đánh giá', 'lien-he' => 'Liên hệ'],
];

// Chỉ dùng trên bản trình diễn. Không đưa thông tin mẫu vào cấu hình vận hành.
if (env('GARAGE_PREVIEW', false)) {
    $site = array_replace_recursive($site, [
        'sample' => true,
        'maps' => env('GARAGE_PUBLIC_MAPS_URL') ?: 'https://maps.app.goo.gl/PzVNXKEQK59hpXbX7',
        'zalo' => env('GARAGE_PUBLIC_ZALO') ?: env('GARAGE_PUBLIC_PHONE'),
        'hours' => 'Thứ 2 – Thứ 7, 07:30 – 18:00',
        'closed_weekdays' => [0], // 0 = Chủ nhật, dùng khi gợi ý ngày mang xe đến.
        'stats' => [
            'Năm hoạt động' => '12 năm',
            'Xe mỗi tháng' => '180 xe',
            'Điểm đánh giá' => '4,8/5',
            'Bảo hành' => '6 tháng',
            'Hãng xe phục vụ' => env('GARAGE_PUBLIC_BRANDS') ?: 'Toyota, Mazda, Kia, Hyundai',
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
