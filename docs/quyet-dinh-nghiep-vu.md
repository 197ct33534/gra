# Quyết định nghiệp vụ

File này ghi 35 chỗ mà mỗi gara có thể muốn phần mềm chạy khác nhau, và lựa chọn đang dùng cho bản này. Doanh nghiệp mới nhận source thì đọc lần lượt, câu nào muốn khác thì đổi, rồi sửa lại cột "Đang chọn" ở bảng dưới.

- Ngày chốt: 30/12/2026, theo cột "Đề xuất".
- Câu 10, 11, 12 về thuế: chưa đổi, giữ cách chạy cũ, chờ kế toán.
- Phần mềm đã chạy theo bảng dưới. Muốn khác thì đổi trong `.env`, không phải sửa code (trừ mấy câu ghi "Có sẵn" hoặc "Chưa có").
- Tên người và số tiền trong chuyện là ví dụ. Đoạn kể nói về cách phần mềm chạy trước ngày chốt.
- Mã như LSC-C12 dùng để tìm hình chụp trong `docs/testcase/PCL_TongHop_GaraTrungNghia.html`.

## Đang chọn

| Câu | Việc cần quyết | Đang chọn | Đổi ở đâu |
| --- | --- | --- | --- |
| 1 | Giảm giá 10%: từng ô hay cả lệnh | B | `GARAGE_ADVISOR_DISCOUNT_SCOPE` |
| 2 | Giao xe khi chưa có hóa đơn | B | `GARAGE_DELIVERY_WITHOUT_INVOICE` |
| 3 | Ai sửa giá bán phụ tùng | A | `GARAGE_ADVISOR_EDITS_PRICE` |
| 4 | Ai sửa hạn mức nợ | A | `GARAGE_ADVISOR_EDITS_CREDIT_LIMIT` |
| 5 | Đối chiếu tiền ca trước | A | `GARAGE_CHECK_OPENING_CASH` |
| 6 | Hủy phiếu hoàn tiền lập sai | A | Có sẵn |
| 7 | Lọc và xuất Excel phiếu hoàn | A | Có sẵn |
| 8 | Tự trừ chiết khấu hợp đồng | A, chỉ tiền công | `GARAGE_CONTRACT_DISCOUNT` |
| 9 | Hai hợp đồng chồng ngày | A | `GARAGE_ALLOW_OVERLAPPING_CONTRACTS` |
| 10 | Hoàn tiền sau hóa đơn điện tử | Chưa chốt, giữ cách cũ (chờ kế toán) | Chưa có |
| 11 | Hóa đơn điện tử đã hủy và VAT | Chưa chốt, giữ cách cũ (chờ kế toán) | Chưa có |
| 12 | Hoàn tiền và VAT đầu ra | Chưa chốt, giữ cách cũ (chờ kế toán) | Chưa có |
| 13 | Chi phí nhỏ vào chi phí tháng | B | `GARAGE_PETTY_CASH_IN_EXPENSES` |
| 14 | Tiền hoàn trừ vào tháng nào | B | `GARAGE_REFUND_MONTH` |
| 15 | Doanh thu hôm nay tính theo ngày nào | B | `GARAGE_REVENUE_DATE` |
| 16 | Số km tăng bất thường | A, quá 50.000 km | `GARAGE_ODO_JUMP_KM` |
| 17 | Giờ hẹn giao đã qua | A | `GARAGE_BLOCK_PAST_PROMISE` |
| 18 | Sửa lệnh đã giao | A | `GARAGE_DELIVERED_ORDER_EDIT` |
| 19 | Hỏi lại khi kéo thẻ duyệt báo giá | A | `GARAGE_BOARD_CONFIRM_QUOTE` |
| 20 | Cảnh báo kho thiếu khi kéo thẻ | A | `GARAGE_BOARD_WARN_SHORTAGE` |
| 21 | Thẻ bảo hành dùng mấy lần | B | `GARAGE_WARRANTY_REUSABLE` |
| 22 | Mốc 3 tháng bảo dưỡng | A | `GARAGE_MAINTENANCE_COUNTS_FROM` |
| 23 | BD-40K có tính là bảo dưỡng | A | `GARAGE_MAINTENANCE_SERVICES` |
| 24 | Gửi tin cho khách chưa đồng ý | B | `GARAGE_SERVICE_MESSAGES_NEED_CONSENT` |
| 25 | Thợ xem số điện thoại khách | A | `GARAGE_TECHNICIAN_SEES_PHONE` |
| 26 | Thợ xem đánh giá của khách | B | `GARAGE_TECHNICIAN_SEES_FEEDBACK` |
| 27 | Cố vấn xem nợ nhà cung cấp | A | `GARAGE_ADVISOR_SEES_SUPPLIER_DEBT` |
| 28 | Lệnh bảo hành trong tỷ lệ duyệt | A | `GARAGE_WARRANTY_IN_APPROVAL_RATE` |
| 29 | Trừ khoán khi hoàn tiền | A | Chưa có |
| 30 | Cột “Làm lại” đếm cho ai | A | `GARAGE_REDO_COUNTS_FOR` |
| 31 | Nhân viên nghỉ việc | A | Có sẵn |
| 32 | Chốt đơn mua giao thiếu | A | Có sẵn |
| 33 | Trùng số hóa đơn nhà cung cấp | A | `GARAGE_DUPLICATE_SUPPLIER_INVOICE` |
| 34 | Hủy phiếu nhập gõ nhầm | A | Có sẵn |
| 35 | “Trả ngay” mà chưa trả | A | `GARAGE_PAY_NOW_BECOMES_OVERDUE` |

