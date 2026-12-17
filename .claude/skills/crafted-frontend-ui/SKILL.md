---
name: crafted-frontend-ui
description: >
  Design and code distinctive, production-grade frontend interfaces for the gra_o_to garage app that
  avoid generic AI-generated aesthetics. Use whenever asked to build, design, style or refactor a web
  page, landing page, dashboard, UI component, Blade view, CSS, Tailwind, HTML or React/Vue interface —
  including "thiết kế lại", "làm đẹp giao diện", "sửa UI", "trang công khai", "trang đặt lịch",
  custom Filament pages (Bảng điều phối xe, Việc của tôi…) — and when no design system is specified so
  colors, typography and layout must be decided. Covers aesthetic direction, a 60-30-10 palette,
  Vietnamese-safe typography, non-generic layout, micro-details and the gra_o_to specifics
  (Trung Nghĩa brand tokens, Filament boundaries, 390/1440 verification).
---

# Crafted Frontend UI

Thiết kế và lập trình giao diện frontend có bản sắc riêng, đạt chuẩn studio thiết kế và frontend chuyên
nghiệp, loại bỏ hoàn toàn cảm giác "AI-generated" đại trà.

## When to use

- Khi được yêu cầu tạo trang web, landing page, dashboard, web app hoặc UI component (HTML/CSS, Blade,
  Tailwind, React, Vue, Next.js).
- Khi cần refactor, nâng cấp thẩm mỹ, hoặc sửa lỗi giao diện trông thiếu chuyên nghiệp.
- Khi người dùng không chỉ định sẵn design system và phải tự quyết định màu sắc, typography, layout.
- Trong gra_o_to: **đọc mục "gra_o_to specifics" trước** — dự án đã có nhận diện và ranh giới riêng.

## Steps

### 1. Xác định hướng thẩm mỹ (Aesthetic Direction) trước khi code

Trước dòng code đầu tiên, chọn một phong cách rõ ràng phù hợp ngữ cảnh sản phẩm, thay vì giao diện mặc định:

- **Editorial / Magazine:** nền giấy ấm (warm off-white), serif kết hợp sans-serif, lưới bất đối xứng,
  đường kẻ mảnh (hairline borders).
- **Swiss / Brutalist Minimal:** tương phản cao, lưới nghiêm ngặt, sans-serif hình học, điểm nhấn đơn sắc sắc nét.
- **Tactile / Organic:** bảng màu đất (earth tones), tương phản mềm, bo góc có chủ đích, khoảng thở rộng.
- **Precision Dark / Industrial:** nền đen sâu (true black hoặc charcoal ấm, không dùng slate xanh mặc định),
  monospace cho số liệu, viền 1px tinh tế.

Ghi hướng đã chọn trong một câu ở phần trả lời để người dùng biết vì sao giao diện trông như vậy.

### 2. Bảng màu có chủ đích (Curated Color Palette)

Tránh màu mặc định của framework (Tailwind `indigo-600`, `purple-500`, `slate-900`). Luôn định nghĩa
**CSS variables** theo quy tắc 60-30-10:

- **60% Surface (nền):** nền có sắc độ tinh tế (VD `#F7F5F0` warm paper, `#0C0C0E` obsidian) thay vì trắng
  tinh `#FFFFFF` hoặc xám xanh `#0F172A`.
- **30% Content & subtle borders:** chữ tương phản dễ chịu (VD `#1A1918` thay vì `#000000`), border 1px độ mờ
  thấp thay vì drop shadow dày.
- **10% Accent:** chỉ một màu nhấn đặc trưng (VD vermilion `#D94E28`, forest `#1E4D3B`, cobalt `#1B49C8`) cho
  CTA chính và trạng thái active.

### 3. Typography và rhythm

Typography là yếu tố dễ lộ "mùi AI" nhất. Luôn thiết lập hệ thống chữ rõ ràng:

- **Font có cá tính:** cặp Display (tiêu đề) + Body (nội dung) từ Google Fonts, hợp phong cách.
  Không dùng mặc định `Inter`/`Roboto` cho mọi thứ.
  **Bắt buộc với tiếng Việt:** font phải có subset **Vietnamese** (xem trang font trên Google Fonts, mục
  "Language support"). Nhiều cặp phổ biến KHÔNG có: Instrument Serif, Syne… sẽ rơi dấu sang font dự phòng
  và vỡ chữ. Một số font có tiếng Việt hay dùng: Be Vietnam Pro, Plus Jakarta Sans, Lexend, Montserrat,
  Space Grotesk, Lora, Noto Serif, Playfair Display — vẫn kiểm tra lại subset trước khi dùng.
  Kiểm tra thực tế bằng chuỗi có dấu chồng: "Đặt lịch sửa xe — Ưu đãi, bảo dưỡng, Trung Nghĩa".
- **Letter-spacing:** H1/H2 dùng tracking âm (`-0.02em` đến `-0.04em`). Nhãn nhỏ / uppercase dùng tracking
  dương (`+0.06em` đến `+0.12em`). Tiếng Việt có dấu chồng: đừng ép âm quá `-0.04em` và giữ line-height
  tiêu đề ≥ `1.05` để dấu không chạm dòng trên.
- **Line-height:** tiêu đề lớn `1.05`–`1.15`; body `1.55`–`1.7`, độ rộng dòng tối đa `60ch`–`70ch`.
- **Type scale:** tương phản rõ giữa H1, H2 và body (tỉ lệ tối thiểu 1.25x–1.5x).

### 4. Bố cục (Layout) và khoảng trắng

- **Phá vỡ sự đơn điệu:** không xếp mọi nội dung vào 3 cột card giống hệt nhau (icon tròn ở trên). Kết hợp
  bento grid, 2 cột lệch (VD 40/60), hoặc danh sách có đường kẻ ngang.
- **Khoảng cách nhất quán:** thang 4px/8px. Padding giữa các section tối thiểu `80px`–`120px` trên desktop.
- **Giảm "hộp trong hộp":** không bọc mọi thành phần trong card khác màu nền + viền dày + `shadow-lg`.
  Dùng khoảng trắng và đường kẻ mảnh để phân tách.

### 5. Chi tiết hoàn thiện (Micro-details)

- Hover/focus tinh tế: chuyển màu nhẹ, dịch 1–2px, transition `150ms`–`200ms ease-out`; luôn có
  `:focus-visible` rõ ràng; tôn trọng `prefers-reduced-motion`.
- Responsive tốt trên mobile và desktop, không vỡ chữ hay tràn ngang.
- Độ tương phản chữ/nền đạt WCAG AA trở lên (chữ thường ≥ 4.5:1).

## Gotchas

- **Tránh "AI slop" kinh điển:** gradient tím-xanh (`from-indigo-500 to-purple-600`), lạm dụng glassmorphism
  (`backdrop-blur`), `rounded-2xl` + `shadow-xl` cho mọi card.
- **Không nhồi icon:** không gắn emoji hoặc icon nền tròn màu vào mọi tiêu đề nhỏ hay mọi dòng danh sách.
- **Không dùng nội dung giả:** viết copy tự nhiên theo ngữ cảnh sản phẩm, không "Lorem ipsum" hay khẩu hiệu
  chung chung ("Revolutionize your workflow").
- **Không bịa dữ liệu thật:** không tự tạo đánh giá khách hàng, số liệu ("1000+ xe"), bảng giá, địa chỉ,
  hotline, giờ mở cửa. Chỉ hiển thị khi có trong cấu hình/DB; không có thì ẩn phần đó.
- **Ảnh:** không có ảnh thật thì dùng minh họa có quyền sử dụng (hoặc SVG tự vẽ) và ghi rõ "Hình minh họa",
  không giới thiệu đó là ảnh của gara. Tải ảnh từ ngoài về cần hỏi người dùng trước.

