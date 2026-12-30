# Kịch bản demo phần mềm quản lý xưởng — Gara Trung Nghĩa

Kịch bản kể theo **hành trình một chiếc xe** qua gara, khoảng **15 phút** + hỏi đáp:

| Đoạn | Nội dung | Thời lượng | Xe dùng |
|---|---|---|---|
| 1 | Sáng mở máy: bảng điều khiển, khách đặt lịch trên web, tiếp nhận xe | 4 phút | khách mới 29H-888.88 (tạo trong lúc demo), tra lịch sử 51H-899.11 |
| 2 | Báo giá minh bạch, khách duyệt trên điện thoại | 4 phút | 30E-678.90 (Mercedes, "Đã báo giá") |
| 3 | Xưởng chạy theo thời gian thực | 3 phút | 51K-555.22 (Mazda 3, "Đang sửa") |
| 4 | Giao xe: tiền, bảo hành, kho, lãi lỗ | 4 phút | 51G-823.45 (Vios, "Hoàn thành", đã thu đủ) |

Đã **chạy tập thật** ngày 17/12/2026 trên bản demo local (4 người chạy tập song song, mỗi người một đoạn). Mọi bước dưới đây đã bấm thử; chỗ vấp và lỗi phát hiện được nằm ở Phụ lục.

> **Mã lệnh / hoá đơn (RO-…, INV-…) chứa ngày nạp dữ liệu nên sẽ khác ở buổi demo thật.** Luôn tìm theo **biển số** trong bảng trên; mã trong kịch bản chỉ là mã của buổi chạy tập.

## Chuẩn bị chung (làm trước buổi demo 30 phút)

1. **Nạp lại dữ liệu sạch:** `php artisan db:seed --force` (xoá và dựng lại toàn bộ dữ liệu demo, kể cả những gì buổi tập đã bấm). Nạp **đúng ngày demo** để doanh thu "hôm nay" và giờ hẹn khớp.
2. **Chạy 2 server:** web (`php artisan serve`) và realtime (`php artisan reverb:start --port=8081`). Trong Claude Code đã có sẵn cấu hình `gara-web` và `gara-reverb`.
3. **Máy trình chiếu** khổ 1440×900, đăng nhập Chủ gara `admin@gara.vn` (mật khẩu là `GARAGE_DEMO_PASSWORD` trong `.env`; chạy ở localhost mà không đặt thì là `password`). Kiểm tra realtime: Console gõ `window.Echo.connector.pusher.connection.state` → `connected`.
4. **Điện thoại 1 (vai khách):** trình duyệt **ẩn danh / chưa đăng nhập**. Lấy sẵn link báo giá của xe 30E-678.90 (đoạn 2, bước lấy link) và mở sẵn.
5. **Điện thoại 2 (vai thợ):** đăng nhập `tech4@gara.vn`, mở **Xưởng → Việc của tôi**. Cho tech4 bấm Bắt đầu rồi Dừng chấm công một lần để trang Chấm công có số liệu.
6. **Website** mở ở chế độ trình chiếu: `/?theme=bento&trinh-chieu=1` (hoặc mẫu đã chọn) và `/dat-lich?trinh-chieu=1`.
7. Mở menu **Lịch hẹn**: sau khi nạp lại có sẵn 5 lịch hôm nay / ngày mai (1 đã check-in, 3 đã hẹn, 1 đã huỷ). Lịch "Khách demo" đặt ở đoạn 1 sẽ là dòng mới nhất, có nhãn nguồn "Website".

## Tuyệt đối tránh trong buổi demo (rủi ro đã thấy khi chạy tập)

> Ba rủi ro cũ đã được sửa ngày 17/12/2026: PDF phiếu bảo hành và báo cáo nay hiện đúng tiếng Việt; tra bảo hành gõ biển số kiểu gì cũng ra (`51g82345`, `51G-823.45`, số điện thoại, tên khách); lệnh đã có hoá đơn không còn nút "Tạo Hóa đơn & Thanh toán" và phần mềm từ chối lập hoá đơn thứ hai.


- **Không mở link báo giá trong trình duyệt đang đăng nhập admin**: nhật ký sẽ ghi người duyệt là Giám đốc xưởng thay vì khách.
- **Không chuyển xe đang sửa về "Chờ chẩn đoán / Chờ khách duyệt"** trên Bảng điều phối: thao tác này huỷ lượt duyệt và trả hàng về kho, không hỏi lại.
- **Xe khách đặt lịch trên web phải tiếp nhận qua Lịch hẹn → "Xe đã tới"**, không qua Tiếp nhận nhanh (Tiếp nhận nhanh chưa nhận ra lịch hẹn).
- **Demo buổi chiều:** xe 51K-555.22 hẹn giao 15:30 nên sau giờ đó sẽ hiện đỏ "Trễ hẹn" — nói trước hoặc xem đó là ví dụ cảnh báo trễ.

---

## 1. Sáng mở máy ở gara (4 phút)
**Mục tiêu:** Khách thấy mỗi sáng chỉ cần mở một màn hình là biết tiền vào, xe trong xưởng, việc trễ, hàng sắp hết, và một lịch khách đặt trên website đi thẳng vào xưởng thành lệnh sửa chữa mà không phải gõ lại.

**Chuẩn bị:**
- Tài khoản Chủ gara `admin@gara.vn` (đã đăng nhập sẵn, màn hình chào "Chào buổi …, Đức").
- Mở sẵn 2 tab:
  - Tab A: `http://localhost:8002/admin` (Bảng điều khiển).
  - Tab B: `http://localhost:8002/dat-lich?trinh-chieu=1` (trang đặt lịch công khai, chế độ trình chiếu).
- Bản ghi dùng: khách giả "Khách demo", SĐT 0909000111, biển số 29H-888.88, đặt lịch NGÀY MAI 09:00, dịch vụ Bảo dưỡng định kỳ. Sau khi tiếp nhận sẽ sinh ra 1 lệnh mới (lần chạy tập ra mã RO-20261217-0003, lần thật có thể khác số đuôi).
- Biển số để tra lịch sử xe cũ: **51H-899.11** (Kia Seltos, Lê Văn Tuấn, có cảnh báo "đến hạn bảo dưỡng"). Biển 51K-123.45 KHÔNG có trong dữ liệu mẫu (gõ vào chỉ ra "Xe mới"), đừng dùng.
- Sau khi nạp lại dữ liệu, `admin/appointments` đã có 5 lịch mẫu hôm nay / ngày mai. Lịch của "Khách demo" là dòng mới nhất, nhận ra nhờ nhãn "Website". (Lúc chạy tập DB là bản nạp từ sáng nên danh sách trống.)
- Không đọc thuộc số tiền trong kịch bản: các con số trên bảng điều khiển thay đổi theo các đoạn demo khác (bàn giao xe, thu tiền).

**Các bước:**
1. Tab A, `/admin` → khách thấy dòng chào "Chào buổi trưa, Đức", ngày hôm nay và một câu tóm tắt "2 xe đang sửa tại xưởng · 1 lệnh trễ hẹn cần xử lý".
   > Câu nói gợi ý: "Sáng anh mở máy là phần mềm tóm tắt giúp anh luôn: hôm nay trong xưởng bao nhiêu xe, có lệnh nào trễ hẹn không, chưa cần bấm vào đâu."
2. Chỉ hàng thẻ đầu tiên: **Doanh thu hôm nay** / **Doanh thu tháng này** (ghi "Đã thu trên hóa đơn") và **Công nợ khách chưa trả**.
   > Câu nói gợi ý: "Đây là tiền đã thu thật trên hóa đơn chứ không phải báo giá, còn ô này là khách còn nợ bao nhiêu, nên cuối ngày anh không phải ngồi cộng sổ."
3. Chỉ thẻ **Lệnh trễ hẹn** và **Phụ tùng sắp hết**, rồi kéo xuống hai bảng tương ứng: "RO trễ giờ hẹn trả xe" (đang có RO-20261216-0003, xe 51H-345.67, hẹn trả 16/12 17:00) và "Cảnh báo phụ tùng chạm ngưỡng tồn kho" (Lọc gió điều hòa Mazda CX-5, tồn 2 / tối thiểu 5).
   > Câu nói gợi ý: "Xe nào quá giờ hẹn trả, món hàng nào xuống dưới mức tối thiểu là nổi lên đây, anh gọi cố vấn hay đặt hàng trước khi khách phàn nàn."
4. Kéo lên khu **"Lãi gộp & dấu hiệu thất thoát (tháng này)"** → chỉ ô **Lãi gộp đã bàn giao** (có % biên lãi, số xe) và 3 ô **Bán dưới bảng giá / Sửa giá / xóa chứng từ / Chỉnh tồn kho tay** (hiện đều là 0).
   > Câu nói gợi ý: "Đây là chỗ chủ gara hay cần nhất: tháng này lãi gộp bao nhiêu, và có ai bán dưới giá, sửa giá, xóa chứng từ hay chỉnh tay số tồn kho không. Bấm vào ba ô này là mở Nhật ký thao tác."
   (Đã kiểm: 3 ô này là liên kết sang "Nhật ký thao tác". Các thẻ hàng trên KHÔNG bấm được, đừng bấm.)
5. Chỉ 3 nút góc phải trên cùng: **Tiếp nhận nhanh**, **Tạo lệnh sửa chữa**, **Thu tiền** (chỉ nói, chưa bấm).
   > Câu nói gợi ý: "Ba việc làm nhiều nhất trong ngày để sẵn ở đây, một chạm là vào."
6. Chuyển sang Tab B (trang đặt lịch công khai) → đóng vai khách đặt lịch: Họ tên `Khách demo`, Số điện thoại `0909000111`, Biển số xe `29H-888.88`, Thời gian mong muốn: gõ ngày mai dạng `dd/mm/yyyy` rồi chọn `09:00`, Dịch vụ: bấm ô **Bảo dưỡng định kỳ** → bấm **Gửi yêu cầu đặt lịch →**. Khách thấy khung xanh "Đã gửi yêu cầu đặt lịch" và **Mã lịch hẹn của bạn** dạng `LH-YYYYMMDD-0001`.
   > Câu nói gợi ý: "Khách của anh đặt lịch trên website chừng nửa phút, có mã lịch hẹn ngay để khi gọi hay đến gara chỉ cần đọc mã."
7. Quay lại Tab A → menu trái **Tiếp nhận → Lịch hẹn** → khách thấy dòng mới: mã LH-…-0001, dòng nhỏ **"Website"** dưới mã, giờ hẹn ngày mai 09:00, Khách "Khách demo", Trạng thái **Đã hẹn**, cột RO "—".
   > Câu nói gợi ý: "Lịch khách tự đặt nằm ngay trong danh sách lịch hẹn, có ghi rõ nguồn Website, lễ tân chỉ việc gọi lại chốt giờ."