## Cách đổi lựa chọn

1. Mở file `.env` của máy chạy phần mềm, thêm dòng có tên ở cột "Đổi ở đâu" với giá trị theo bảng dưới. Không ghi gì thì dùng giá trị đầu tiên trong bảng.
2. Chạy `php artisan config:cache` (hoặc khởi động lại phần mềm).
3. Sửa lại cột "Đang chọn" ở bảng trên, để lần sau người khác biết gara đang chạy kiểu nào.

| Câu | Giá trị |
| --- | --- |
| 1 | `order` = B (cả lệnh), `line` = A (từng ô). Mức % ở `GARAGE_ADVISOR_MAX_DISCOUNT` |
| 2 | `warn` = B (nhắc), `block` = A (chặn) |
| 3 | `false` = A, `true` = B |
| 4 | `false` = A, `true` = B |
| 5 | `true` = A, `false` = B |
| 6 | Nút "Hủy phiếu" chỉ chủ gara thấy. Bỏ thì sửa `CreditNotePolicy::void()` |
| 7 | Bộ lọc ngày và nút "Xuất Excel" |
| 8 | `labor` = A chỉ tiền công, `all` = A cả phụ tùng, `manual` = B |
| 9 | `false` = A, `true` = B |
| 13 | `true` = B, `false` = A |
| 14 | `refund` = B (tháng hoàn tiền), `delivery` = A (tháng giao xe). Dùng chung cho lãi gộp và KPI cố vấn |
| 15 | `payment` = B (ngày thu), `invoice` = A (ngày lập hóa đơn) |
| 16 | `50000` = A, `0` = B (không hỏi) |
| 17 | `true` = A, `false` = B |
| 18 | `notes` = A (ghi chú và hồ sơ bảo hiểm), `none` = B |
| 19 | `true` = A, `false` = B |
| 20 | `true` = A, `false` = B |
| 21 | `true` = B, `false` = A |
| 22 | `service` = A (thay nhớt), `visit` = B (vào xưởng) |
| 23 | `BD-5K,BD-20K,BD-40K` = A. Bỏ `BD-40K` = B. Gara đặt mã khác thì ghi mã của mình |
| 24 | `false` = B, `true` = A |
| 25 | `false` = A, `true` = B |
| 26 | `false` = B, `true` = A |
| 27 | `false` = A, `true` = B |
| 28 | `false` = A, `true` = B |
| 29 | Cách B chưa làm; muốn dùng phải sửa `PayrollService` |
| 30 | `original` = A (người làm lần đầu), `redo` = B (người sửa lại) |
| 31 | Công tắc "Đang làm việc" trong hồ sơ nhân viên |
| 32 | Nút "Chốt đơn" trên đơn mua nhập một phần |
| 33 | `warn` = A, `block` = B |
| 34 | Nút "Hủy phiếu" chỉ chủ gara thấy. Bỏ thì sửa `GoodsReceiptPolicy::cancel()` |
| 35 | `true` = A, `false` = B |

Trong code, các lựa chọn này nằm ở `config/garage.php`, mục `policies`, có ghi số câu. Test của từng câu ở `tests/Feature/BusinessDecisionsTest.php`.

## Khi cập nhật từ bản cũ

