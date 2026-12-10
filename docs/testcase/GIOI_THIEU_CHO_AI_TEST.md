# Giới thiệu phần mềm "Gara Ô tô Đức Phát" — dành cho AI tester

> Đọc hết trang này trước khi test. Đây là môi trường DEMO, dữ liệu giả, được phép thêm/sửa/xoá.

## 1. Phần mềm này là gì

Phần mềm quản lý xưởng sửa chữa ô tô (gara) bằng tiếng Việt, chạy trên trình duyệt.
Một chiếc xe đi qua gara theo luồng:

**Tiếp nhận xe → Báo giá → Khách duyệt → Thợ sửa → (Phát sinh thêm) → Lập hoá đơn & thu tiền → Bàn giao xe**

Trạng thái lệnh sửa chữa (hiện ở cột 'Trạng thái' của danh sách 'Lệnh sửa chữa'):
`Tiếp nhận` → `Đang chẩn đoán` → `Đã báo giá` → `Khách đã duyệt` → `Đang sửa` → `Kiểm tra chất lượng` → `Hoàn thành` → `Đã bàn giao`

Quy tắc kho quan trọng: **duyệt báo giá = giữ hàng** (cột 'Đang giữ cho xe' tăng, 'Tồn kho' chưa đổi);
**bàn giao xe = trừ tồn kho thật**.

## 2. Cách vào

- Địa chỉ: **https://9a02-118-69-64-123.ngrok-free.app/admin**
  (link tạm, đổi khi dev mở lại tunnel — nếu không vào được, báo dev xin link mới)
- Lần đầu mở sẽ gặp trang cảnh báo của ngrok **"You are about to visit…"** → bấm nút **Visit Site**.
- Khi Robot hướng dẫn **'Cờ Lê'** hiện lên → bấm **Bỏ qua**.
- Đổi tài khoản: bấm avatar góc phải trên → Đăng xuất → đăng nhập tài khoản khác.

## 3. Tài khoản test (mật khẩu chung cho tất cả: `password`)

| Vai trò | Email | Tên hiển thị | Dùng để test |
|---|---|---|---|
| **Quản trị** (chủ gara / giám đốc xưởng) | `admin@gara.vn` | Nguyễn Văn Đức - Giám đốc xưởng | Toàn quyền, thấy giá vốn & lãi gộp |
| **Cố vấn dịch vụ** (SA, lễ tân kỹ thuật) | `sa1@gara.vn` | Lê Hoàng - Cố vấn xe Nhật/Hàn | Tiếp nhận, báo giá, thu tiền |
| Cố vấn dịch vụ | `sa2@gara.vn` | Trần Minh - Cố vấn xe Đức & Bảo hiểm | Như sa1 (dùng khi cần 2 cố vấn) |
| **Kỹ thuật viên** (thợ) | `tech1@gara.vn` | Trần Văn Toàn - Thợ máy gầm chính | Xem việc được giao, kéo xe trong xưởng |
| Kỹ thuật viên | `tech2@gara.vn` | Phạm Văn Nam - Thợ điện lạnh | Như tech1 |
| Kỹ thuật viên | `tech3@gara.vn` | Lê Văn Hùng - Thợ đồng sơn | Như tech1 |
| Kỹ thuật viên | `tech4@gara.vn` | Đỗ Tuấn - Kỹ thuật viên phụ | Như tech1 |

## 4. Mỗi vai trò thấy gì và làm được gì

### Quản trị — `admin@gara.vn`
- Thấy **toàn bộ menu**, gồm cả nhóm **Quản trị**: 'Nhân viên', 'Chi nhánh', 'Nhật ký thao tác', 'KPI cố vấn', 'Lương khoán & năng suất'; và 'Aging AR & P&L', 'Báo cáo VAT', 'Chuyển kho CN'.
- Thấy **giá vốn** và **lãi gộp** (VD thông báo 'Đã bàn giao xe' có dòng 'Lãi gộp: ...').
- **Không bị giới hạn giảm giá.**
- Là người **duy nhất mở được ca quỹ** ('Thu ngân' → 'Sổ quỹ tiền mặt' → 'Mở ca quỹ').
- Xoá được mọi lệnh sửa chữa.