8. Bấm vào dòng lịch đó → trang "Xem LH-…" có các nút **Xe đã tới / Hủy lịch / Không đến / Sửa**. Phần "Yêu cầu" ghi "Website · Bảo dưỡng định kỳ", "Lệnh RO: Chưa tiếp nhận".
   > Câu nói gợi ý: "Khách không đến thì bấm Không đến, khách hủy thì ghi lý do, sau này anh xem được tỉ lệ khách hẹn mà bỏ."
9. Giả sử khách tới: bấm **Xe đã tới** → hộp thoại hỏi **ODO tiếp nhận** → gõ `25000` → bấm **Gửi**. Phần mềm tự tạo lệnh và nhảy sang trang **Sửa RO-…** (tab "Thông tin tiếp nhận"): Xe "29H88888 — Khách demo", Cố vấn dịch vụ là người đang đăng nhập, ODO 25000, Giờ hẹn giao xe tự lấy theo giờ hẹn (ngày mai 10:00).
   > Câu nói gợi ý: "Từ lịch hẹn bấm một nút là thành lệnh sửa chữa, tên, số điện thoại, biển số khách đã gõ trên web được mang sang luôn, lễ tân không phải nhập lại."
10. (Tùy thời gian) Quay lại **Lịch hẹn** → dòng lịch giờ có Trạng thái "Đã check-in" và cột RO hiện mã lệnh vừa tạo. Trên Bảng điều khiển, ô **Tiếp nhận hôm nay** tăng thêm 1 và xe 29H88888 xuất hiện đầu bảng "Tiến độ xe đang sửa chữa tại xưởng" với trạng thái "Tiếp nhận".
11. Màn **Tiếp nhận nhanh** (menu trái hoặc nút đỏ trên Bảng điều khiển) → ô **Biển số** gõ `51H89911` rồi bấm Tab (hoặc bấm ra ngoài ô) → ngay dưới ô hiện: "Kia Seltos 2021 · Lê Văn Tuấn · 0908889911", "Lần trước: 08/07/2026 (RO-20260708-0001), ODO 36.500 km" và dòng đỏ "⚠ Xe đến hạn bảo dưỡng — gợi ý gói bảo dưỡng"; ô ODO hiện "Lần trước: 36.500 km".
   > Câu nói gợi ý: "Xe quen quay lại, lễ tân chỉ gõ biển số là thấy chủ xe, lần sửa trước, ODO lần trước, có đến hạn bảo dưỡng không, để tư vấn luôn tại chỗ."
   Lướt nhanh phần còn lại của form (Nhiên liệu, Đồ trên xe, Vùng thân vỏ hư hại, Ảnh hiện trạng, Gói dịch vụ dựng sẵn, Cầu nâng, Hẹn giao xe, Khách ký nhận xe) rồi **KHÔNG bấm "Tiếp nhận xe"**: bấm sang menu khác để bỏ (form không lưu gì).
   > Câu nói gợi ý: "Lúc nhận xe chụp ảnh hiện trạng, tick đồ trên xe, khách ký bằng ngón tay ngay trên điện thoại, sau này có tranh cãi trầy xước thì có bằng chứng."

**Nếu vấp:**
- Đi nhầm đường: nếu tiếp nhận xe 29H-888.88 bằng **Tiếp nhận nhanh** thay vì nút **Xe đã tới**, phần mềm KHÔNG nhận ra lịch hẹn: báo "Xe mới", bắt nhập lại SĐT, và lịch hẹn vẫn treo "Đã hẹn" không gắn RO. Luôn đi từ **Lịch hẹn → Xe đã tới**.
- Ô ngày trên trang đặt lịch là ô gõ tay `dd/mm/yyyy` (trong buổi tập bấm vào không bung lịch chọn ngày). Gõ đủ 10 ký tự, ví dụ `18/12/2026`, rồi mới chọn giờ.
- Sau khi bấm Gửi trên trang đặt lịch, màn hình có thể còn đứng ở giữa trang; cuộn lên đầu để thấy khung "Đã gửi yêu cầu đặt lịch" và mã lịch hẹn.
- Sau khi đặt lịch, chuông thông báo trong admin KHÔNG báo gì ("Không có thông báo"). Không hứa "lịch mới sẽ hiện thông báo". Chủ động mở menu Lịch hẹn.
- Hộp thoại "Xe đã tới" mở có hiệu ứng mờ dần; chờ 1 giây rồi mới bấm vào ô ODO.
- Tra biển số ở Tiếp nhận nhanh chỉ chạy khi rời khỏi ô (Tab/bấm ra ngoài), không chạy khi đang gõ. Nếu chưa thấy lịch sử, bấm ra ngoài ô.
- Dữ liệu xe 51G-823.45 (Vios Grab) thay đổi theo các đoạn demo khác (lúc tập lần 1 hiện cảnh báo "đang có lệnh chưa bàn giao" và 2 hạng mục khách từng từ chối, lần 2 đã mất). Muốn chắc ăn thì dùng 51H-899.11.
- Nếu bị đẩy ra màn đăng nhập: đăng nhập lại admin@gara.vn (mật khẩu là `GARAGE_DEMO_PASSWORD` trong `.env`).

**Câu hỏi khó có thể gặp:**
- "Khách đặt trên web thì gara biết bằng cách nào?" → Lịch hiện ngay trong menu Lịch hẹn, có ghi nguồn "Website". Mã nguồn có sẵn chỗ gửi báo qua Telegram khi có lịch mới, nhưng bản demo chưa cấu hình nên không biểu diễn được. Chuông thông báo trong admin không báo lịch mới.
- "Khách đặt trùng giờ hay đặt Chủ nhật thì sao?" → Chưa kiểm chứng trong buổi tập. Trang ghi rõ "Giờ hẹn chỉ chính thức sau khi gara xác nhận qua điện thoại".
- "Khách đặt lịch có tự tạo hồ sơ khách/xe không?" → Lúc đặt thì chưa: lịch lưu tên, SĐT, biển số dạng khách vãng lai. Hồ sơ khách + xe được tạo khi bấm "Xe đã tới" (lúc tập, xe tạo ra có Hãng/Dòng xe "Chưa rõ", cần bổ sung trên lệnh).
- "Tôi xem trên điện thoại được không?" → Được: Bảng điều khiển, Lịch hẹn và Tiếp nhận nhanh đã mở thử ở khổ 390px, các thẻ xếp dọc, form tiếp nhận nhập được. Chưa thử trên máy thật.
- "Con số lãi gộp tính thế nào, sao khác doanh thu tháng?" → Doanh thu tháng là tiền đã thu trên hóa đơn; lãi gộp tính trên các xe đã bàn giao, trên doanh thu trước VAT (màn hình ghi rõ "trước VAT"), nên hai số không bằng nhau.
- "Bấm vào ô Lệnh trễ hẹn để xem chi tiết được không?" → Thẻ không bấm được; chi tiết nằm ở bảng "RO trễ giờ hẹn trả xe" ngay phía dưới cùng trang.
- "Có xem lịch hẹn hôm nay ngay trên bảng điều khiển không?" → Chưa có ô lịch hẹn trên Bảng điều khiển; phải vào menu Lịch hẹn (có bộ lọc "Hôm nay").

---

## 2. Báo giá minh bạch — khách duyệt trên điện thoại (4 phút)

**Mục tiêu:** Chủ gara thấy báo giá được lập rõ từng khoản (phụ tùng riêng, tiền công riêng, VAT, tổng), khách mở link trên điện thoại và tự bấm "Đồng ý sửa chữa", gara thấy ngay trạng thái đổi mà không cần gọi điện chờ khách trả lời.

**Chuẩn bị:**
- Tài khoản Chủ gara (admin@gara.vn) đã đăng nhập ở tab admin, khổ 1440x900.
- Bản ghi: lệnh **RO-20261216-0002**, xe **30E-678.90** (Mercedes-Benz C200 2018, Chị Thu Hương), trạng thái **"Đã báo giá"**, cố vấn Trần Minh.
- **Mở link báo giá trên một điện thoại thật hoặc cửa sổ ẩn danh (chưa đăng nhập)**, KHÔNG mở trong cùng trình duyệt đang đăng nhập admin (xem mục "Nếu vấp").
- Lấy sẵn link báo giá trước buổi demo (bước 4) và dán sẵn vào điện thoại / gửi qua Zalo cho chính mình, để lúc trình bày chỉ việc bấm.
- Sau khi nạp lại dữ liệu, tổng của lệnh là 11.091.600 đ (5 hạng mục tính tiền + 1 hạng mục khách từ chối). Bản chạy tập đã thêm "Vệ sinh nội soi dàn lạnh" 450.000 đ nên tổng thành 11.577.600 đ.

**Các bước:**

1. Menu trái **Lệnh sửa chữa** → dòng **RO-20261216-0002 / 30E-678.90** (badge vàng "Đã báo giá") → bấm nút **⋮** cuối dòng → **Xem**. (2 lần bấm, khoảng 2 giây.) Khách thấy trang "Xem RO-20261216-0002", trên đầu có các nút In Phiếu Giao Việc / In Báo giá / Duyệt báo giá / Sửa.
   > Câu nói gợi ý: "Mỗi xe vào xưởng là một lệnh sửa chữa. Mọi thứ về chiếc xe này, từ lúc tiếp nhận đến lúc báo giá, đều nằm trong một chỗ."

2. Bấm tab **Báo giá & Hạng mục sửa chữa** → bấm **Thu gọn tất cả** (2 lần bấm). Khách thấy danh sách 6 dòng gọn: "Kiểm tra tiếng kêu khoang động cơ — 300.000 đ", "Nhớt Motul 300V 5W-40 — 1.920.000 đ", 4 dòng có nhãn tím **[Phát sinh đợt 1]** (két nước 5.800.000 đ, van hằng nhiệt 1.650.000 đ, công thay 600.000 đ), dòng **Đai cam tổng** bị gạch, ghi "KHÁCH TỪ CHỐI · 0 đ". Cuộn xuống: **Giảm giá toàn đơn**, **VAT 8 %**, **Tổng tạm tính 10.270.000**, **Tổng thanh toán 11.091.600**.
   Mở một dòng (bấm vào tên dòng) để chỉ: **Loại hạng mục** (Phụ tùng / Dịch vụ), **Nguồn hàng / công** (Kho / Mua ngoài), đơn giá bán, giá vốn, thợ phụ trách, công tắc **Khách đồng ý làm**.
   > Câu nói gợi ý: "Thợ tháo ra thấy hư thêm thì ghi vào đợt phát sinh, kèm hiện tượng thợ phát hiện. Hạng mục khách không làm thì tắt đi, dòng đó không tính tiền nhưng vẫn được lưu lại làm khuyến cáo lần sau."