- Chạy `php artisan migrate`. Ngày thu tiền của hóa đơn cũ được dựng lại từ sổ quỹ, sao kê và phiếu hoàn tiền; khoản không có dấu vết thì tính vào ngày lập hóa đơn.
- Báo cáo các tháng cũ sẽ đổi số, vì "Chi phí nhỏ" ở Sổ quỹ nay tự cộng vào chi phí. Khoản nào trước đây đã ghi tay lần nữa ở "Chi phí vận hành" thì xóa đi, nếu không bị tính hai lần.
- Thẻ bảo hành đã làm lại và giao xe từ trước sẽ trở lại còn hiệu lực nếu chưa hết hạn.
- Lệnh sửa chữa lập trước khi cập nhật giữ nguyên giảm giá cố vấn đã nhập; chỉ lệnh mới tự trừ chiết khấu hợp đồng.

## Năm câu dễ mất tiền nhất

Năm chỗ này có thể làm gara mất tiền hoặc ghi sai nợ ngay trong ngày thường:

- **Câu 1:** cố vấn giảm giá chồng nhiều lần, vượt xa mức 10%.
- **Câu 2:** giao xe xong mới nhớ chưa lập hóa đơn, lúc đó hết nút để lập.
- **Câu 3:** cố vấn hạ giá bán phụ tùng xuống dưới giá vốn.
- **Câu 4:** cố vấn tự nâng hạn mức nợ cho khách.
- **Câu 33:** nhập trùng hóa đơn nhà cung cấp, nợ bị ghi hai lần.

## Bán hàng, giảm giá, thu tiền

### Câu 1. Cố vấn giảm giá chồng ba lần (LSC-C12)

Gara cho cố vấn giảm tối đa 10%. Anh Bình làm máy, tiền công 5.000.000 đ. Cố vấn hạ đơn giá 10%, giảm tiếp 10% ở dòng đó, rồi giảm thêm 10% cho cả đơn. Từng ô đều đúng luật nên máy cho lưu. Anh Bình chỉ trả 3.645.000 đ, tức là được giảm 27,1%.

- **A.** 10% tính cho từng ô (cách cũ).
- **B.** 10% tính cho cả lệnh. Giảm quá 500.000 đ là máy chặn, phải nhờ chủ gara.

**Đề xuất: B.** Đúng với ý “tối đa 10%” hơn.

### Câu 2. Xe đã giao mà chưa có hóa đơn (LSC-C33)

Cuối giờ chiều, khách quen vội lấy xe và hẹn mai chuyển khoản. Cố vấn bấm “Hoàn thành & Bàn giao”. Máy cho giao luôn, không nhắc là chưa lập hóa đơn. Sáng hôm sau mở lại lệnh thì không còn nút lập hóa đơn. Tiền sửa xe không nằm trong doanh thu, cũng không nằm trong công nợ.

- **A.** Chặn: chưa có hóa đơn thì không giao được xe.
- **B.** Máy nhắc, vẫn cho giao, và lập được hóa đơn sau.

**Đề xuất: B.** Khách quen và khách công ty vẫn lấy được xe, mà khoản nợ không bị bỏ sót.

### Câu 3. Cố vấn hạ giá bán xuống dưới giá vốn (PT-C16)

Một phụ tùng nhập 150.000 đ, bán 250.000 đ. Khách kèo nài, cố vấn không giảm trên lệnh vì bị chặn ở 10%. Người này vào màn Phụ tùng, sửa giá bán còn 100.000 đ rồi bán như giá thường. Gara lỗ 50.000 đ mỗi cái. Không ai được báo, chỉ có một dòng trong nhật ký.

- **A.** Chỉ chủ gara sửa được giá bán.
- **B.** Cố vấn vẫn sửa được (cách cũ).

**Đề xuất: A.** Nếu không, mức chặn 10% trên lệnh không còn tác dụng.

### Câu 4. Cố vấn tự nâng hạn mức nợ cho khách (KH-C13)

Một công ty vận tải được nợ tối đa 5.000.000 đ và đang nợ 4.800.000 đ. Xe tiếp theo sửa hết 3.000.000 đ, muốn nợ thêm. Máy chặn đúng. Cố vấn mở hồ sơ khách, sửa hạn mức thành 20.000.000 đ, rồi cho nợ bình thường.

- **A.** Chỉ chủ gara sửa được hạn mức nợ.
- **B.** Cố vấn vẫn sửa được (cách cũ).

