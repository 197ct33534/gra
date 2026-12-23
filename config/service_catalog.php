<?php

// Danh mục dịch vụ có sẵn cho trang công khai. Gara chọn nhóm nào hiện ra bằng GARAGE_PUBLIC_SERVICES trong .env
// (mã cách nhau dấu phẩy, theo đúng thứ tự muốn hiện), ví dụ: maintenance,repair,aircon,rescue
// short: dùng trong câu văn · icon: nét vẽ trên khung 24×24.
return [
    'maintenance' => [
        'name' => 'Bảo dưỡng định kỳ', 'short' => 'bảo dưỡng',
        'detail' => 'Thay dầu máy, lọc và kiểm tra các hạng mục theo mốc km hoặc thời gian sử dụng của xe.',
        'items' => ['Thay dầu và lọc', 'Kiểm tra phanh', 'Kiểm tra các mức dung dịch'],
        'icon' => '<path d="M12 3c-2.2 3.6-5.5 7-5.5 10.4a5.5 5.5 0 0 0 11 0C17.5 10 14.2 6.6 12 3Z"/><path d="M9.5 14.2a2.6 2.6 0 0 0 2.5 2.6"/>',
    ],
    'repair' => [
        'name' => 'Sửa chữa gầm, máy, điện', 'short' => 'sửa chữa gầm – máy – điện',
        'detail' => 'Kiểm tra, chẩn đoán và khắc phục hư hỏng ở hệ thống treo, phanh, động cơ và điện trên xe.',
        'items' => ['Chẩn đoán động cơ', 'Kiểm tra hệ thống treo', 'Kiểm tra điện và điều hòa'],
        'icon' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4l-5.6 5.6a1.8 1.8 0 0 0 2.6 2.6l5.6-5.6a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.6-.6-.6-2.6 2.5-2.5Z"/>',
    ],
    'bodywork' => [
        'name' => 'Đồng sơn', 'short' => 'đồng sơn',
        'detail' => 'Gò, hàn và sơn lại những vị trí trầy xước, móp méo trên thân vỏ xe.',
        'items' => ['Xử lý vết móp', 'Phục hồi thân vỏ', 'Sơn lại theo vị trí'],
        'icon' => '<path d="M5 15h14M6.5 15l1.6-4.2A2 2 0 0 1 10 9.5h4a2 2 0 0 1 1.9 1.3L17.5 15"/><rect x="3.5" y="15" width="17" height="3.5" rx="1.2"/><path d="M7 18.5v1.5M17 18.5v1.5"/>',
    ],
    'aircon' => [
        'name' => 'Điện lạnh, điều hòa', 'short' => 'điện lạnh',
        'detail' => 'Tìm nguyên nhân điều hòa kém mát, có mùi hoặc kêu, rồi vệ sinh, nạp gas hoặc thay thế khi cần.',
        'items' => ['Kiểm tra gas và rò rỉ', 'Vệ sinh dàn lạnh', 'Kiểm tra lốc lạnh'],
        'icon' => '<path d="M12 3v18M4.2 7.5l15.6 9M19.8 7.5l-15.6 9"/><path d="m9.5 4.5 2.5 2 2.5-2M9.5 19.5l2.5-2 2.5 2"/>',
    ],
    'tires' => [
        'name' => 'Lốp, mâm, cân chỉnh', 'short' => 'lốp và cân chỉnh thước lái',
        'detail' => 'Vá, thay lốp, cân bằng động và chỉnh góc đặt bánh khi xe bị nhao lái hoặc mòn lốp lệch.',
        'items' => ['Vá và thay lốp', 'Cân bằng động', 'Cân chỉnh thước lái'],
        'icon' => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="3.5"/><path d="M12 3.5v5M12 15.5v5M3.5 12h5M15.5 12h5"/>',
    ],
    'detailing' => [
        'name' => 'Rửa xe, chăm sóc xe', 'short' => 'chăm sóc xe',
        'detail' => 'Rửa xe, vệ sinh nội thất, khoang máy và đánh bóng để xe sạch, giữ màu sơn lâu hơn.',
        'items' => ['Rửa xe', 'Vệ sinh nội thất', 'Đánh bóng sơn'],
        'icon' => '<path d="M12 3.5 13.8 9l5.7 1.8-5.7 1.9L12 18.2l-1.8-5.5-5.7-1.9L10.2 9 12 3.5Z"/><path d="M19 16.5v4M17 18.5h4"/>',
    ],
    'accessories' => [
        'name' => 'Phụ kiện, nâng cấp xe', 'short' => 'lắp phụ kiện',
        'detail' => 'Tư vấn và lắp phụ kiện hợp với đời xe, báo rõ hạng mục nào ảnh hưởng tới đăng kiểm.',
        'items' => ['Màn hình, camera', 'Cảm biến', 'Nội thất, đèn'],
        'icon' => '<rect x="3.5" y="5.5" width="17" height="11" rx="1.8"/><path d="M9 20h6M12 16.5V20M7.5 12.5l2.5-3 2 2 1.8-2 2.7 3"/>',
    ],
    'rescue' => [
        'name' => 'Cứu hộ, sửa lưu động', 'short' => 'cứu hộ',
        'detail' => 'Xe chết máy, thủng lốp hoặc hết bình giữa đường: gọi gara, cho biết vị trí và tình trạng xe.',
        'items' => ['Kích bình, thay bình', 'Thay lốp tại chỗ', 'Kéo xe về gara'],
        'icon' => '<path d="M3 16.5V9h8v7.5M11 12h4.2l3.3 2.2 2.5.5v1.8"/><circle cx="7" cy="17.5" r="2"/><circle cx="17" cy="17.5" r="2"/><path d="M9 17.5h6M5 9l7-4.5"/>',
    ],
    'insurance' => [
        'name' => 'Sửa xe bảo hiểm', 'short' => 'sửa xe bảo hiểm',
        'detail' => 'Hỗ trợ chụp ảnh, lập hồ sơ và phối hợp giám định khi xe có bảo hiểm thân vỏ.',
        'items' => ['Hướng dẫn hồ sơ', 'Phối hợp giám định', 'Sửa theo hạng mục duyệt'],
        'icon' => '<path d="M12 3.5 19 6v5.5c0 4.3-2.9 7.4-7 9-4.1-1.6-7-4.7-7-9V6l7-2.5Z"/><path d="m8.8 12 2.3 2.3 4.2-4.4"/>',
    ],
];