### Cố vấn dịch vụ — `sa1@gara.vn`, `sa2@gara.vn`
- Menu: 'Bảng điều khiển', nhóm **Tiếp nhận** (Tiếp nhận nhanh, Bảng điều phối xe, Lệnh sửa chữa, Xe, Khách hàng, Lịch hẹn, Chăm sóc khách, Tin nhắn khách, Đánh giá KH, Báo cáo NPS, Thẻ bảo hành, Hợp đồng fleet), **Kho & dịch vụ**, **Mua hàng**, **Thu ngân** (Hóa đơn & công nợ, Sổ quỹ tiền mặt, Tiền chuyển khoản, Credit note), **Xưởng** (Việc của tôi, Chấm công).
- **KHÔNG thấy**: 'Nhân viên', 'Chi nhánh', 'Nhật ký thao tác', 'KPI cố vấn', 'Lương khoán & năng suất', 'Aging AR & P&L', 'Báo cáo VAT', 'Chuyển kho CN'.
- Thấy **giá bán**, KHÔNG thấy giá vốn / lãi gộp.
- **Giảm giá tối đa 10%** (giảm giá dòng, giảm giá toàn đơn, hạ đơn giá so với bảng giá). Vượt → báo lỗi '... Cần chủ gara duyệt.'
- Chỉ xoá được lệnh **chưa duyệt và chưa có hoá đơn**.
- **Không mở được ca quỹ** (không có nút 'Mở ca quỹ'); thu tiền mặt khi chưa có ca mở → lỗi 'Chưa mở ca quỹ tiền mặt...'.

### Kỹ thuật viên — `tech1..4@gara.vn`
- Menu chỉ có: 'Bảng điều khiển', 'Bảng điều phối xe', 'Lệnh sửa chữa', 'Xe', 'Đánh giá KH', 'Việc của tôi', 'Chấm công'.
- **Không thấy bất kỳ số tiền nào** (đơn giá, thành tiền, tổng tiền, doanh thu).
- Chỉ **xem** lệnh sửa chữa, **không sửa** được. Gõ thẳng địa chỉ trang sửa (`/admin/work-orders/{id}/edit`), 'Tiếp nhận nhanh', 'Khách hàng', 'Phụ tùng', 'Hóa đơn & công nợ', 'Nhân viên'... → trang **403 FORBIDDEN**.
- 'Việc của tôi' chỉ hiện lệnh có hạng mục giao cho chính thợ đó.
- Trên 'Bảng điều phối xe' chỉ kéo xe giữa 3 cột **'Đang sửa chữa'**, **'Chờ phụ tùng / Cần mua ngoài'**, **'KCS & Chờ giao xe'**. Kéo về 'Chờ chẩn đoán' / 'Chờ khách duyệt' → lỗi 'Kỹ thuật viên chỉ chuyển xe giữa Đang sửa, Chờ phụ tùng và KCS...'.

## 5. Dữ liệu demo có sẵn (dùng để thử)

| Biển số | Xe | Tình trạng lúc dữ liệu mới nạp |
|---|---|---|
| 51H-899.11 | Kia Seltos | Xe cũ, đã bàn giao, đến hạn bảo dưỡng — thử tra xe cũ |
| 51F-246.81, 51H-102.37, 51D-556.12 ... | nhiều xe | Xe cũ, không có lệnh mở — tiếp nhận mới được |
| 30E-678.90 | Mercedes C200 | Đang có lệnh 'Đã báo giá' — tiếp nhận lại sẽ bị chặn |
| 51H-345.67 | Hyundai SantaFe | Lệnh 'Đang sửa', duyệt khi kho thiếu hàng |
| 51K-555.22 | Mazda 3 | Lệnh 'Đang sửa' |
| 51G-823.45, 60A-912.34 | Vios, Ranger | Lệnh 'Hoàn thành', chờ bàn giao |

- Gói dịch vụ: 'Bảo dưỡng 5.000 km Vios/Yaris', 'Bảo dưỡng 20.000 km Ranger/Everest', 'Thay má phanh trước Vios'.
- Phụ tùng hết hàng (khả dụng 0) để thử thiếu kho: 'Củ đề SantaFe 2.2 CRDi', 'Két nước làm mát Mercedes C200 (OEM)'.
- Xe MỚI: tự đặt biển số chưa có trong hệ thống, VD `51K-999.88`.

## 6. Bộ test case

Bộ test case chi tiết từng bước: **PCL luồng chính, 38 case** (file `PCL_LuongChinh_20261119` — dev gửi kèm).
Chạy **theo đúng thứ tự** vì case sau dùng lệnh sửa chữa của case trước.

Các case đánh dấu **CẦN XÁC NHẬN** là chỗ chưa chốt nghiệp vụ: ghi lại hệ thống đang làm gì, không tự kết luận PASS/FAIL:
- 6.1 Xe ở KCS không hiện nút 'Tạo Hóa đơn & Thanh toán'.
- 6.6 Một lệnh tạo được 2 hoá đơn.
- 7.3 Bàn giao được xe khi chưa lập hoá đơn.

## 7. Cách báo kết quả

Với mỗi case: **mã case → PASS / FAIL / CẦN XÁC NHẬN → điều thực tế thấy** (chép nguyên văn thông báo trên màn hình, kèm ảnh chụp nếu FAIL).