**Đề xuất: A.** Người bị chặn không nên là người tự gỡ chặn.

### Câu 5. Tiền trong két thiếu giữa hai ca (SQ-C13)

Tối qua đóng ca, đếm két được 1.226.000 đ. Sáng nay người khác mở ca, đếm được 500.000 đ và nhập đúng số đó. Máy nhận luôn, không nhắc số tối qua. Thiếu 726.000 đ mà không ai để ý, đến khi hỏi lại thì khó biết mất lúc nào.

- **A.** Hộp mở ca hiện số tiền ca trước. Nhập khác thì máy cảnh báo và hỏi lý do.
- **B.** Giữ cách cũ, vì tối nào chủ gara cũng rút bớt tiền.

**Đề xuất: A.** Nếu chủ gara có rút tiền thì ghi lý do là “chủ rút”.

### Câu 6. Gõ thừa một số 0 trên phiếu hoàn tiền (DCG-C08)

Khách được bớt 100.000 đ. Người lập phiếu điều chỉnh giảm gõ nhầm 1.000.000 đ rồi xác nhận. Phiếu này không sửa và không hủy được. Hóa đơn của khách bị giảm thừa 900.000 đ mãi.

- **A.** Chủ gara hủy được phiếu và phải ghi lý do. Hóa đơn và ca quỹ trở lại như cũ.
- **B.** Giữ cách cũ.

**Đề xuất: A.** Nếu hàng trả lại kho đã xuất cho xe khác thì không cho hủy.

### Câu 7. Cuối tháng cần biết đã hoàn bao nhiêu tiền (DCG-C09)

Ngày 31, kế toán hỏi tháng này hoàn cho khách tổng cộng bao nhiêu. Màn phiếu điều chỉnh giảm không lọc được theo tháng và không xuất được Excel. Người làm phải dò từng phiếu và cộng tay.

- **A.** Thêm bộ lọc theo ngày và nút “Xuất Excel”.
- **B.** Không cần, mỗi tháng chỉ có vài phiếu.

**Đề xuất: A.**

### Câu 8. Hợp đồng ghi giảm 10% nhưng máy không tự trừ (HDX-C09)

Gara ký với công ty taxi, giảm 10% mỗi lần sửa. Một xe vào làm hết 10.000.000 đ, gồm 4.000.000 đ tiền công và 6.000.000 đ phụ tùng. Cố vấn mới không biết có hợp đồng nên lập hóa đơn đủ 10.000.000 đ. Công ty gọi lên phàn nàn.

- **A.** Máy tự trừ khi lập lệnh cho công ty có hợp đồng. Trừ tiền công thì giảm 400.000 đ, trừ cả phụ tùng thì giảm 1.000.000 đ.
- **B.** Cố vấn tự nhớ và tự nhập (cách cũ).

**Đề xuất: A, chỉ trừ tiền công.** Nếu hợp đồng của gara ghi giảm cả phụ tùng thì chọn theo hợp đồng.

### Câu 9. Một công ty có hai hợp đồng cùng lúc (HDX-C07)

Hợp đồng cũ cho công ty nợ 20.000.000 đ, còn hạn tới tháng 6. Tháng 3 gara ký bản mới, chỉ cho nợ 10.000.000 đ, mà quên tắt bản cũ. Danh sách ghi cả hai đều “Đang hiệu lực”. Nhân viên tưởng công ty còn được nợ 20.000.000 đ, trong khi máy chặn ở 10.000.000 đ theo bản lập sau.

- **A.** Không cho lưu hai hợp đồng chồng ngày. Muốn ký bản mới thì phải kết thúc bản cũ trước.
- **B.** Vẫn cho lưu, bản sau tự thay bản trước.

**Đề xuất: A.** Nhìn danh sách là biết ngay bản nào đang dùng.

## Thuế và báo cáo

Câu 10, 11 và 12 liên quan tới khai thuế, nên hỏi kế toán trước khi chọn.

### Câu 10. Hoàn tiền sau khi đã xuất hóa đơn điện tử (HD-C16)

Chị Lan sửa xe 486.000 đ, gara đã xuất hóa đơn điện tử đúng số đó. Hôm sau chị than phiền, gara hoàn lại 100.000 đ. Máy cho hoàn, không nhắc gì. Thực thu còn 386.000 đ, nhưng hóa đơn đã báo thuế vẫn là 486.000 đ.

