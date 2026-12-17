# Bàn giao admin Trung Nghĩa

Dữ liệu trên cổng 8139 là dữ liệu mẫu dùng để trình diễn. Dùng một SQLite riêng cho buổi demo. Seeder xóa mọi bảng nghiệp vụ của kết nối được chọn trước khi dựng lại dữ liệu. Chỉ chạy lệnh nạp lại trong cửa sổ PowerShell đã thiết lập đúng kết nối dưới đây.

## Chạy hoặc làm mới bản demo trên máy này

Tại thư mục dự án, chạy trong một cửa sổ PowerShell riêng:

```powershell
$demoDir = 'D:/Codex-tmp/gra_o_to'
New-Item -ItemType Directory -Force $demoDir | Out-Null
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = 'D:/Codex-tmp/gra_o_to/vt-20261209.sqlite'
$env:DB_URL = ''
$env:APP_URL = 'http://127.0.0.1:8139'
$env:GARAGE_PREVIEW = 'true'
$env:GARAGE_BANK_SIMULATION = 'false'
$env:GARAGE_MESSAGING_DRIVER = 'log'
$env:GARAGE_EINVOICE_DRIVER = 'log'
$env:TELEGRAM_BOOKING_BOT_TOKEN = ''
$env:TELEGRAM_BOOKING_CHAT_ID = ''
$env:SESSION_COOKIE = 'vt_preview'
$env:SESSION_DRIVER = 'file'
$env:CACHE_STORE = 'array'
$env:BROADCAST_CONNECTION = 'log'
$env:QUEUE_CONNECTION = 'database'
if (Test-Path bootstrap/cache/config.php) { throw 'Dùng checkout demo riêng với config chưa cache.' }
if (!(Test-Path $env:DB_DATABASE)) { New-Item -ItemType File $env:DB_DATABASE | Out-Null }
php artisan migrate
if ($LASTEXITCODE -ne 0) { throw 'Migration thất bại.' }
php artisan config:show database.connections.sqlite.database
# Xác nhận đường dẫn kết thúc bằng vt-20261209.sqlite trước khi chạy lại seeder.
php artisan db:seed
php artisan serve --host=127.0.0.1 --port=8139 --no-reload
```

Mở /admin/login bằng admin@gara.vn và mật khẩu password. Chọn /dat-lich trên cùng cổng để trình diễn website → lịch hẹn. Dùng menu ⋮ trên lệnh để xem hoặc in báo giá, mở liên kết duyệt và theo dõi xe.

Khi go-live, tạo database vận hành riêng, chạy migrate, tạo người dùng thật và cấu hình tên miền HTTPS, tài khoản thu tiền, dữ liệu gara, các kênh gửi thật. Tắt GARAGE_PREVIEW và GARAGE_BANK_SIMULATION. Có thể bỏ riêng file SQLite demo sau khi dừng server demo.

## Thay đổi trong bản bàn giao

- Dashboard ưu tiên thực thu, xe, công nợ theo bên trả, lệnh trễ và lãi gộp. Nút Thu tiền mở danh sách hóa đơn còn nợ. Biểu đồ hiển thị đồng Việt Nam.
- Trang chăm sóc khách đã gỡ banner nhắc .env và chế độ giả lập. Nút giả lập chuyển khoản chỉ dành cho local/dev khi bật cờ và tắt preview.
- Việt hóa bộ đếm kết quả, nhãn Có/Không, Active, hướng dẫn tìm kiếm, tên báo cáo tuổi nợ và lãi lỗ, nhãn báo giá và sổ quỹ. Điều chỉnh tên mặt hàng trong mẫu nhập danh mục. Liên kết trên bản demo dùng APP_URL của server đang chạy.
- Dữ liệu bổ sung gồm lịch đặt hôm nay/ngày mai, lịch đã tiếp nhận hoặc hủy, lệnh ở các bước chẩn đoán/duyệt/kiểm tra, nhà cung cấp, phiếu nhập và khoản phải trả. Ngày nhận xe và ghi nhận doanh thu của chuỗi lượt sửa gần nhất dịch theo ngày seed. Hóa đơn, tồn kho và bảo hành phát sinh từ nghiệp vụ hiện có.
- Sidebar preview ẩn Hợp đồng đội xe, Kiểm kê kho, Phiếu điều chỉnh giảm, Sổ quỹ tiền mặt và Đơn mua hàng khi chưa có bản ghi. Điều chuyển kho liên chi nhánh xuất hiện khi có ít nhất hai chi nhánh hoạt động.
- Hồ sơ khách và xe có lịch sử lệnh kèm hóa đơn, số còn nợ và mã bảo hành. Thợ có thể chuyển bước trên thẻ việc được phân công. Báo cáo tài chính có xuất CSV dùng với Excel và xuất PDF tổng hợp có ngày xuất.