## gra_o_to specifics

- **Hai thế giới giao diện:**
  1. **Trang công khai** (`resources/views/public/*`: trang chủ `/`, đặt lịch `/dat-lich`, báo giá, theo dõi,
     đánh giá): áp dụng đầy đủ skill này. Dùng chung `public/css/public-site.css` và partial
     `resources/views/public/partials/` (head, header, footer).
  2. **Panel quản trị Filament** (`/admin`): theo theme Filament, không viết lại giao diện theo phong cách
     riêng. Chỉ áp dụng nguyên tắc (tương phản, khoảng trắng, không nhồi icon, bố cục điện thoại) cho các
     trang Blade tự viết trong panel (`resources/views/filament/pages/*`) và dùng
     `App\Filament\Support\PhoneTable` + `resources/views/filament/phone-table-styles.blade.php` cho bảng.
- **Nhận diện Trung Nghĩa (trang công khai)** — token đã có trong `public-site.css`, dùng lại, đừng tạo màu mới:
  - Surface 60%: ivory `--ivory #faf6ef`, `--ivory-2 #f2ebe0`; trắng chỉ cho mặt phẳng nhập liệu.
  - Content 30%: `--charcoal #23201e`, `--ink #2b2623`, `--muted #6b625c`, đường kẻ `--line #e4dbcf`.
  - Accent 10%: đỏ `--red #b3121f` (hover `--red-dark #8c0d18`) cho CTA chính, trạng thái active, chữ
    "Trung Nghĩa" trắng trên nền đỏ (wordmark — không dùng logo hình cũ).
  - Font: **Be Vietnam Pro** (có tiếng Việt). Muốn thêm font Display khác thì phải có subset Vietnamese.
- **Không đổi nghiệp vụ khi làm giao diện:** giữ route, controller, validation, tên trường form, `@csrf`,
  `old()`, `@error`, flash `success`/`error`. Thông báo lỗi mặc định có tên trường kỹ thuật
  ("scheduled start") thì đổi cách hiển thị trong view, không sửa validation.
- **Cấu hình chưa có thật:** `config('garage.address')` / `hotline` đang là giá trị mẫu — không hiển thị.
  `public_hours`, `public_maps_url` chỉ hiển thị khi có trong `.env`.
- **Kiểm tra trước khi báo xong:** xem trong Browser pane (preview `gara-web`) ở **390px** và **1440px**:
  không tràn ngang, CTA chính thấy được trên điện thoại, focus nhìn thấy, console không lỗi. Thử luồng thật
  (VD trang chủ → form → lỗi → thành công). Trang công khai: chạy
  `php artisan test --filter=PublicLinksRegressionTest`; trang trong panel: chạy test liên quan.
- **Gửi form thử trên local:** kiểm tra `services.telegram_booking` trống trước khi bấm gửi (tránh gửi tin
  thật), và xoá bản ghi thử tạo ra sau khi kiểm tra.
- **File tạm:** đặt ở `D:\claude-tmp\gra_o_to\` (ổ C: hay đầy).

## Checklist trước khi giao

- [ ] Đã chọn và nêu hướng thẩm mỹ.
- [ ] Màu đi qua CSS variables, đúng 60-30-10, chỉ một accent.
- [ ] Font có tiếng Việt; tiêu đề tracking âm, nhãn uppercase tracking dương; body 1.55–1.7, ≤ 70ch.
- [ ] Không có lưới 3 card giống hệt nhau, không hộp-trong-hộp, không icon tròn ở mọi tiêu đề.
- [ ] Không gradient tím-xanh, không lạm dụng `backdrop-blur`, không `shadow-xl` khắp nơi.
- [ ] Không bịa đánh giá, số liệu, giá, địa chỉ, hotline.
- [ ] Hover/focus 150–200ms, `:focus-visible`, `prefers-reduced-motion`.
- [ ] 390px và 1440px đã xem thật, không tràn ngang, tương phản AA.