3. (Tuỳ thời gian, khoảng 40 giây) Bấm **Sửa** → tab **Báo giá & Hạng mục sửa chữa** → kéo xuống bấm **Thêm hạng mục** → bấm vào dòng mới "Hạng mục mới — 0 đ" để mở ra → **Loại hạng mục** chọn "Dịch vụ" → **Hạng mục** gõ "nội soi" chọn "Vệ sinh nội soi dàn lạnh" → chờ khoảng 1 giây, **Đơn giá bán** tự điền 450.000 → bấm **Lưu**. Thấy thông báo "Đã lưu thành công". (Khoảng 7–8 lần bấm.)
   > Câu nói gợi ý: "Giá dịch vụ và phụ tùng lấy từ danh mục có sẵn, cố vấn không phải nhớ giá. Chọn xong là ra đơn giá."
   Lưu ý: ô Tổng tạm tính / Tổng thanh toán trên form KHÔNG tự cập nhật sau khi lưu, phải tải lại trang (F5) mới thấy tổng mới. Nếu không muốn bị hỏi thì bỏ qua bước này hoặc bấm F5 rồi mới chỉ vào tổng.

4. Bấm **In Báo giá** (nút xanh trên đầu trang Xem/Sửa, hoặc **⋮ → In Báo giá** ở danh sách). Mở tab mới, PDF hiện sau khoảng 2–3 giây. Khách thấy báo giá in có logo, thông tin xe và khách, **PHẦN 1: BÁO GIÁ BAN ĐẦU** và **PHẦN 2: BÁO GIÁ PHÁT SINH ĐỢT 1** (có thời gian phát sinh và hiện tượng thợ phát hiện), mỗi phần tách bảng **Tiền công dịch vụ** và **Phụ tùng, dầu nhớt thay thế** (có mã OEM/SKU). Cuối có Tổng tiền công, Tổng tiền phụ tùng, Giảm giá chung, Thuế VAT (8%), Tổng thanh toán, số tiền bằng chữ, chỗ ký "Cố vấn dịch vụ" và "Khách hàng xác nhận duyệt báo giá".
   > Câu nói gợi ý: "Khách muốn giấy thì in ra ký. Tiền công và phụ tùng tách riêng, có cả VAT và số tiền bằng chữ, khách đọc là hiểu."

5. Quay lại tab admin → **Lệnh sửa chữa** → **⋮** ở dòng RO-20261216-0002 → **Liên kết duyệt báo giá** (2 lần bấm). Sau khoảng 2–3 giây, góc trên phải hiện thông báo "**Link duyệt báo giá cho khách**" kèm đường link /quote/... Thông báo này đứng yên đến khi bấm tắt.
   > Câu nói gợi ý: "Cố vấn lấy link này gửi qua Zalo hoặc tin nhắn cho khách. Khách không cần cài ứng dụng, không cần tài khoản."
   Nói thật nếu được hỏi: phần mềm **chưa tự gửi** link cho khách. Cố vấn bôi đen link trong thông báo, sao chép rồi dán vào Zalo. Thông báo không có nút "Sao chép".

6. Cầm điện thoại (hoặc chuyển sang cửa sổ ẩn danh khổ điện thoại), mở link. Khách thấy trang **"BÁO GIÁ SỬA CHỮA — Xin chào Chị Thu Hương,"**, mã lệnh, biển số 30E-678.90, xe "Mercedes-Benz C200 2018", "Trạng thái · Đã báo giá". Bên dưới là hai nhóm **PHỤ TÙNG** (tổng nhóm) và **TIỀN CÔNG & DỊCH VỤ** (tổng nhóm), mỗi dòng có "SL × đơn giá" và thành tiền. Khối đen **TỔNG THANH TOÁN — Đã gồm VAT 8%**, "Lập lúc…", "Hẹn trả xe 17:00 · 17/12/2026". Thanh dưới đáy luôn hiện tổng tiền và nút đỏ **Đồng ý sửa chữa →**. Hạng mục khách đã từ chối (đai cam) không hiện ở trang này.
   > Câu nói gợi ý: "Đây là đúng màn hình khách nhìn thấy. Chữ to, chia phụ tùng với tiền công, tổng tiền luôn nằm dưới đáy, khách đọc trên điện thoại là đủ."

7. Kéo xuống cuối, chỉ ô **"Chưa đồng ý? Từ chối hoặc yêu cầu chỉnh sửa"** → bấm dấu **+** để mở: có ô **Lý do (không bắt buộc)** và nút **Từ chối báo giá**. KHÔNG bấm Từ chối.
   > Câu nói gợi ý: "Khách chưa đồng ý thì ghi lý do ngay tại đây, gara biết khách vướng chỗ nào để gọi lại tư vấn."

8. Bấm **Đồng ý sửa chữa** (1 lần chạm, không có hộp hỏi lại, khoảng 1–2 giây). Trang tải lại: dòng xanh "**Đã duyệt báo giá RO-20261216-0002. Gara sẽ tiến hành sửa chữa.**", trạng thái thành "**Khách đã duyệt**", các nút Đồng ý / Từ chối biến mất.
   > Câu nói gợi ý: "Khách duyệt xong là xong, có ghi lại thời điểm và việc duyệt qua link. Sau này có tranh cãi thì gara có căn cứ."

9. Quay lại tab admin → **Lệnh sửa chữa** (bấm lại menu hoặc F5). Badge của RO-20261216-0002 đổi từ vàng "Đã báo giá" sang **"Khách đã duyệt"**. Mở **⋮** thấy các thao tác mới: **Tạo Hóa đơn & Thanh toán**, **Hủy duyệt**, **Hoàn thành & Bàn giao**. Có thể mở **Nhật ký thao tác** (menu Quản trị): dòng mới nhất "Đổi trạng thái lệnh — Đã báo giá → Khách đã duyệt — RO-20261216-0002".
   > Câu nói gợi ý: "Gara không phải gọi hỏi khách đã đồng ý chưa. Danh sách lệnh và bảng điều phối xe đổi trạng thái, kho cũng tự giữ phụ tùng cho lệnh này."
   Không nói có "thông báo/chuông báo cho cố vấn khi khách duyệt": phần này CHƯA CÓ (đã kiểm tra, chuông không có tin mới).

10. **⋮ → Link theo dõi RO** (2 lần bấm, thông báo "Link theo dõi cho khách" hiện sau khoảng 3–5 giây) → mở link trên điện thoại. Khách thấy **"THEO DÕI LỆNH RO-20261216-0002"**, biển số, tên xe, khối đen "**XE CỦA QUÝ KHÁCH ĐANG Ở BƯỚC — Khách đã duyệt — Bước 4 / 8**", "Hẹn trả xe 17:00 · 17/12/2026", dòng **TIẾN ĐỘ** 8 bước (Tiếp nhận, Chẩn đoán, Báo giá: Đã xong; Đã duyệt: Đang thực hiện; Đang sửa, Kiểm tra, Hoàn thành, Bàn giao: Sắp tới) và "Tổng ước tính (tham khảo) 11.577.600 đ".
    > Câu nói gợi ý: "Khách không cần gọi hỏi xe xong chưa, mở link là thấy xe đang ở bước nào và giờ hẹn trả."

**Nếu vấp:**
- **Mở link báo giá trong cùng trình duyệt đang đăng nhập admin**: lúc khách bấm Đồng ý, Nhật ký thao tác sẽ ghi người thực hiện là "Nguyễn Văn Đức - Giám đốc xưởng" (tài khoản đang đăng nhập) chứ không phải khách. Luôn mở link trên điện thoại khác hoặc cửa sổ ẩn danh. Theo mã nguồn, khi không đăng nhập thì cột này ghi "Hệ thống".
- **Duyệt xong không quay lại được**: sau khi khách bấm Đồng ý, link báo giá không còn nút. Muốn tập lại phải bấm **⋮ → Hủy duyệt** ở admin (có hộp xác nhận) hoặc nạp lại dữ liệu. Chỉ có MỘT lần bấm Đồng ý "thật" trong buổi demo.
- **Bấm "Thêm hạng mục", dòng mới hiện ra ở dạng thu gọn** ("Hạng mục mới — 0 đ"): phải bấm vào dòng đó mới thấy ô nhập. Lần bấm đầu vào nút có thể chỉ cuộn trang, bấm lại lần nữa.
- **Tổng trên form không đổi sau khi Lưu**: nhấn F5, tổng mới hiện đúng.
- **Thông báo link hiện chậm** (2–5 giây sau khi bấm): đừng bấm lại, chờ. Nếu đổi trang trước khi thông báo hiện thì mất link, phải bấm lại.
- **Menu ⋮ ở cột cuối sát mép phải**, chữ "Liên kết duyệt báo giá" bị cắt mép; trên trang **Xem/Sửa không có** nút Liên kết duyệt báo giá và Link theo dõi RO. Lấy link phải quay ra **danh sách**.
- **Danh sách tự xếp lại** khi người khác tạo lệnh mới (realtime), dòng RO-20261216-0002 có thể nhảy xuống một dòng. Nhìn biển số 30E-678.90 trước khi bấm ⋮. Góc trên phải đôi khi hiện thông báo của xe khác (ví dụ "RO-20261217-0002 → Cầu 1").