- **A.** Chặn: phải hủy hóa đơn điện tử trước rồi mới hoàn tiền.
- **B.** Cho hoàn ngay, máy nhắc kế toán lập hóa đơn điều chỉnh.

**Đề xuất: hỏi kế toán.** Cách B đỡ bắt khách chờ hơn.

### Câu 11. Hóa đơn điện tử đã hủy còn tính thuế không (VAT-C14)

Hóa đơn 756.000 đ, trong đó VAT 56.000 đ, bị ghi sai tên công ty. Kế toán hủy để xuất lại nhưng đến cuối tháng chưa xuất. Báo cáo VAT tháng đó vẫn cộng 56.000 đ vào thuế đầu ra.

- **A.** Vẫn cộng, vì xe đã sửa xong và sẽ xuất hóa đơn khác.
- **B.** Bỏ ra khỏi báo cáo cho tới khi xuất lại.

**Đề xuất: hỏi kế toán.**

### Câu 12. Hoàn nửa tiền thì VAT có giảm không (VAT-C15)

Khách trả 1.080.000 đ, trong đó VAT 80.000 đ. Sau đó gara hoàn lại 540.000 đ. Báo cáo VAT vẫn ghi thuế đầu ra đủ 80.000 đ, chỉ có thêm một dòng nhắc về số tiền đã hoàn.

- **A.** Giữ 80.000 đ, chờ kế toán lập hóa đơn điều chỉnh (cách cũ).
- **B.** Máy tự trừ 40.000 đ. Chọn cách này thì cho biết trừ vào tháng lập hóa đơn hay tháng hoàn tiền.

**Đề xuất: hỏi kế toán.** Khai thừa thì đóng thuế nhiều hơn, khai thiếu thì bị phạt.

### Câu 13. Tiền mua đồ lặt vặt không vào chi phí tháng (TNL-C16)

Mỗi ngày thu ngân lấy khoảng 50.000 đ trong két mua nước, giẻ lau, và ghi vào Sổ quỹ là “Chi phí nhỏ”. Một tháng 26 ngày là 1.300.000 đ. Báo cáo lãi lỗ không có số này, nên lợi nhuận cao hơn thật, trừ khi có người ghi lại lần nữa ở “Chi phí vận hành”.

- **A.** Giữ cách cũ, ai chi thì ghi thêm một lần nữa.
- **B.** Máy tự cộng “Chi phí nhỏ” vào chi phí tháng, và thôi ghi tay.

**Đề xuất: B.** Khi đổi, nhân viên phải ngưng ghi tay, nếu không sẽ tính hai lần.

### Câu 14. Hoàn tiền thì lãi của tháng nào giảm (TNL-C17)

Xe giao tháng 11, khách trả 1.080.000 đ. Sang tháng 12 gara hoàn 540.000 đ, tức 500.000 đ chưa gồm VAT. Hiện báo cáo lãi không trừ khoản này ở tháng nào cả, chỉ ghi ở một ô riêng.

- **A.** Trừ vào tháng 11. Đúng với chiếc xe đó, nhưng số tháng 11 đã xem sẽ thay đổi.
- **B.** Trừ vào tháng 12. Số tháng 11 giữ nguyên.

**Đề xuất: B.** Tháng đã chốt thì không nên đổi nữa. KPI cố vấn đang trừ theo cách A, nên chọn B thì sẽ đổi KPI cho khớp.

### Câu 15. Khách trả nợ cũ, hôm nay có tính doanh thu không (BDK-C14)

Ngày 22 khách sửa xe, còn nợ 700.000 đ. Ngày 30 khách tới trả đủ. Cuối ngày chủ gara so ô “Doanh thu hôm nay” với tiền trong két và tài khoản thì lệch đúng 700.000 đ. Máy ghi số tiền đó cho ngày 22, là ngày lập hóa đơn.

- **A.** Tính theo ngày lập hóa đơn (cách cũ).
- **B.** Tính theo ngày thu tiền: hôm nay cầm được bao nhiêu thì ghi bấy nhiêu.

**Đề xuất: B.** Dễ đối chiếu cuối ngày. Cách này phải lưu thêm ngày của từng lần thu, nên cần cập nhật cơ sở dữ liệu.

## Tiếp nhận và xưởng

### Câu 16. Gõ dư một số 0 ở số km (TNN-C16)

