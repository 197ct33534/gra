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
    // Quyết định nghiệp vụ từng gara chọn khác nhau được. Số câu và tình huống: docs/quyet-dinh-nghiep-vu.md.
    'policies' => [
        // Câu 1: order = tổng mọi khoản cố vấn giảm không quá mức cho phép; line = chỉ xét từng ô.
        'advisor_discount_scope' => env('GARAGE_ADVISOR_DISCOUNT_SCOPE', 'order'),
        // Câu 2: warn = giao xe chưa có hóa đơn thì nhắc và cho lập sau; block = phải có hóa đơn mới giao.
        'delivery_without_invoice' => env('GARAGE_DELIVERY_WITHOUT_INVOICE', 'warn'),
        // Câu 3, 4: cố vấn có được sửa giá bán phụ tùng, hạn mức nợ của khách không.
        'advisor_edits_selling_price' => (bool) env('GARAGE_ADVISOR_EDITS_PRICE', false),
        'advisor_edits_credit_limit' => (bool) env('GARAGE_ADVISOR_EDITS_CREDIT_LIMIT', false),
        // Câu 5: tiền mở ca khác số ca trước đã đếm thì bắt ghi lý do.
        'check_opening_cash' => (bool) env('GARAGE_CHECK_OPENING_CASH', true),
        // Câu 8: chiết khấu hợp đồng đội xe tự trừ vào labor = tiền công; all = cả phụ tùng; manual = không tự trừ.
        'contract_discount' => env('GARAGE_CONTRACT_DISCOUNT', 'labor'),
        // Câu 9: cho một công ty có hai hợp đồng đang bật chồng ngày.
        'allow_overlapping_contracts' => (bool) env('GARAGE_ALLOW_OVERLAPPING_CONTRACTS', false),
        // Câu 13: "Chi phí nhỏ" ở Sổ quỹ tự cộng vào chi phí tháng.
        'petty_cash_in_expenses' => (bool) env('GARAGE_PETTY_CASH_IN_EXPENSES', true),
        // Câu 14: tiền hoàn trừ vào refund = tháng hoàn tiền; delivery = tháng giao xe. Dùng cho lãi gộp và KPI cố vấn.
        'refund_month' => env('GARAGE_REFUND_MONTH', 'refund'),
        // Câu 15: doanh thu hôm nay, 7 ngày, tháng tính theo payment = ngày thu tiền; invoice = ngày lập hóa đơn.
        'revenue_date' => env('GARAGE_REVENUE_DATE', 'payment'),
        // Câu 16: ODO tăng quá số km này so với lần trước thì hỏi lại. 0 = không hỏi.
        'odo_jump_km' => (int) env('GARAGE_ODO_JUMP_KM', 50000),
        // Câu 17: chặn giờ hẹn giao đã qua.
        'block_past_promise' => (bool) env('GARAGE_BLOCK_PAST_PROMISE', true),
        // Câu 18: lệnh đã giao còn sửa được notes = ghi chú và hồ sơ bảo hiểm; none = không sửa gì.
        'delivered_order_edit' => env('GARAGE_DELIVERED_ORDER_EDIT', 'notes'),
        // Câu 19, 20: Bảng điều phối hỏi lại khi kéo thẻ làm duyệt / hủy duyệt báo giá, và cảnh báo khi kho còn thiếu.
        'board_confirm_quote' => (bool) env('GARAGE_BOARD_CONFIRM_QUOTE', true),
        'board_warn_shortage' => (bool) env('GARAGE_BOARD_WARN_SHORTAGE', true),
        // Câu 21: giao xe bảo hành xong thì thẻ dùng tiếp được tới hết hạn cũ.
        'warranty_reusable' => (bool) env('GARAGE_WARRANTY_REUSABLE', true),
        // Câu 22: đếm tháng bảo dưỡng từ service = lần thay nhớt gần nhất; visit = lần vào xưởng gần nhất.
        'maintenance_counts_from' => env('GARAGE_MAINTENANCE_COUNTS_FROM', 'service'),
        // Câu 23: mã dịch vụ được coi là đã bảo dưỡng, cách nhau dấu phẩy.
        'maintenance_services' => array_values(array_filter(array_map('trim', explode(',', (string) env('GARAGE_MAINTENANCE_SERVICES', 'BD-5K,BD-20K,BD-40K'))))),
        // Câu 24: tin nhắc lịch, đã nhận tiền, hóa đơn điện tử cũng cần khách đồng ý nhận tin.
        'service_messages_need_consent' => (bool) env('GARAGE_SERVICE_MESSAGES_NEED_CONSENT', false),
        // Câu 25, 26, 27: ai được xem.
        'technician_sees_phone' => (bool) env('GARAGE_TECHNICIAN_SEES_PHONE', false),
        'technician_sees_feedback' => (bool) env('GARAGE_TECHNICIAN_SEES_FEEDBACK', false),
        'advisor_sees_supplier_debt' => (bool) env('GARAGE_ADVISOR_SEES_SUPPLIER_DEBT', false),
        // Câu 28: lệnh bảo hành 0 đ có tính vào tỷ lệ duyệt báo giá của cố vấn không.
        'warranty_in_approval_rate' => (bool) env('GARAGE_WARRANTY_IN_APPROVAL_RATE', false),
        // Câu 30: cột Làm lại đếm cho original = người làm lần đầu; redo = người sửa lại.
        'redo_counts_for' => env('GARAGE_REDO_COUNTS_FOR', 'original'),
        // Câu 33: trùng số hóa đơn nhà cung cấp thì warn = cảnh báo, vẫn cho lưu; block = chặn, trừ khi cùng đơn mua.
        'duplicate_supplier_invoice' => env('GARAGE_DUPLICATE_SUPPLIER_INVOICE', 'warn'),
        // Câu 35: khoản "Trả ngay" chưa trả tính quá hạn từ hôm sau ngày hóa đơn.
        'pay_now_becomes_overdue' => (bool) env('GARAGE_PAY_NOW_BECOMES_OVERDUE', true),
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