**Câu hỏi khó có thể gặp:**
- *"Link báo giá có tự gửi Zalo/SMS cho khách không?"* → Chưa có. Cố vấn sao chép link từ thông báo rồi gửi tay qua Zalo/tin nhắn. (Bấm "Liên kết duyệt báo giá" không ghi tin nhắn nào vào nhật ký gửi.)
- *"Khách đồng ý thì cố vấn có được báo không?"* → Danh sách lệnh, bảng điều phối và Nhật ký thao tác đổi trạng thái "Khách đã duyệt". Chưa có chuông/tin nhắn báo riêng cho cố vấn.
- *"Khách muốn làm một phần, bỏ một phần trên điện thoại được không?"* → Trên link, khách chỉ được Đồng ý tất cả hoặc Từ chối kèm lý do. Duyệt từng hạng mục trên link: chưa có. Cố vấn tắt "Khách đồng ý làm" cho dòng khách bỏ ở admin, dòng đó không tính tiền và được lưu làm khuyến cáo.
- *"Khách từ chối thì sao?"* → Lệnh quay về trạng thái Chẩn đoán, lưu lý do khách ghi. (Không bấm thử trong buổi demo.)
- *"Báo giá có hạn hiệu lực không? Có ảnh hư hỏng trên link không?"* → Trang báo giá của khách không hiện hạn hiệu lực và không hiện ảnh. Chưa có.
- *"Đã duyệt rồi thợ tháo ra thấy hư thêm thì sao?"* → Sau khi duyệt, ở form Sửa có nút "Thêm hạng mục phát sinh" (đợt phát sinh mới) và nút "Chốt phát sinh đợt …" trên lệnh; bản in chia Phần 1 / Phần 2. Chưa chạy thử trong buổi tập này.
- *"Khách có thể giả link xem xe người khác không?"* → Link chứa mã ngẫu nhiên 48 ký tự, cuối trang ghi "Đường link này chỉ dành cho chủ xe." Trang in báo giá PDF trong admin phải đăng nhập mới mở được.
- *"VAT có tách riêng không?"* → Bản in PDF có dòng "Thuế VAT (8%) 821.600 đ" (trước khi thêm dòng). Trang trên điện thoại chỉ ghi "Đã gồm VAT 8%", không hiện số tiền VAT riêng.

---

## 3. Xưởng chạy theo thời gian thực (3 phút)

**Mục tiêu:** chủ gara thấy được trên một màn hình xe nào đang ở bước nào, xe nào trễ hẹn, xe nằm cầu nào, và khi ai đó đổi bước thì mọi màn đang mở tự cập nhật, không phải gọi điện hỏi xưởng.

**Chuẩn bị:**
- Tài khoản: Chủ gara admin@gara.vn trên máy trình chiếu (khổ 1440x900).
- Mở sẵn 2 cửa sổ trình duyệt cạnh nhau, cả hai ở **Tiếp nhận → Bảng điều phối xe** (`/admin/workshop-board`). Cửa sổ trái là "máy cố vấn", cửa sổ phải là "màn hình chủ gara / TV xưởng".
- Bản ghi dùng: lệnh **RO-20261217-0002**, xe **51K-555.22** (Mazda 3, khách Phan Mỹ Linh), đang ở cột **Đang sửa chữa**, **Cầu 1**, hẹn giao 15:30 cùng ngày. Hạng mục: nhớt khách mang theo (0 đ, thợ Đỗ Tuấn), công thay nhớt (thợ Đỗ Tuấn), láng 2 đĩa phanh gia công ngoài (thợ Trần Văn Toàn). Tổng 594.000 đ.
- Muốn diễn phần thợ thật (khuyến nghị): một **điện thoại thứ hai** (hoặc trình duyệt ẩn danh trên máy khác, KHÔNG dùng chung phiên với máy trình chiếu) đăng nhập **tech4@gara.vn** (Đỗ Tuấn – Kỹ thuật viên phụ, mật khẩu demo trong DatabaseSeeder). Chọn tech4 chứ không phải tech1: tech4 phụ trách "Công thay nhớt" của lệnh này nên trang Chấm công hiện được nút **Chấm hạng mục**; tech1 chỉ có hạng mục gia công ngoài, trang Chấm công của tech1 không hiện dòng hạng mục nào cho lệnh này (chỉ có nút "Bắt đầu cả lệnh"). Mở sẵn trên điện thoại: menu **Xưởng → Việc của tôi**.
- Dữ liệu mẫu đã có phiên chấm công (2 thợ đang bấm giờ). Muốn có thêm của tech4 thì cho bấm **Bắt đầu** rồi **Dừng chấm công** một lần trước giờ demo.
- Kiểm tra realtime trước khi khách vào: mở Console trình duyệt gõ `window.Echo.connector.pusher.connection.state` phải ra `connected` (Reverb cổng 8081 phải đang chạy).

**Các bước:**
1. Mở **Bảng điều phối xe** ở cửa sổ phải → khách thấy 5 cột: **Chờ chẩn đoán · Chờ khách duyệt · Đang sửa chữa · Chờ phụ tùng / Cần mua ngoài · KCS & Chờ giao xe**, mỗi cột có số xe ở góc.
   > Câu nói gợi ý: "Đây là bảng anh treo ở văn phòng hoặc TV xưởng. Nhìn một cái là biết hôm nay bao nhiêu xe, mỗi xe đang kẹt ở khâu nào."
2. Chỉ vào thẻ **51K-555.22** → thẻ có biển số to, Mazda 3, mã lệnh, tên + số điện thoại khách, cố vấn phụ trách, nhãn **Cầu 1**, nhãn **Hẹn 15:30 17/12/2026**, tổng tiền 594.000 đ và "3 hạng mục".
   > Câu nói gợi ý: "Mỗi thẻ là một xe: của ai, cố vấn nào nhận, đang nằm cầu nào, hẹn trả mấy giờ và đang bao nhiêu tiền."
3. Chỉ sang thẻ **51H-345.67** (cột Chờ phụ tùng) và **60A-912.34** (cột KCS) → viền đỏ, nhãn đỏ **Trễ hẹn · 17:00 16/12/2026**, nhãn vàng **Chờ đồ**, nhãn **Bảo hiểm**.
   > Câu nói gợi ý: "Xe quá giờ hẹn tự đổi sang đỏ, xe đang chờ phụ tùng có nhãn vàng. Anh không cần hỏi ai, xe nào sắp bị khách gọi là thấy ngay."
4. Bấm biểu tượng **con mắt** trên thẻ 51K-555.22 → khung bên phải mở ra: khách phản ánh, chẩn đoán, từng hạng mục kèm **tên thợ phụ trách** (Đỗ Tuấn, Trần Văn Toàn), tổng tiền, nút **Mở lệnh sửa chữa** và **In Phiếu Giao Việc**. Bấm **Đóng**.
   > Câu nói gợi ý: "Muốn biết ai đang làm hạng mục nào thì bấm vào xe. Việc giao cho thợ nào là gán theo từng hạng mục trong lệnh sửa chữa."
5. Chỉ **sơ đồ cầu nâng** phía trên: cầu nào có xe, còn bao lâu tới giờ hẹn, thợ nào đang làm. Kéo một thẻ ở cột **Chờ chẩn đoán** thả vào **Cầu 5** đang trống → xe hiện ngay trên cầu. Bấm **Màn hình xưởng** để cho khách xem chế độ treo TV (bấm lại hoặc Esc để thoát).
   > Câu nói gợi ý: "Đổi cầu ngay trên thẻ, thợ nhìn bảng là biết xe mình nằm đâu."
6. Ở **cửa sổ trái**, kéo thẻ 51K-555.22 thả vào cột **KCS & Chờ giao xe** (hoặc chọn ô **Điều phối xe… → KCS & Chờ giao xe**) → góc trên hiện thông báo "RO-20261217-0002 → KCS & Chờ giao xe". Bảo khách nhìn **cửa sổ phải**: khoảng 1–2 giây sau thẻ tự nhảy sang cột KCS, không ai bấm tải lại.
   > Câu nói gợi ý: "Cố vấn ở quầy vừa chuyển xe sang kiểm tra cuối, màn hình của anh ở chỗ khác cũng đổi theo luôn. Nếu mạng chập chờn, bảng vẫn tự làm mới mỗi 30 giây."
7. (Nếu có điện thoại tech4) Đưa điện thoại cho khách xem **Việc của tôi**: thợ chỉ thấy các xe có hạng mục giao cho mình, biển số, cầu, giờ hẹn (đỏ nếu trễ), tên khách, yêu cầu của khách, danh sách hạng mục của mình, nút **Mở lệnh** và các nút đổi bước **Đang sửa / Chờ phụ tùng / Kiểm tra chất lượng**. Cho thợ bấm **Đang sửa** trên lệnh RO-20261217-0002 → hộp hỏi "Chuyển lệnh sang Đang sửa?" → xác nhận → bảng trên máy chiếu tự đưa xe về cột Đang sửa chữa.
   > Câu nói gợi ý: "Thợ không cần ra bàn cố vấn báo. Làm xong bấm trên điện thoại, văn phòng thấy ngay. Thợ không thấy tiền, và không tự duyệt báo giá được."
   - Không có điện thoại thợ: dùng lại cửa sổ trái chọn **Điều phối xe… → Đang sửa chữa** để đưa xe về, và nói bằng lời phần của thợ.
8. Mở **Xưởng → Chấm công** trên máy chiếu → bảng **Chấm công toàn xưởng · 12/2026**: từng thợ, số phiên đã xong, đang làm lệnh nào, tổng giờ trong tháng; bên dưới là **Lịch sử chấm công gần đây**. (Trang này KHÔNG tự cập nhật: nếu thợ vừa bấm Bắt đầu trên điện thoại thì phải tải lại trang.)
   > Câu nói gợi ý: "Thợ bấm bắt đầu, dừng trên điện thoại, cuối tháng anh có giờ công thực tế từng người, từng hạng mục."
9. (Tuỳ thời gian) Cầm điện thoại chủ gara mở **Bảng điều phối xe** → trên điện thoại chỉ hiện 1 cột, phía trên là thanh tên cột có số xe, chạm tên cột để đổi; mỗi thẻ có ô **Điều phối xe…** (chuyển bước, xếp cầu) to, dễ chạm.
   > Câu nói gợi ý: "Anh đi ra ngoài vẫn mở điện thoại xem xưởng như ngồi ở văn phòng."

**Nếu vấp:**
- Cửa sổ phải không tự đổi sau 3 giây: Reverb (cổng 8081) chưa chạy hoặc mất kết nối. Đừng tải lại vội, nói "bảng có cơ chế dự phòng tự làm mới mỗi 30 giây", chờ hoặc bấm F5. Trước buổi demo kiểm tra `window.Echo.connector.pusher.connection.state` = `connected`.
- Ở khổ 1440x900, cột KCS đã có xe nên thẻ 51K-555.22 sau khi chuyển nằm **dưới mép màn hình** (thẻ xếp theo giờ hẹn). Chuẩn bị cuộn cột phải xuống, hoặc thu phóng trình duyệt 80% cho thấy đủ.
- Kéo thả cần giữ chuột và thả hẳn vào vùng cột (cột sáng vàng mới thả). Lỡ tay thì dùng ô **Điều phối xe…**.
- TUYỆT ĐỐI không chọn **Chờ chẩn đoán / Chờ khách duyệt** cho xe đang sửa: hệ thống sẽ hủy duyệt và nhả kho của lệnh đó.
- Thông báo xanh chỉ hiện vài giây, nói trong lúc nó còn trên màn hình.
- Mở khung con mắt có hiệu ứng trượt khoảng nửa giây, đợi khung dừng hẳn rồi mới nói.
- Sau 15:30 ngày demo thẻ 51K-555.22 sẽ tự chuyển đỏ "Trễ hẹn" (giờ hẹn mẫu là 15:30). Nếu demo buổi chiều, nói luôn đây là ví dụ trễ hẹn.
- Dữ liệu dùng chung: người khác có thể vừa tạo xe mới (ví dụ thẻ "29H88888 · Chưa rõ Chưa rõ" xuất hiện ở cột Chờ chẩn đoán lúc chạy tập). Nạp lại dữ liệu sạch trước buổi gặp.