Xe chạy 150.000 km, cố vấn đang vội gõ thành 1.500.000. Máy nhận luôn. Ba tháng sau xe quay lại với 155.000 km. Máy báo “nhỏ hơn lần trước” và không cho tiếp nhận, khách đứng chờ mà không ai hiểu vì sao.

- **A.** Số km tăng bất thường thì máy hỏi lại trước khi lưu.
- **B.** Giữ cách cũ.

**Đề xuất: A,** hỏi lại khi tăng quá 50.000 km so với lần trước. Gara muốn mức khác thì ghi rõ.

### Câu 17. Hẹn giao xe vào một ngày đã qua (TNN-C19)

Cố vấn định hẹn khách ngày 15 tháng sau nhưng bấm nhầm sang ngày 15 của năm trước. Máy vẫn nhận. Xe vừa vào xưởng đã bị bảng điều phối đếm là xe trễ hẹn.

- **A.** Chặn, bắt chọn giờ từ bây giờ trở đi.
- **B.** Giữ cách cũ, nếu gara có lúc nhập bù lệnh cũ.

**Đề xuất: A.**

### Câu 18. Xe đã giao rồi còn sửa được gì trên lệnh (LSC-C15)

Xe giao từ tháng 2. Nay cố vấn mở lại lệnh cũ để ghi thêm một câu chẩn đoán. Máy báo lỗi số km và không cho lưu, vì xe đã chạy thêm. Trong khi đó ô “Xe” lại vẫn đổi được. Lỡ tay chọn xe khác thì lịch sử sửa chữa và bảo hành của cả hai xe đều sai.

- **A.** Khóa lệnh đã giao, chỉ cho sửa ghi chú.
- **B.** Khóa hết, không sửa được gì.

**Đề xuất: A.**

### Câu 19. Trượt tay trên bảng điều phối (BDP-C05)

Xe mới vào, chưa ai báo giá cho khách. Quản đốc kéo thẻ trên máy tính bảng, trượt tay thả vào cột “KCS & Chờ giao xe”. Máy hiểu là khách đã đồng ý giá, giữ phụ tùng trong kho, và cho lập hóa đơn. Không có câu hỏi nào hiện ra.

- **A.** Máy hỏi “Khách đã đồng ý báo giá chưa?” trước khi chuyển. Kéo ngược để hủy duyệt cũng hỏi.
- **B.** Giữ cách cũ, kéo là xong.

**Đề xuất: A.** Kéo giữa các cột không đụng tới báo giá thì vẫn không hỏi.

### Câu 20. Đồ chưa về mà kéo xe về cột đang sửa (BDP-C07)

Xe chờ củ đề, kho còn 0 cái. Có người kéo thẻ từ “Chờ phụ tùng” về “Đang sửa chữa”. Máy báo thành công và bỏ nhãn “Chờ đồ”. Người mua hàng nhìn bảng tưởng đủ đồ nên không đặt, còn thợ đứng chờ.

- **A.** Máy cảnh báo “kho vẫn thiếu củ đề”, nhưng vẫn cho kéo.
- **B.** Giữ cách cũ, để người kéo tự quyết.

**Đề xuất: A.** Có khi đồ mua ngoài đã về mà chưa nhập kho, nên không chặn hẳn.

## Bảo hành và bảo dưỡng

### Câu 21. Món vừa bảo hành lại hỏng tiếp (TBH-C14)

Anh Bình thay má phanh, bảo hành 6 tháng. Tháng đầu má phanh kêu, gara làm lại miễn phí. Tháng thứ tư lại kêu. Anh đem xe tới thì máy báo thẻ đã dùng rồi, dù còn 2 tháng mới hết hạn.

- **A.** Mỗi thẻ chỉ bảo hành một lần (cách cũ).
- **B.** Sau khi giao xe bảo hành, thẻ dùng tiếp được tới đúng hạn cũ.

**Đề xuất: B.** Khách được hứa 6 tháng thì vẫn đủ 6 tháng, gara không phải kéo dài thêm.

### Câu 22. Ba tháng bảo dưỡng tính từ lúc nào (CSK-C17)

Xe thay nhớt cách đây 100 ngày. Cách đây 30 ngày xe có ghé vá lốp. Khách gọi hỏi tới hạn thay nhớt chưa. Người mở màn “Chăm sóc khách” nói tới hạn rồi, người mở màn “Xe” lại nói bình thường.

- **A.** Tính từ lần thay nhớt gần nhất: xe này đã tới hạn.
- **B.** Tính từ lần vào xưởng gần nhất: còn khoảng 2 tháng nữa.

