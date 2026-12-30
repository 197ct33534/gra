<?php

// Nhóm dịch vụ hiện trên trang công khai: chọn từ config/service_catalog.php. Mã lạ thì bỏ qua.
$catalog = array_map(fn (array $service): string => $service['name'], require __DIR__.'/service_catalog.php');
$picked = array_filter(
    array_map('trim', explode(',', (string) env('GARAGE_PUBLIC_SERVICES', ''))),
    fn (string $key): bool => isset($catalog[$key]),
);
$publicServices = [];
foreach ($picked ?: ['maintenance', 'repair', 'bodywork'] as $key) {
    $publicServices[$key] = $catalog[$key];
}

return [
    'preview' => env('GARAGE_PREVIEW', false),
    'demo_activity' => env('GARAGE_DEMO_ACTIVITY', false),
    // Mật khẩu chung của tài khoản demo khi chạy db:seed. Bắt buộc (từ 12 ký tự) nếu trang không chạy ở localhost.
    'demo_password' => env('GARAGE_DEMO_PASSWORD'),
    // File chứa các bản xem thử theo tên gara (App\Support\DemoGarage). Để trống = storage/app/demo-gara.json.
    'demo_file' => null,
    // Mẫu công khai: classic | night | family | swiss | bento | journey | velocity.
    // Bản demo mở mẫu trong video, gara đang vận hành giữ nguyên lựa chọn cũ.
    'public_theme' => env('GARAGE_PUBLIC_THEME', env('GARAGE_PREVIEW', false) ? 'velocity' : 'classic'),
    'product_name' => env('GARAGE_PRODUCT_NAME') ?: env('GARAGE_NAME', 'Trung Nghĩa'),
    'bank_simulation' => env('GARAGE_BANK_SIMULATION', false),
    'public_services' => $publicServices,
    'public_maps_url' => env('GARAGE_PUBLIC_MAPS_URL'),
    'public_hours' => env('GARAGE_PUBLIC_HOURS'),
    'onboarding_tour_enabled' => env('GARAGE_ONBOARDING_TOUR_ENABLED', false),
    'name' => env('GARAGE_NAME', 'Trung Nghĩa'),
    'address' => env('GARAGE_ADDRESS', 'Số 123 Đường Xe Hơi, Quận 7, TP. Hồ Chí Minh'),
    'hotline' => env('GARAGE_HOTLINE', '0901234567'),
    'bank_id' => env('GARAGE_BANK_ID', 'MB'),
    'account_no' => env('GARAGE_ACCOUNT_NO', '0901234567'),
    'account_name' => env('GARAGE_ACCOUNT_NAME', 'GARAGE TRUNG NGHIA'),
    'warranty_terms' => env('GARAGE_WARRANTY', 'Bảo hành phụ tùng 06 tháng hoặc 10.000 km tùy điều kiện nào đến trước.'),
    // Alias cũ: một số view/PDF còn đọc config('garage.warranty') dạng chuỗi.
    'warranty' => env('GARAGE_WARRANTY', 'Bảo hành phụ tùng 06 tháng hoặc 10.000 km tùy điều kiện nào đến trước.'),
    // Cố vấn dịch vụ được giảm giá / bán dưới bảng giá tối đa bao nhiêu %; vượt mức cần chủ gara.
    'advisor_max_discount_percent' => (float) env('GARAGE_ADVISOR_MAX_DISCOUNT', 10),
    // Thợ hưởng mặc định bao nhiêu % tiền công hạng mục mình làm (đè được theo từng thợ hoặc khoán cố định theo dịch vụ).
    'default_commission_percent' => (float) env('GARAGE_DEFAULT_COMMISSION', 30),
    // Đọc qua config (không gọi env() trong code) để vẫn đúng khi chạy `php artisan config:cache`.
    'backup' => [
        'disk' => env('BACKUP_DISK', 'local'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    ],
    'maintenance' => [
        'interval_km' => (int) env('GARAGE_SERVICE_INTERVAL_KM', 5000),
        'interval_months' => (int) env('GARAGE_SERVICE_INTERVAL_MONTHS', 3),
        // Dùng khi xe mới có một lần vào xưởng, chưa đủ dữ liệu ước số km/ngày.
        'default_km_per_day' => (float) env('GARAGE_DEFAULT_KM_PER_DAY', 40),
        // Nhắc trước khi đến hạn bao nhiêu ngày, và không nhắc lại một xe trong bao nhiêu ngày.
        'remind_before_days' => (int) env('GARAGE_REMIND_BEFORE_DAYS', 14),
        'remind_again_after_days' => (int) env('GARAGE_REMIND_AGAIN_AFTER_DAYS', 30),
    ],
    'messaging' => [
        // log = giả lập (ghi log, không gửi thật); zalo_zns / sms_brandname khi có tài khoản nhà cung cấp.
        'driver' => env('GARAGE_MESSAGING_DRIVER', 'log'),
        'channel' => env('GARAGE_MESSAGING_CHANNEL', 'zalo'),
    ],
    'bank_webhook' => [
        // Khóa API khai báo trên SePay (header "Authorization: Apikey <khóa>").
        'sepay_api_key' => env('SEPAY_WEBHOOK_API_KEY'),
    ],
    'timezone' => env('GARAGE_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'lift_bays' => array_map(
        fn (int $bay): string => 'Cầu '.$bay,
        range(1, max(1, (int) env('GARAGE_LIFT_BAYS', 6))),
    ),
    'time_clock' => [
        // Phiên chấm công dài hơn số giờ này (hoặc chạy qua ngày khác) coi là quên bấm dừng: thợ khai giờ nghỉ, cố vấn duyệt.
        'long_session_hours' => (int) env('GARAGE_CLOCK_LONG_HOURS', 10),
    ],
    'purchasing' => [
        // weighted_average = bình quân gia quyền; last_purchase = lấy giá lần nhập mới nhất.
        'cost_method' => env('GARAGE_COST_METHOD', 'weighted_average'),
        'default_vat_rate' => (int) env('GARAGE_PURCHASE_VAT_RATE', 8),
    ],
    'appointments' => [
        'default_duration_minutes' => (int) env('GARAGE_APPOINTMENT_MINUTES', 60),
        'bay_buffer_minutes' => (int) env('GARAGE_BAY_BUFFER_MINUTES', 15),
        'remind_before_hours' => (int) env('GARAGE_APPOINTMENT_REMIND_HOURS', 24),
        // Giờ nhận xe cho khách chọn trên trang đặt lịch, dạng HH:MM.
        'booking_from' => env('GARAGE_BOOKING_FROM', '07:30'),
        'booking_to' => env('GARAGE_BOOKING_TO', '17:30'),
    ],
    'cash' => [
        // true = bắt buộc mở ca trước khi thu tiền mặt; false = bỏ qua ghi quỹ (không khuyến nghị).
        'require_open_session_for_cash' => (bool) env('GARAGE_CASH_REQUIRE_SESSION', true),
    ],
    'warranty_defaults' => [
        'default_months' => (int) env('GARAGE_WARRANTY_MONTHS', 6),
        'default_km' => (int) env('GARAGE_WARRANTY_KM', 10000),
    ],
    'einvoice' => [
        // log = giả lập; viettel / fpt / misa / easyinvoice khi có tài khoản.
        'driver' => env('GARAGE_EINVOICE_DRIVER', 'log'),
        'series' => env('GARAGE_EINVOICE_SERIES', 'C26T'),
        'template' => env('GARAGE_EINVOICE_TEMPLATE', '1'),
        'require_paid' => (bool) env('GARAGE_EINVOICE_REQUIRE_PAID', true),
    ],
    'messaging_retry' => [
        'max_attempts' => (int) env('GARAGE_MESSAGING_MAX_ATTEMPTS', 3),
    ],
    'loyalty' => [
        // 1 điểm / bao nhiêu VND doanh thu khi bàn giao.
        'vnd_per_point' => (int) env('GARAGE_LOYALTY_VND_PER_POINT', 10000),
        // 1 điểm đổi được bao nhiêu VND trên hóa đơn.
        'redeem_vnd_per_point' => (int) env('GARAGE_LOYALTY_REDEEM_VND', 1000),
    ],
    'vehicle_documents' => [
        'warn_before_days' => (int) env('GARAGE_DOC_WARN_DAYS', 30),
    ],
    'branches' => [
        // true = nhân viên chỉ thấy dữ liệu chi nhánh của mình (admin vẫn thấy hết).
        'enforce_scope' => (bool) env('GARAGE_BRANCH_ENFORCE', false),
    ],
    'status_notify' => [
        'enabled' => (bool) env('GARAGE_STATUS_NOTIFY', true),
    ],
    'webhooks' => [
        // URL nhận POST JSON khi RO bàn giao (Zapier / Make / n8n…). Để trống = tắt.
        'delivered_url' => env('GARAGE_WEBHOOK_DELIVERED_URL'),
        // HMAC-SHA256 body → header X-Garage-Signature: sha256=<hex>
        'secret' => env('GARAGE_WEBHOOK_SECRET'),
    ],
];