**Câu hỏi khó có thể gặp:**
- "Thợ có tự chuyển xe sang bước nào cũng được không?" → Không. Thợ chỉ chuyển giữa Đang sửa, Chờ phụ tùng và KCS; chuyển về báo giá/duyệt bị chặn với thông báo "Kỹ thuật viên chỉ chuyển xe giữa Đang sửa, Chờ phụ tùng và KCS. Duyệt báo giá do cố vấn dịch vụ làm." (đã thử).
- "Thợ có thấy tiền không?" → Không. Theo mã nguồn, tài khoản thợ không thấy tổng tiền trên bảng (thẻ hiện mã lệnh thay cho số tiền); trang Việc của tôi không có số tiền.
- "Hai xe có bị xếp trùng một cầu không?" → Phần mềm vẫn cho xếp nhưng **cảnh báo đỏ "Trùng cầu"** ngay trên sơ đồ cầu nâng, và ô điều phối ghi rõ cầu nào đang có xe.
- "Nhìn thẻ có biết thợ nào đang làm không?" → Có: góc dưới thẻ hiện chữ viết tắt tên thợ, **nền xanh là đang bấm giờ**. Rê chuột để xem tên đầy đủ, hoặc bấm con mắt để xem theo từng hạng mục.
- "Thợ bấm bắt đầu chấm công thì bảng có đổi không?" → Không. Chấm công không đổi bước của xe; chỉ khi thợ bấm Đang sửa / Chờ phụ tùng / Kiểm tra chất lượng thì bảng mới đổi. Trang Chấm công của chủ gara phải tải lại mới thấy phiên mới.
- "Mất mạng thì sao?" → Bảng tự làm mới mỗi 30 giây khi kênh realtime không chạy; mất mạng hẳn thì không cập nhật được (là trang web).
- "Có báo cho khách khi xe chuyển sang KCS không?" → Chưa kiểm chứng trong đoạn này, không hứa.
- "Có lịch sử ai chuyển xe lúc nào không?" → Có ghi nhật ký đổi trạng thái (Quản trị → Nhật ký thao tác) theo mã nguồn; chưa mở xem trong buổi tập này.

---

## 4. Thu tiền, bảo hành, kho và lãi lỗ (4 phút)
**Mục tiêu:** chủ gara thấy rằng khi giao xe, một cú bấm là xong cả ba việc: xuất kho, ra thẻ bảo hành cho từng hạng mục và chốt lãi gộp. Cuối tháng mở ra là thấy ngay lãi lỗ và tiền khoán của thợ.

**Chuẩn bị:**
- Tài khoản Chủ gara `admin@gara.vn` đã đăng nhập, khổ 1440x900.
- Bản ghi: lệnh **RO-20261217-0001**, xe **51G-823.45** (Toyota Vios, khách "Anh Hoàng Grab"). Sau khi nạp dữ liệu, lệnh ở trạng thái "Hoàn thành" và **đã có sẵn hóa đơn INV-20261217-0001 thu đủ 3.007.800 đ bằng chuyển khoản**. Vì vậy đoạn này KHÔNG thu tiền lại mà đi thẳng: xem tiền đã vào, in hóa đơn rồi bàn giao.
- Mở sẵn 2 tab: `/admin/work-orders/4` (lệnh) và `/admin` (Bảng điều khiển).
- Ghi sẵn ra giấy 2 con số trên Bảng điều khiển trước khi bàn giao: **"Lãi gộp đã bàn giao" 10.440.000 đ · 11 xe** (số đo lúc chạy tập; nếu đoạn trước đã bàn giao xe khác thì số sẽ khác).

**Các bước:**
1. Trên Bảng điều khiển, chỉ vào ô **"Doanh thu hôm nay"** (3.007.800 đ) và **"Công nợ khách chưa trả"** (1.700.000 đ). Bấm nút **"Thu tiền"** → mở **Hóa đơn & công nợ** đã lọc sẵn **"Còn công nợ"**: chỉ còn hai hóa đơn chưa thu (khách 1.700.000 đ và PVI Sài Gòn 11.900.000 đ, cột "Nợ 0 ngày").
   > Câu nói gợi ý: "Sáng ra anh mở máy là thấy hôm nay thu được bao nhiêu và ai còn nợ. Bấm Thu tiền là ra đúng danh sách cần đòi."
2. Menu **Thu ngân → Tiền chuyển khoản** → dòng đầu: 3.007.800 đ, nội dung "TT-INV-20261217-0001", cột Đối soát **"Đã gán hóa đơn"** INV-20261217-0001.
   > Câu nói gợi ý: "Khách chuyển khoản là tiền gắn đúng vào hóa đơn của xe đó, cuối ngày không phải ngồi dò sao kê."
3. Mở tab lệnh **RO-20261217-0001** → bấm **"In Hóa đơn"** (mở tab mới, khoảng 1–2 giây) → khách thấy file PDF "HÓA ĐƠN XUẤT XƯỞNG": tiền công, phụ tùng có mã, VAT 8 %, "Đã thu 3.007.800 đ · Còn phải thu 0 đ", số tiền bằng chữ, **mã VietQR** ghi đúng số tiền và nội dung "TT RO-20261217-0001".
   > Câu nói gợi ý: "Hóa đơn in ra có sẵn mã QR đúng số tiền. Khách quét là chuyển, khỏi đọc số tài khoản, khỏi gõ nhầm."
4. Quay lại lệnh → bấm **"Hoàn thành & Bàn giao"** → hộp "Bàn giao xe" giải thích rằng phụ tùng được xuất kho chính thức và lãi gộp của lệnh được chốt → bấm **"Xác nhận"** → thông báo **"Đã bàn giao xe — Lãi gộp: 1.760.000 đ"**, và các nút thu tiền, bàn giao biến mất khỏi lệnh.
   > Câu nói gợi ý: "Một cú bấm là kho trừ đúng số phụ tùng đã thay, lãi của xe này được chốt, khách tự động nhận tin nhắn cảm ơn kèm link đánh giá."
5. Tab Bảng điều khiển → tải lại trang → **"Lãi gộp đã bàn giao"** tăng thêm đúng 1.760.000 đ (lúc chạy tập: 10.440.000 → **12.200.000 đ**, 11 → **12 xe**). "Doanh thu hôm nay" vẫn **3.007.800 đ** vì tiền đã thu từ trước, bàn giao không cộng thêm.
   > Câu nói gợi ý: "Doanh thu tính lúc thu tiền, còn lãi tính lúc giao xe, nên không bị đếm trùng."
6. Menu **Tiếp nhận → Thẻ bảo hành** → 8 thẻ mới **BH-20261217-0001 → 0008** của xe 51G-823.45, mỗi hạng mục một thẻ: phụ tùng hết hạn **17/06/2027 hoặc 95.000 km**, tiền công hết hạn **17/03/2027**. Bấm **"Xem"** một thẻ (ví dụ Cao su rotuyn cân bằng Vios) → thấy ODO đầu 85000, ODO hết hạn 95000, lệnh gốc RO-20261217-0001, điều khoản.
   > Câu nói gợi ý: "Thợ không phải viết phiếu bảo hành tay. Thay món nào là có thẻ của món đó, ghi rõ hạn theo ngày và theo km."
7. Trả lời câu hỏi "khách mất phiếu thì sao": trong ô **"Tìm kiếm..."** của bảng Thẻ bảo hành, gõ **`51G-823`** (hoặc `823.45`) → ra 22 thẻ của xe, cả thẻ cũ lẫn thẻ mới, kèm trạng thái "Còn hiệu lực".
   > Câu nói gợi ý: "Khách mất phiếu thì chỉ cần đọc biển số, gara tra là ra hết các món còn bảo hành."
   - Gõ kiểu gì cũng ra (đã sửa 17/12): `51g82345`, `51G-823.45`, `82345`, số điện thoại `0903 123 456` hoặc `+84 903 123 456`, hay tên khách. Khoe đúng câu "khách mất phiếu": gõ liền biển số là thấy mọi thẻ của xe.
8. Menu **Kho & dịch vụ → Phụ tùng** → dòng **"Cao su rotuyn cân bằng Vios"** tồn kho còn **6**, trước khi bàn giao là 8. Chuyển sang **Kho & dịch vụ → Thẻ kho** → mở bộ lọc **Phụ tùng** và chọn "Cao su rotuyn cân bằng Vios" (hoặc mở thẳng `/admin/stock-transactions?filters[part_id][value]=13`) → thấy 2 dòng: "Nhập kho +8, tồn 8" và **"RO-20261217-0001 · Xuất theo lệnh · −2 · tồn lũy kế 6"**.
   > Câu nói gợi ý: "Món nào ra khỏi kho cũng có mã lệnh đi kèm. Thiếu hàng là truy ngay được xe nào lấy."
9. Menu **Kho & dịch vụ → Đề xuất nhập hàng** → chỉ có 1 dòng: "Lọc gió điều hòa Mazda CX-5", khả dụng 2, ngưỡng 5, đề xuất nhập 8, giá vốn 90.000 đ. Nói thêm là có thể chọn nhà cung cấp rồi bấm **"Tạo đơn mua nháp"**, nhưng **không bấm** trong buổi demo.
   > Câu nói gợi ý: "Anh khỏi phải nhớ món nào sắp hết. Máy tự liệt kê và gợi ý số lượng cần nhập."