**Đề xuất: A.** Vá lốp không làm nhớt mới lại.

### Câu 23. Bảo dưỡng 40.000 km không được tính là bảo dưỡng (DV-C08)

Khách tự mang nhớt tới, gara chỉ làm công bảo dưỡng lớn 40.000 km (mã BD-40K). Lệnh chỉ có tiền công, không có dòng nhớt nào, nên máy không coi đó là một lần bảo dưỡng. Khách mới làm xong vẫn có thể bị nhắn tin nhắc bảo dưỡng quá sớm.

- **A.** Tính cả BD-40K là đã bảo dưỡng.
- **B.** Giữ cách cũ, chỉ tính BD-5K, BD-20K hoặc khi lệnh có dòng nhớt.

**Đề xuất: A.**

## Tin nhắn và quyền xem

### Câu 24. Khách không đồng ý nhận tin mà vẫn có tin (CSK-C18)

Chị Lan nói đừng nhắn Zalo, nên hồ sơ của chị để tắt ô “Đồng ý nhận tin Zalo/SMS”. Chị đặt lịch cho ngày mai. Máy vẫn tạo tin nhắc lịch, và sau đó vẫn gửi tin báo đã nhận tiền, tin hóa đơn điện tử. Tin nhắc bảo dưỡng thì máy chặn đúng.

- **A.** Chặn hết, chưa đồng ý thì không gửi tin nào.
- **B.** Vẫn gửi ba loại tin này vì khách đang làm việc với gara. Sửa lại câu ghi chú trong hồ sơ cho đúng.

**Đề xuất: B.** Ba tin này là việc của chính khách, không phải quảng cáo. Nếu gara sợ khách phiền thì chọn A.

### Câu 25. Thợ xem được số điện thoại của mọi khách (XE-C13)

Thợ Nam sắp nghỉ để mở tiệm riêng. Nam mở từng hồ sơ xe trên điện thoại và chép lại tên, số điện thoại khách. Máy không chặn, vì hồ sơ xe hiện số cho mọi nhân viên.

- **A.** Ẩn số điện thoại với thợ.
- **B.** Giữ cách cũ, vì thợ có lúc cần gọi khách.

**Đề xuất: A.** Cần gọi khách thì nhờ cố vấn.

### Câu 26. Thợ đọc được lời chê của khách (DGK-C08)

Khách chấm 2 sao và viết “thợ làm ẩu, để dơ ghế”. Mọi thợ mở màn “Đánh giá KH” đều đọc được, thấy cả tên khách và biển số. Báo cáo NPS cũng có danh sách này nhưng lại chặn thợ.

- **A.** Cho thợ xem để rút kinh nghiệm.
- **B.** Chỉ chủ gara và cố vấn xem.

**Đề xuất: B.** Chủ gara nói riêng với thợ thì dễ nghe hơn, và hai màn giống nhau.

### Câu 27. Cố vấn thấy gara đang nợ nhà cung cấp bao nhiêu (CNN-C15)

Gara đã giấu giá nhập với cố vấn ở ba màn mua hàng. Nhưng cố vấn mở “Công nợ NCC” thì thấy đủ tiền nợ từng nhà cung cấp, và xuất được ra Excel.

- **A.** Cố vấn không vào được màn này.
- **B.** Vẫn cho xem, nếu cố vấn là người đi trả tiền.

**Đề xuất: A.**

## Nhân viên và lương

### Câu 28. Xe phải làm lại mà KPI cố vấn lại đẹp lên (KPI-C04)

Trong tháng, một cố vấn báo giá 4 xe, 3 khách đồng ý, tỷ lệ duyệt là 75%. Có thêm một xe quay lại bảo hành, lệnh 0 đ. Máy tính luôn lệnh đó là một báo giá khách đã duyệt, thành 4 trên 5, tức 80%. Càng nhiều xe phải làm lại thì tỷ lệ càng cao.

- **A.** Không tính lệnh bảo hành vào tỷ lệ duyệt.
- **B.** Giữ cách cũ.

**Đề xuất: A.**

### Câu 29. Gara hoàn tiền cho khách, thợ có bị trừ khoán không (LK-C12)

Thợ Nam hưởng 30% trên tiền công 450.000 đ, được 135.000 đ. Khách trả 486.000 đ rồi chê, gara hoàn 200.000 đ. Bảng lương của Nam vẫn 135.000 đ. Khi gara giảm giá cả đơn cho khách, tiền khoán cũng không giảm.