10. Báo cáo, chọn 2 màn mạnh nhất:
    - **Thu ngân → Tuổi nợ và lãi gộp** (menu ghi tên này, không phải "Báo cáo tài chính"). Kéo xuống khung "Lãi gộp & kết quả tháng": 12 xe giao, giá vốn 16.940.000 đ, **lãi gộp 12.200.000 đ**, chi phí lương 1.524.000 đ, **lợi nhuận ròng ước tính 10.676.000 đ**. Phía trên là tuổi nợ phải thu chia theo 0–30, 31–60, 61–90 và trên 90 ngày. Nếu cần xuất file thì bấm **"CSV bán hàng"** (file sổ bán hàng tiếng Việt mở được bằng Excel). Nút **"Xuất báo cáo PDF"** cũng dùng được (đã sửa lỗi font ngày 17/12).
      > Câu nói gợi ý: "Cuối tháng anh biết ngay tháng này lãi bao nhiêu sau khi trừ lương thợ, và ai đang nợ quá 30 ngày."
    - **Quản trị → Lương khoán & năng suất**: mỗi thợ một dòng gồm % khoán (35 %, 30 %, 20 %), số xe, tiền công, tiền khoán, tổng nhận. Bấm **"Xem 8 hạng mục"** ở dòng thợ Toàn để thấy khoán tính từ những việc nào. Có nút **"Tải bảng lương (CSV)"**.
      > Câu nói gợi ý: "Lương khoán tự tính từ đúng những xe thợ đã làm và đã giao, cuối tháng khỏi cãi nhau."
    - (Bỏ qua KPI cố vấn: tỷ lệ duyệt báo giá đều 100 %, nhìn không có gì để nói, và có dòng "Giám đốc xưởng 0,0 %" trông lạ.)

**Nếu vấp:**
- Lệnh đã có hoá đơn thì nút **"Tạo Hóa đơn & Thanh toán"** không còn hiện (đã sửa 17/12). Nếu hoá đơn còn nợ, lệnh hiện nút **"Thu tiền hóa đơn"** dẫn tới đúng hoá đơn đó.
- Nếu khách muốn xem cảnh thu tiền thật, dùng hóa đơn đang nợ (INV-20261217-0003, 1.700.000 đ) → nút **"Ghi nhận thu tiền"**. Hóa đơn này không thuộc bản ghi được giao nên chưa chạy tập; phải hỏi người điều phối trước.
- In hóa đơn mất khoảng 1,3 giây vì phải lấy ảnh mã QR từ VietQR qua mạng. Nếu phòng họp mất mạng, máy chờ tối đa khoảng 2–4 giây rồi tự tạo mã QR ngay trên máy, nên cứ chờ.
- **"In phiếu"** bảo hành nay in đúng tiếng Việt, điều khoản ghi theo hạn ngày/km của chính thẻ (đã sửa 17/12) — có thể in cho khách xem.
- Trang xem lệnh **không hiện trạng thái** và **không có danh sách thẻ bảo hành**. Sau khi bàn giao, chỉ thấy các nút biến mất. Muốn chứng minh xe đã giao thì mở **Lệnh sửa chữa** (danh sách) hoặc **Thẻ bảo hành**.
- Thông báo "Đã bàn giao xe — Lãi gộp…" chỉ hiện vài giây. Nói ngay lúc nó hiện.
- Ô tìm kiếm ở thanh trên cùng (tìm toàn hệ thống) cũng chỉ ra kết quả khi gõ `51G-823`. Gõ số điện thoại 0903123456 thì không ra gì.

**Câu hỏi khó có thể gặp:**
- *"Khách mất phiếu bảo hành thì tra ở đâu?"* → Vào **Thẻ bảo hành**, gõ biển số (liền hay có dấu đều được), số điện thoại hoặc tên khách là ra mọi thẻ của xe, kèm hạn ngày và hạn km; bấm "In phiếu" để in lại.
- *"Khách đến bảo hành thì làm sao?"* → Trên thẻ còn hiệu lực có nút **"Tiếp nhận bảo hành"**: nhập triệu chứng và ODO là hệ thống tạo lệnh bảo hành mới. Điều này xác minh qua mã nguồn và qua việc thấy nút; chưa bấm thử vì sẽ tạo lệnh mới.
- *"Chuyển khoản có tự khớp với hóa đơn không, hay thu ngân phải nhập tay?"* → Màn "Tiền chuyển khoản" cho thấy khoản tiền đã gán vào hóa đơn. Mã nguồn có cổng nhận giao dịch tự động từ **SePay** (`/webhooks/sepay`), nhưng buổi tập chưa chạy thử với ngân hàng thật. Nên trả lời: "có hỗ trợ kết nối SePay, sẽ cấu hình khi triển khai".
- *"Sao doanh thu 31,47 triệu mà tiền công cộng phụ tùng chỉ 29,14 triệu, lãi gộp lại tính trên số nào?"* → Doanh thu trên màn này **đã gồm VAT**. Tiền công, phụ tùng và lãi gộp tính **trước VAT**, vì VAT là tiền thu hộ nhà nước. Chênh 2.331.200 đ chính là VAT.
- *"Lợi nhuận ròng đã trừ tiền mặt bằng, điện nước chưa?"* → Rồi: ô "Chi phí vận hành" đã có mặt bằng, điện nước, dụng cụ mẫu; bấm "Thêm chi phí vận hành" để nhập thêm.
- *"Hóa đơn điện tử thì sao?"* → Trong danh sách hóa đơn có nút **"Xuất HĐĐT"**, "Tra cứu HĐĐT" và "Gửi link HĐĐT". Buổi tập **chưa bấm xuất thật** (công cụ chạy tập không cho phép) và driver đang ở chế độ ghi log, nên chưa kiểm chứng được kết quả. Chỉ nói "có tính năng, sẽ nối nhà cung cấp HĐĐT khi triển khai".
- *"Lương cứng thợ để đâu?"* → Nút "Chỉnh" ở mỗi dòng thợ cho nhập lương cứng, phụ cấp, khấu trừ. Dữ liệu demo đang để 0 đ hết.

---

## Phụ lục A — Lỗi cần sửa trước khi bán (gộp từ 4 đoạn, đã kiểm chứng)

**Chặn demo nếu lỡ bấm / lộ ngay trước mặt khách — ✅ ĐÃ SỬA 17/12/2026 (mục 1–4, kèm test)**
1. ✅ PDF phiếu bảo hành hỏng: `resources/views/pdf/warranty_card.blade.php` chèn `pdf.partials.styles` mà không bọc thẻ `<style>` → PDF in nguyên CSS, tiếng Việt lỗi.
2. ✅ PDF "Xuất báo cáo" ở Tuổi nợ và lãi gộp lỗi dấu tiếng Việt và ký hiệu "đ".
3. ✅ Nút "Tạo Hóa đơn & Thanh toán" vẫn hiện trên lệnh đã có hoá đơn thu đủ → nguy cơ hoá đơn thứ hai.
4. ✅ Tra thẻ bảo hành không chuẩn hoá biển số (gõ liền, chữ thường, theo SĐT/tên khách đều không ra) — đúng câu hỏi "khách mất phiếu thì sao".

**Gây ngượng**
5. Không có nút sao chép / gửi link báo giá; phần mềm không tự gửi link cho khách.
6. Khách duyệt báo giá xong, cố vấn không nhận thông báo; đặt lịch trên web xong, chuông admin cũng không báo.
7. Tiếp nhận nhanh không nhận ra xe đã có lịch hẹn.
8. Biển số khách gõ trên web lưu/hiện dạng liền `29H88888`.
9. Màn sửa lệnh: lưu xong tổng tiền không cập nhật (phải F5); trang xem lệnh không hiện trạng thái.
10. ✅ (đã sửa phần điều khoản: thẻ ghi theo hạn ngày/km của chính thẻ) Thẻ bảo hành tiền công ghi điều khoản phụ tùng ("06 tháng hoặc 10.000 km") dù hạn 3 tháng. ❗ Còn: hoá đơn đã thu đủ vẫn in mã QR "Quét mã để chuyển khoản".
11. Hai hotline mẫu khác nhau: PDF lấy `config/garage.php` (0901234567), trang khách lấy `config/showroom.php` (0000 888 686).
12. Dữ liệu mẫu: không có phiên chấm công, xe 51G-823.45 đã thu đủ tiền nên không diễn được cảnh thu tiền (muốn diễn thì dùng hoá đơn còn nợ — **chưa chạy tập**), có hạng mục "[Phát sinh đợt 1]" khi khách chưa duyệt lần nào.
13. Bảng điều phối: không chặn 2 xe cùng một cầu; ở khổ 1440 xe vừa chuyển cột nằm dưới mép màn hình; trang Chấm công không tự cập nhật.

Các lỗi nhỏ và chữ tiếng Anh còn sót: xem Phụ lục B.

## Phụ lục B — Ghi chép chạy tập theo đoạn

### Đoạn 1. Sáng mở máy ở gara (4 phút)
- **Gây ngượng** – Tiếp nhận nhanh không biết đến lịch hẹn: gõ `29H88888` (đã có lịch đặt từ web) vẫn báo "Xe mới — nhập SĐT khách", bắt nhập lại SĐT; nếu tiếp nhận ở đây thì lịch hẹn treo "Đã hẹn", không gắn RO. Chỉ đường "Lịch hẹn → Xe đã tới" mới nối lịch với lệnh.
- **Gây ngượng** – Biển số không được định dạng thống nhất: khách gõ `29H-888.88` trên web, nhưng admin hiển thị `29H88888` ở Lịch hẹn, ở lệnh "29H88888 — Khách demo" và ở bảng Tiến độ xe; trong khi xe mẫu hiển thị đẹp `51G-823.45`, `30E-678.90`.
- **Gây ngượng** – Đặt lịch xong, chuông thông báo trong admin vẫn "Không có thông báo"; không có ô "Lịch hẹn hôm nay/sắp tới" trên Bảng điều khiển → chủ gara không thấy lịch mới nếu không tự mở menu Lịch hẹn.
- **Gây ngượng (nhỏ)** – Xe tạo từ lịch hẹn có Hãng xe/Dòng xe = "Chưa rõ" (form đặt lịch không hỏi hãng/dòng xe).
- **Nhỏ** – (Lúc chạy tập, DB nạp từ sáng không có lịch hẹn; bản nạp lại có 5 lịch.) Không có xe 51K-123.45; biển 51K-123.45 hay dùng làm ví dụ (placeholder trang đặt lịch) tra ra "Xe mới".
- **Nhỏ** – Bảng điều khiển: dòng tóm tắt và thẻ "Xe đang tại xưởng" ghi 2 xe, nhưng bảng "Tiến độ xe đang sửa chữa tại xưởng" ngay dưới ra 3 dòng (có thêm xe trạng thái "Đã báo giá"); sau khi tiếp nhận xe demo thì thành 4 dòng. Khách tinh ý sẽ hỏi.
- **Nhỏ** – Các thẻ thống kê hàng trên (Lệnh trễ hẹn, Phụ tùng sắp hết, Công nợ…) không bấm được, người xem hay bấm thử.
- **Nhỏ** – Ô "Nợ lâu nhất: 0 ngày" trong khu Công nợ bảo hiểm trông lạ.
- **Nhỏ** – Biểu đồ "Doanh thu 7 ngày gần nhất" trục dọc ghi số kiểu Anh `3,500,000` (dấu phẩy), khác chỗ khác dùng `3.007.800 đ`.
- **Nhỏ** – Ảnh đại diện góc phải ghi "NX" (lấy chữ cái của "Nguyễn … xưởng") trong khi lời chào là "Đức".
- **Nhỏ** – Trang đặt lịch: sau khi Gửi, trang không tự cuộn lên khung thành công; trang thành công chỉ hiện mã, không nhắc lại giờ hẹn/dịch vụ khách đã chọn. Hotline đầu trang vẫn là số giả "0000 888 686".
- **Nhỏ** – Khổ điện thoại 390px, Lịch hẹn: dòng tóm tắt dưới biển số ghi trùng "RO RO-20261217-0003"; nhãn "Website" không hiện ở khổ này; nhãn trạng thái "Đã check-in" bị xuống dòng "Đã check- / in".
- **Chữ tiếng Anh / khó hiểu còn sót:** trạng thái "Đã check-in"; cột "RO" và tiêu đề "RO trễ giờ hẹn trả xe", cột "TT" (bảng trễ hẹn), "SKU" (bảng phụ tùng), cột "Cầu" ở Lịch hẹn (ý là cầu nâng); "ODO"; nhãn "Signature" ở mục "Khách ký nhận xe" (Tiếp nhận nhanh); "Loading..." thoáng hiện cuối Bảng điều khiển; "Huỷ thao tác" và "Hủy lịch" viết 2 kiểu dấu.
- **Chỗ chậm:** không gặp chỗ chậm đáng kể; gửi đặt lịch, "Xe đã tới" và tra biển số đều phản hồi trong 1–2 giây.