- **A.** Giữ nguyên. Nếu lỗi do thợ thì chủ gara tự ghi vào ô “Khấu trừ”.
- **B.** Máy tự trừ theo tỷ lệ tiền còn giữ, Nam còn khoảng 79.000 đ.

**Đề xuất: A.** Giảm giá thường là quyết định của gara, không phải lỗi của thợ.

### Câu 30. Cột “Làm lại” ghi nhầm người (LK-C13)

Thợ Nam làm phanh, xe quay lại vì phanh kêu. Thợ Tú làm lại giúp, không có tiền khoán. Cuối tháng cột “Làm lại (BH)” ghi Nam 0, Tú 1 bằng chữ đỏ. Chủ gara nhìn bảng dễ trách nhầm Tú.

- **A.** Đếm cho người làm hỏng: Nam 1, Tú 0.
- **B.** Đếm cho người sửa lại, để biết ai đã làm giúp không công.

**Đề xuất: A.**

### Câu 31. Nhân viên nghỉ việc mà tên vẫn còn đó (NV-C15)

Thợ Nam nghỉ từ tháng trước. Không xóa được Nam vì đã có tên trên lệnh cũ, và như vậy là đúng. Chủ gara phải đổi mật khẩu để Nam không vào được. Nhưng khi giao việc, tên Nam vẫn hiện trong danh sách chọn thợ, và tài khoản vẫn nhận thông báo.

- **A.** Thêm công tắc “Đang làm việc”. Tắt đi thì không đăng nhập được, không hiện khi chọn thợ, còn tên trên lệnh cũ vẫn giữ.
- **B.** Tiếp tục đổi mật khẩu như cách cũ.

**Đề xuất: A.** Cách này cần cập nhật cơ sở dữ liệu.

## Mua hàng

### Câu 32. Nhà cung cấp giao thiếu rồi báo hết hàng (DMH-C10)

Gara đặt 4 cái, nhà cung cấp giao 3 rồi báo hết hàng, không giao nốt. Đơn nằm mãi ở “Nhập một phần” và không hủy được. Máy vẫn tưởng 1 cái đang trên đường về, nên khi đề xuất nhập hàng thì luôn đề xuất thiếu 1 cái.

- **A.** Thêm nút “Chốt đơn”: phần chưa giao coi như bỏ.
- **B.** Giữ cách cũ.

**Đề xuất: A.**

### Câu 33. Nhập một hóa đơn hai lần (PNK-C10)

Buổi sáng, nhân viên nhập hóa đơn MT-101 trị giá 5.000.000 đ. Buổi chiều, người khác thấy tờ hóa đơn trên bàn, tưởng chưa nhập nên nhập lại. Máy không báo gì. Kho thừa hàng trên sổ, còn nợ nhà cung cấp thành 10.000.000 đ.

- **A.** Máy cảnh báo “số hóa đơn này đã nhập”, nhưng vẫn cho lưu.
- **B.** Chặn hẳn, trừ khi nhập tiếp cho cùng một đơn mua.

**Đề xuất: A.** Có khi một hóa đơn giao làm nhiều đợt, trùng số là đúng.

### Câu 34. Phiếu nhập kho gõ nhầm số lượng (PNK-C16)

Hàng về 10 cái, giá 100.000 đ. Người nhập gõ thành 100 cái rồi lưu. Kho dư 90 cái trên sổ, nợ nhà cung cấp ghi 10.000.000 đ thay vì 1.000.000 đ. Phiếu không sửa và không hủy được, phải chỉnh tay ở chỗ khác.

- **A.** Chủ gara hủy được phiếu khi chưa trả tiền. Máy tự trừ lại kho và xóa khoản nợ.
- **B.** Giữ cách cũ.

**Đề xuất: A.**

### Câu 35. Hàng mua trả ngay mà quên trả (CNN-C11)

Gara mua của một tiệm không cho nợ, hạn ghi là “Trả ngay”. Người đi mua quên trả, đã 40 ngày. Lọc “Quá hạn thanh toán” không thấy khoản này, vì máy coi “Trả ngay” là không có hạn. Đến khi tiệm gọi đòi thì gara mới biết.

- **A.** Tính quá hạn từ ngày hôm sau ngày hóa đơn.
- **B.** Giữ cách cũ.

**Đề xuất: A.**