### Đoạn 2. Báo giá minh bạch — khách duyệt trên điện thoại (4 phút)
**Gây ngượng**
- **Nhật ký thao tác ghi sai người duyệt khi mở link trong trình duyệt đang đăng nhập admin**: khách bấm "Đồng ý sửa chữa" → Nhật ký ghi "Nguyễn Văn Đức - Giám đốc xưởng — Đổi trạng thái lệnh — Đã báo giá → Khách đã duyệt". Dòng nhật ký không ghi "khách duyệt qua link" (DB có lưu `quote_approved_via = remote_link` nhưng màn hình không hiện).
- **Trang Xem lệnh không hiện trạng thái**: sau khi khách duyệt, trang Xem RO-20261216-0002 không có ô/badge trạng thái và không ghi "khách duyệt qua link lúc …". Chỉ đoán được qua việc nút đổi thành "Tạo Hóa đơn & Thanh toán / Hủy duyệt / Hoàn thành & Bàn giao". Muốn thấy badge "Khách đã duyệt" phải ra danh sách.
- **Không có thông báo cho cố vấn khi khách duyệt**: không có tin trong chuông, không có toast. Bảng `notifications` không có bản ghi mới.
- **Tổng tiền trên form Sửa không cập nhật**: thêm dòng 450.000 đ rồi Lưu ("Đã lưu thành công"), ô Tổng tạm tính vẫn 10.270.000 và Tổng thanh toán vẫn 11.091.600. F5 mới ra 10.720.000 / 11.577.600 (DB đã đúng).
- **Hotline không khớp giữa các màn**: PDF báo giá ghi "Hotline: 0901234567, Số 123 Đường Xe Hơi, Quận 7". Trang báo giá và trang theo dõi trên điện thoại ghi "0000 888 686". Cả hai đều là số giả.
- **Lệnh chưa duyệt lần nào nhưng đã có nhãn "[Phát sinh đợt 1]"**: dữ liệu mẫu của RO-20261216-0002 có 4 dòng "Phát sinh đợt 1" trong khi lệnh vẫn ở "Đã báo giá". Chủ gara dễ hỏi "chưa duyệt thì sao đã phát sinh". Trang khách xem thì gộp hết, không phân đợt.
- **Lấy link phải ra danh sách**: "Liên kết duyệt báo giá" và "Link theo dõi RO" chỉ có ở menu ⋮ của danh sách, không có trên trang Xem/Sửa. Link chỉ hiện dạng chữ trong thông báo, không có nút Sao chép, không có nút gửi Zalo.

**Nhỏ**
- Bấm Đồng ý trên link: không có hộp hỏi lại, một chạm là duyệt luôn (tiện, nhưng khách dễ bấm nhầm).
- Thông báo link hiện chậm: báo giá khoảng 2–3 giây, link theo dõi khoảng 4–5 giây sau khi bấm.
- PDF báo giá 2 trang: trang 2 chỉ có dòng "Tổng thanh toán 11.091.600 đ", số tiền bằng chữ và chỗ ký. Hạng mục khách từ chối (đai cam) không in ra làm khuyến cáo.
- Trang Xem lệnh, tab Báo giá: mặc định mở bung tất cả dòng, rất dài. Phải bấm "Thu gọn tất cả". Ở dạng thu gọn không nhìn ra dòng nào là phụ tùng hay tiền công (chỉ thấy khi mở từng dòng). VAT chỉ hiện "8 %", không hiện số tiền VAT.
- Dropdown "Loại hạng mục" khi mở đè lên nhãn "Hạng mục" bên dưới (chữ "Dịch vụ" chồng chữ). Menu ⋮ ở danh sách hơi trong suốt, thấy badge dòng dưới xuyên qua. Chữ "Liên kết duyệt báo giá" bị cắt ở mép phải.
- Bấm "Thêm hạng mục" lần đầu chỉ cuộn trang, lần hai mới thêm dòng. Dòng mới ở dạng thu gọn.
- Trang theo dõi: bước "Đã duyệt" ghi "Đang thực hiện", nghe như đang sửa trong khi bước "Đang sửa" vẫn là "Sắp tới". Trang không tự làm mới, không có nút gọi/Zalo gara, không liệt kê hạng mục.
- Trang báo giá sau khi duyệt không có đường dẫn sang trang theo dõi tiến độ. Gara phải gửi thêm link thứ hai.
- Thanh dính đáy trên trang báo giá điện thoại hơi trong suốt, thấy chữ của dòng phía sau lờ mờ.
- Trong menu ⋮ sau khi duyệt, "Hủy duyệt" (đỏ) nằm ngay dưới "Tạo Hóa đơn & Thanh toán". Có hộp xác nhận nên không nguy hiểm.
- Không thấy chữ tiếng Anh sót trên các màn đã chạy. "RO" (trong "Link theo dõi RO", "Theo dõi RO-…") là từ viết tắt có thể phải giải thích cho chủ gara.

**Bản ghi đã thay đổi (RO-20261216-0002, id 21):**
- Thêm 1 hạng mục: "Vệ sinh nội soi dàn lạnh", Dịch vụ, 450.000 đ (item id 104, báo giá ban đầu). Tổng 11.091.600 → 11.577.600 đ.
- Bấm "Liên kết duyệt báo giá" và "Link theo dõi RO" (token báo giá đã có sẵn, token theo dõi được tạo).
- Khách duyệt qua link: trạng thái "Đã báo giá" → "Khách đã duyệt" (quote_approved_via = remote_link, approved_revision = 2). Kho đã giữ chỗ phụ tùng kho cho lệnh này (nhớt Motul 6 lít). Két nước và van hằng nhiệt (Mua ngoài) đã ghi nhập/xuất thẳng.

### Đoạn 3. Xưởng chạy theo thời gian thực (3 phút)
**Đã chạy được:**
- Bảng 5 cột, thẻ, nhãn Trễ hẹn/Chờ đồ/Bảo hiểm, khung con mắt (có tên thợ theo hạng mục), đổi cầu, kéo thả, ô Chuyển sang… (máy tính và khổ 390).
- Realtime giữa 2 tab: Echo `connected`, đã vào kênh `private-workshop`. Đo 3 lần:
  - Chuyển bằng ô "Chuyển sang…" ở tab A: tín hiệu tới tab B sau khoảng 0,7 giây, thẻ trên tab B đổi cột sau khoảng 2,2 giây tính từ lúc chọn.
  - Kéo thả ở tab A: tín hiệu tới tab B, thẻ đổi cột 1,8 giây sau đó (tab B đang chạy nền nên có thể chậm hơn thực tế).
  - Giả lập thợ chuyển bước (gọi `WorkshopBoardService::move` bằng tài khoản tech4 qua tinker): sự kiện `App\Events\WorkshopBoardChanged`, kênh `private-workshop`, tên `board.changed`, nội dung chỉ `{"order_id":23}`; tab B đổi cột sau khoảng 0,8 giây.
  - Một lần làm mới bảng (Livewire) mất 0,4–0,5 giây; cộng 0,3 giây chờ gộp tín hiệu. Kết luận: khoảng 1–2 giây.
- Không có lỗi console ở cả 2 tab.
- Khổ 390x844: không tràn ngang, thanh chọn cột cao 40px, ô Chuyển sang…/xếp cầu cao 44px, biển số 22px dễ đọc. Đã chuyển 51K-555.22 về Đang sửa chữa bằng ô Chuyển sang… trên khổ 390.
- Việc của tôi và Chấm công: tài khoản admin mở được cả hai (canAccess cho thợ, admin, cố vấn).

**Gây ngượng:**
- **Chấm công trống trơn**: dữ liệu mẫu không có phiên chấm công nào. Trang hiện "Chưa có phiên chấm công trong tháng." và "Chưa có phiên chấm công nào hoàn tất." Cần tạo vài phiên trước buổi demo.
- **Không chặn 2 xe cùng một cầu**: đã xếp 51K-555.22 vào Cầu 2 trùng với 30E-678.90, không có cảnh báo (đã trả về Cầu 1). Khách rất dễ hỏi.
- **Sau khi chuyển, thẻ rơi khỏi màn hình** ở 1440x900: cột KCS có 2–3 xe, thẻ mới chuyển nằm cuối cột, dưới mép, khách không thấy "nó nhảy sang" nếu không cuộn. Màn hình chỉ thấy khoảng 1,5 thẻ mỗi cột.
- **Việc của tôi khi đăng nhập admin** liệt kê toàn bộ xe đang mở (5 lệnh, có cả lệnh "Đã báo giá" và "Hoàn thành") dưới tiêu đề "Việc của tôi". Đừng mở trang này bằng tài khoản chủ gara để minh hoạ góc nhìn thợ: nội dung khác hẳn cái thợ thấy.
- **Trang Chấm công không tự cập nhật** (không có kênh realtime như bảng): thợ bấm bắt đầu trên điện thoại, máy chiếu phải F5 mới thấy.
- **Chuyển sang… cho phép admin kéo xe đang sửa về "Chờ chẩn đoán / Chờ khách duyệt"** mà không hỏi lại: lỡ tay sẽ hủy duyệt và nhả kho thật.

**Nhỏ:**
- Thẻ trên bảng không hiện tên thợ; muốn biết phải mở con mắt.
- Tên bước không thống nhất: bảng ghi "KCS & Chờ giao xe", Việc của tôi ghi nút "Kiểm tra chất lượng". Xe 51H-345.67 nằm cột "Chờ phụ tùng" trên bảng nhưng Việc của tôi ghi trạng thái "Đang sửa".
- "KCS" là từ viết tắt, khách ngoài ngành có thể không hiểu; "Quét đọc lỗi OBD-II" (tên hạng mục mẫu) còn chữ kỹ thuật tiếng Anh.
- Nút ở Việc của tôi trên điện thoại cao 32px (Mở lệnh, Đang sửa, Kiểm tra chất lượng), hơi nhỏ cho tay thợ; nút con mắt trên bảng 36px.
- Dòng hướng dẫn trên bảng (máy tính) dài 2 dòng, có cụm "(dự phòng: làm mới mỗi 30 giây)" hơi kỹ thuật.
- Bấm con mắt đôi khi phải bấm lại (lần bấm đầu bằng toạ độ không mở khung; bấm đúng nút thì mở). Có thể do vị trí bấm, không chắc là lỗi.
- Một thẻ do người khác tạo khi chạy tập hiện "Chưa rõ Chưa rõ" ở dòng hãng/model và biển số không có dấu gạch "29H88888": nhìn thiếu chuyên nghiệp nếu xuất hiện lúc demo.

**Bản ghi đã thay đổi (RO-20261217-0002, 51K-555.22):** Đang sửa → KCS (ô Chuyển sang…) → Đang sửa (kéo thả) → Cầu 2 → Cầu 1 → KCS (tinker, giả lập tech4, có kèm 1 lần thử chuyển về "Chờ khách duyệt" bị chặn) → Đang sửa (ô Chuyển sang… trên khổ 390). Trạng thái cuối: in_progress, Cầu 1, needs_restock = 0, đúng như ban đầu. Nhật ký thao tác có thêm các dòng đổi trạng thái tương ứng.

### Đoạn 4. Thu tiền, bảo hành, kho và lãi lỗ (4 phút)
1. **Chặn demo (nếu lỡ bấm). Nút "Tạo Hóa đơn & Thanh toán" vẫn hiện trên lệnh đã thu đủ tiền.** Ở RO-20261217-0001 (đã có INV-20261217-0001 trạng thái "Đã thanh toán"), bấm nút này thì hộp "Tạo hóa đơn và ghi nhận thu tiền" vẫn mở với "Phải thu: 3.007.800 đ" điền sẵn. Mã nguồn `WorkOrderResource::createInvoiceAction` (điều kiện visible) và `WorkOrderService::issueInvoice` chỉ chặn hóa đơn trùng cho lệnh bảo hiểm, còn lệnh thường thì tạo được hóa đơn thứ hai. Tôi chỉ mở hộp thoại rồi Huỷ, không tạo hóa đơn.
2. **Gây ngượng (chặn nếu in cho khách). "Phiếu bảo hành" PDF lỗi.** Mở `/warranty-cards/{id}/pdf` (nút "In phiếu") thì trang đầu in nguyên văn đoạn CSS (`@page { size: A4; … }`) và chữ tiếng Việt thành dấu "?" ("PHI?U B?O HÀNH", "Trung Ngh?a"). Nguyên nhân: `resources/views/pdf/warranty_card.blade.php` gọi `@include('pdf.partials.styles')` mà không bọc thẻ `<style>`, nên font DejaVu không được nạp (file thật trả về dùng font Times-Roman). Ngoài ra khổ giấy đặt A5 nhưng CSS lại ghi A4, khiến phiếu tràn sang trang 2.
3. **Gây ngượng. "Xuất báo cáo PDF" ở màn Tuổi nợ và lãi gộp cũng lỗi dấu tiếng Việt** ("Báo cáo tu?i n? và lãi g?p", ký hiệu "đ" thành "?"). Tôi kiểm bằng cách dựng lại đúng view `pdf.financial-summary` và đúng lời gọi `exportPdf`. Nguyên nhân có thể là CSS viết `font:12px DejaVu Sans,…` (tên font không có ngoặc kép, nằm trong cú pháp gộp) và không truyền `defaultFont`. Ngược lại, file "In Hóa đơn" hiển thị tiếng Việt đúng.
4. **Gây ngượng. Tra thẻ bảo hành bằng biển số gõ liền không ra.** Ô "Tìm kiếm..." trong Thẻ bảo hành: `51g82345`, `51G82345`, `82345` cho 0 kết quả, còn `51G-823.45`, `51g-823.45`, `51G-823`, `823.45`, `51G 823.45` cho 22 kết quả. Tìm theo số điện thoại (0903123456) hay tên khách ("Hoàng") đều 0 kết quả. Ô tìm kiếm trên thanh trên cùng cũng thế: `51g82345` → "Không tìm thấy kết quả nào.", `0903123456` → không ra, `51G-823` → "Xe 51G-823.45". Trong khi đó, đây chính là câu hỏi "mất phiếu" mà khách đã nêu.
5. **Gây ngượng. Thẻ bảo hành tiền công ghi sai điều khoản.** Thẻ BH-20261217-0001 "Công bảo dưỡng lớn 40.000 km" hết hạn 17/03/2027 (3 tháng, không có km), nhưng ô "Điều khoản" lại ghi "Bảo hành phụ tùng 06 tháng hoặc 10.000 km…". Thẻ BH-…-0008 (công thay cao su rotuyn) cũng bị như vậy.
6. **Gây ngượng. VietQR vẫn in trên hóa đơn đã thu đủ.** Hóa đơn ghi "Còn phải thu 0 đ" nhưng vẫn có mã QR "Số tiền: 3.007.800 VND · Quét mã để chuyển khoản". Khách cẩn thận có thể hỏi "vậy em chuyển thêm à?". (`WorkOrderPrintService::invoiceData`: `showQr = total > 0`, không xét còn nợ hay không.)
7. **Nhỏ. Hóa đơn PDF tràn trang.** Khung ký "Khách hàng nhận xe / Cố vấn dịch vụ / Kế toán / Thu ngân" bị đẩy một mình sang trang 2.
8. **Nhỏ. Trang xem lệnh không hiện trạng thái và không liên kết tới thẻ bảo hành hay hóa đơn.** Sau khi bàn giao, người xem không biết lệnh đã "Đã bàn giao". Chỉ thấy các nút "Tạo Hóa đơn & Thanh toán" và "Hoàn thành & Bàn giao" biến mất.
9. **Nhỏ. Hộp "Tạo hóa đơn"** có ô "Phương thức thanh toán" để trống, buộc phải chọn. Danh sách lựa chọn có cả "Bảo hiểm" dù đây là lệnh thường (giá trị trong enum: Tiền mặt / Chuyển khoản / Thẻ / Bảo hiểm).
10. **Nhỏ. Hộp "Xuất HĐĐT"** chỉ có một công tắc "Admin: xuất dù chưa thu đủ" và nút "Gửi", không có dòng nào giải thích sẽ xuất cho ai, số tiền bao nhiêu. Tôi đã Huỷ, chưa xuất.
11. **Nhỏ. Định dạng số.** Cột "Km hết" trong Thẻ bảo hành (máy tính) hiện `95000` và màn xem thẻ hiện "ODO đầu 85000", không có dấu chấm ngăn cách. Trên điện thoại thì đúng "95.000 km".
12. **Nhỏ. Chữ khó hiểu.** Trang Đề xuất nhập hàng in nguyên công thức "SL đề xuất ≈ max(ngưỡng×2 − tồn khả dụng, ngưỡng)." Menu tên "Tuổi nợ và lãi gộp" trong khi file PDF tên "báo cáo tài chính", nên người trình bày dễ tìm nhầm. Kết quả tìm kiếm toàn hệ thống ghi nhóm "Khách Hàng" (chữ H viết hoa). File CSV bán hàng có cột "Khách/Payer" và "Loại payer" còn tiếng Anh.
13. **Nhỏ. Dữ liệu demo làm báo cáo kém thuyết phục.** Lương cứng của mọi thợ = 0 đ, "Giờ thực tế" = 0,0 giờ, "Năng suất cầu nâng" chỉ có một dòng "Chưa xếp cầu · 12 xe", chi phí vận hành tháng = 0 đ. Ở KPI cố vấn, tỷ lệ duyệt đều 100 %, và có dòng "Nguyễn Văn Đức - Giám đốc xưởng · 1 RO · 0,0 %" (lệnh 29H-888.88 do người khác tạo khi chạy tập).
14. **Nhỏ. Thẻ kho** dùng giá bán (210.000 đ) làm "Đơn giá" cho dòng xuất theo lệnh, nhưng dùng giá vốn (120.000 đ) cho dòng nhập. Hai số đặt cạnh nhau dễ gây hỏi.
15. **Ghi chú môi trường (không phải lỗi phần mềm).** Khi khung Browser bị ẩn, hộp xác nhận của Filament không hiện (do hiệu ứng chuyển cảnh không chạy), nên phải bấm "Xác nhận" bằng script. Trình chiếu thật trên màn hình hiển thị bình thường, lúc khung còn hiện tôi đã mở hộp "Tạo hóa đơn" thấy đủ. Tốc độ: trang và báo cáo đều mở dưới 2 giây; in hóa đơn khoảng 1,3 giây; PDF phiếu bảo hành khoảng 0,4 giây.

**Bản ghi đã thay đổi khi chạy tập:** RO-20261217-0001 chuyển sang "Đã bàn giao" (delivered_at 17/12/2026 12:32, lãi gộp 1.760.000 đ, xuất kho 6 mã phụ tùng: CAST-5W30 −4, LOC-NHOT-VIOS −1, LOC-GIO-VIOS −1, PRESTONE-4L −1, DAU-PHANH-DOT4 −1, RO-TUYN-CB-VIOS −2). Hệ thống tự sinh 8 thẻ bảo hành BH-20261217-0001…0008, 2 tin Zalo ở trạng thái chờ (driver log), điểm loyalty và bảng lương khoán snapshot. Không tạo hóa đơn mới, không xuất HĐĐT, không đụng lệnh hay hóa đơn khác.
