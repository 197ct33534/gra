@php
    $services = $garage['public_services'];

    // Thành công: controller gửi "Đã gửi lịch hẹn LH-…. Gara sẽ gọi xác nhận sớm." — tách mã để làm nổi bật.
    $success = session('success');
    $bookingCode = null;
    if (is_string($success) && preg_match('/lịch hẹn\s+(\S+)\.(\s|$)/u', $success, $m)) {
        $bookingCode = $m[1];
    }

    // Dịch vụ chọn sẵn: dữ liệu khách vừa nhập, hoặc nhóm dịch vụ bấm từ trang chủ (?dich-vu=…).
    $fromHome = request()->query('dich-vu');
    $selectedService = (string) old('service', is_string($fromHome) && array_key_exists($fromHome, $services) ? $fromHome : '');

    $garageTitle = \App\Support\Showroom::title($garage['name']);
    $site = \App\Support\Showroom::data();
    $book = $success ? route('public.booking.create') : '#booking-form';

    $fieldLabels = [
        'name' => 'Họ tên',
        'phone' => 'Số điện thoại',
        'license_plate' => 'Biển số xe',
        'service' => 'Dịch vụ',
        'scheduled_start' => 'Thời gian mong muốn',
        'customer_request' => 'Ghi chú',
    ];
    // Thông báo lỗi chuẩn của Laravel chèn tên trường kỹ thuật ("scheduled start"): hiển thị bằng nhãn tiếng Việt.
    $errorText = fn (string $key, string $message): string => str_replace(
        str_replace('_', ' ', $key),
        mb_strtolower($fieldLabels[$key] ?? $key),
        $message,
    );
    $fieldIds = [
        'name' => 'f-name',
        'phone' => 'f-phone',
        'license_plate' => 'f-plate',
        'service' => 'f-service',
        'scheduled_start' => 'f-time',
        'customer_request' => 'f-note',
    ];
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    @include('public.partials.head')
    <title>Đặt lịch sửa xe — {{ $garageTitle }}</title>
    <meta name="description" content="Gửi yêu cầu đặt lịch bảo dưỡng, sửa chữa hoặc đồng sơn tại {{ $garageTitle }}. Gara sẽ gọi lại xác nhận giờ hẹn.">
    <meta name="robots" content="noindex">
</head>
<body>
    @include('public.partials.header')

    <main>
        <section class="booking-hero">
            <div class="wrap">
                <a class="back-link" href="{{ url('/') }}"><span aria-hidden="true">←</span> Về trang chủ</a>
                <h1>Đặt lịch sửa xe</h1>
                @if ($success)
                    <p>Yêu cầu của bạn đã đến gara. Gara sẽ gọi lại để xác nhận giờ hẹn với bạn.</p>
                @else
                    <p>Điền thông tin bên dưới và gửi yêu cầu. Gara sẽ gọi lại để xác nhận giờ hẹn với bạn.</p>
                @endif
            </div>
        </section>

        <div class="wrap booking-grid">
            <div>
                @if ($success)
                    {{-- Trạng thái gửi thành công --}}
                    <section class="success" role="status" aria-live="polite">
                        <div class="success-top">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg>
                            Đã gửi yêu cầu đặt lịch
                        </div>
                        <div class="success-body">
                            <h2>Cảm ơn bạn! Gara sẽ gọi lại để xác nhận giờ hẹn.</h2>

                            @if ($bookingCode)
                                <div class="code-box">
                                    <span class="label">Mã lịch hẹn của bạn</span>
                                    <span class="code" id="booking-code">{{ $bookingCode }}</span>
                                    <button type="button" data-copy="{{ $bookingCode }}">Sao chép mã</button>
                                </div>
                            @else
                                <p style="margin: 0">{{ $success }}</p>
                            @endif

                            <ol>
                                <li>Giữ điện thoại bên mình, gara sẽ gọi đến số bạn vừa nhập.</li>
                                <li>Khi gọi lại hoặc đến gara, đọc mã lịch hẹn để tra cứu nhanh.</li>
                                <li>Giờ hẹn chỉ chính thức sau khi gara xác nhận qua điện thoại.</li>
                            </ol>

                            <div class="success-actions">
                                <a class="btn btn-primary" href="{{ route('public.booking.create') }}">Đặt thêm một lịch khác</a>
                                <a class="btn btn-ghost" href="{{ url('/') }}">Về trang chủ</a>
                            </div>
                        </div>
                    </section>
                @else
                    {{-- Lỗi từ hệ thống (VD trùng lịch, chưa sẵn sàng nhận lịch) --}}
                    @if (session('error'))
                        <div class="alert alert-error" role="alert">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 7v6M12 17h.01"/></svg>
                            <div>
                                <strong>Chưa gửi được yêu cầu</strong>
                                <p>{{ session('error') }}</p>
                            </div>
                        </div>
                    @endif

                    {{-- Lỗi nhập liệu: tóm tắt ở đầu, chi tiết cạnh từng trường --}}
                    @if ($errors->any())
                        <div class="alert alert-error" role="alert" id="error-summary" tabindex="-1">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 7v6M12 17h.01"/></svg>
                            <div>
                                <strong>Vui lòng kiểm tra lại {{ count($errors->keys()) }} mục bên dưới</strong>
                                <ul>
                                    @foreach ($errors->keys() as $key)
                                        <li><a href="#{{ $fieldIds[$key] ?? 'booking-form' }}">{{ $fieldLabels[$key] ?? $key }}</a>: {{ $errorText($key, $errors->first($key)) }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif

                    <form class="panel" id="booking-form" method="post" action="{{ route('public.booking.store') }}">
                        @csrf
                        <div class="form-grid">
                            <div class="field @error('name') has-error @enderror">
                                <label for="f-name">Họ tên <span class="req" aria-hidden="true">*</span></label>
                                <input class="input" id="f-name" name="name" value="{{ old('name') }}" required maxlength="255"
                                       autocomplete="name" placeholder="Nguyễn Văn A"
                                       @error('name') aria-invalid="true" aria-describedby="e-name" @enderror>
                                @error('name') <p class="field-error" id="e-name">@include('public.partials.error-icon') {{ $errorText('name', $message) }}</p> @enderror
                            </div>

                            <div class="field @error('phone') has-error @enderror">
                                <label for="f-phone">Số điện thoại <span class="req" aria-hidden="true">*</span></label>
                                <input class="input" id="f-phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" required maxlength="20"
                                       autocomplete="tel" placeholder="0901 234 567"
                                       aria-describedby="h-phone @error('phone') e-phone @enderror"
                                       @error('phone') aria-invalid="true" @enderror>
                                <p class="hint" id="h-phone">Gara gọi số này để xác nhận lịch.</p>
                                @error('phone') <p class="field-error" id="e-phone">@include('public.partials.error-icon') {{ $errorText('phone', $message) }}</p> @enderror
                            </div>

                            <div class="field @error('license_plate') has-error @enderror">
                                <label for="f-plate">Biển số xe <span class="req" aria-hidden="true">*</span></label>
                                <input class="input plate" id="f-plate" name="license_plate" value="{{ old('license_plate') }}" required maxlength="20"
                                       autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="51K-123.45"
                                       @error('license_plate') aria-invalid="true" aria-describedby="e-plate" @enderror>
                                @error('license_plate') <p class="field-error" id="e-plate">@include('public.partials.error-icon') {{ $errorText('license_plate', $message) }}</p> @enderror
                            </div>

                            <div class="field @error('scheduled_start') has-error @enderror">
                                <label for="f-time">Thời gian mong muốn <span class="req" aria-hidden="true">*</span></label>
                                <input class="input" id="f-time" name="scheduled_start" type="datetime-local" value="{{ old('scheduled_start') }}" required
                                       aria-describedby="h-time @error('scheduled_start') e-time @enderror"
                                       @error('scheduled_start') aria-invalid="true" @enderror>
                                <div>
                                    <p class="hint" id="booking-date-warning" aria-live="polite"></p>
                                    <p class="hint" id="h-time">Gara sẽ gọi lại nếu cần đổi sang giờ khác.</p>
                                </div>
                                @error('scheduled_start') <p class="field-error" id="e-time">@include('public.partials.error-icon') {{ $errorText('scheduled_start', $message) }}</p> @enderror
                            </div>

                            <fieldset class="field field-full @error('service') has-error @enderror" id="f-service"
                                      @error('service') aria-describedby="e-service" @enderror>
                                <legend>Dịch vụ</legend>
                                <div class="choice-list">
                                    @foreach ($services as $key => $name)
                                        <label class="choice">
                                            <input type="radio" name="service" value="{{ $key }}" @checked($selectedService === (string) $key)>
                                            <span><b>{{ $name }}
                                                @php($item = $site['services'][$key])
                                                @if (filled($item['price']))<small>Từ {{ $item['price'] }}</small>@endif
                                                @if (filled($item['duration']))<small>Dự kiến · {{ $item['duration'] }}</small>@endif
                                            </b></span>
                                        </label>
                                    @endforeach
                                    <label class="choice">
                                        <input type="radio" name="service" value="" @checked($selectedService === '')>
                                        <span>Chưa rõ / dịch vụ khác</span>
                                    </label>
                                </div>
                                <p class="hint">Gara xác nhận chi phí khi gọi lại.</p>
                                @error('service') <p class="field-error" id="e-service">@include('public.partials.error-icon') {{ $errorText('service', $message) }}</p> @enderror
                            </fieldset>

                            <div class="field field-full @error('customer_request') has-error @enderror">
                                <label for="f-note">Ghi chú <span style="font-weight: 500; color: var(--muted)">(không bắt buộc)</span></label>
                                <textarea class="textarea" id="f-note" name="customer_request" rows="3" maxlength="1000"
                                          placeholder="VD: Bảo dưỡng mốc 10.000 km, máy kêu khi đề nổ…"
                                          @error('customer_request') aria-invalid="true" aria-describedby="e-note" @enderror>{{ old('customer_request') }}</textarea>
                                @error('customer_request') <p class="field-error" id="e-note">@include('public.partials.error-icon') {{ $errorText('customer_request', $message) }}</p> @enderror
                            </div>
                        </div>

                        <div class="form-actions">
                            <button class="btn btn-primary btn-block" type="submit">
                                Gửi yêu cầu đặt lịch <span class="arrow" aria-hidden="true">→</span>
                            </button>
                            <p>Mục có dấu <span style="color: var(--red)">*</span> là bắt buộc. Gara sẽ gọi xác nhận trước khi chốt giờ hẹn.</p>
                            <p>Họ tên, số điện thoại và biển số chỉ dùng để gara liên hệ về lịch hẹn này.</p>
                        </div>
                    </form>
                @endif
            </div>

            <aside class="aside" aria-label="Sau khi gửi yêu cầu">
                <div class="aside-card">
                    <h2>Sau khi bạn gửi</h2>
                    <ol class="aside-steps">
                        <li><div><strong>Nhận mã lịch hẹn</strong><span>Mã hiện ngay trên màn hình khi gửi thành công.</span></div></li>
                        <li><div><strong>Gara gọi xác nhận</strong><span>Chốt giờ hẹn và hỏi thêm về tình trạng xe nếu cần.</span></div></li>
                        <li><div><strong>Mang xe đến gara</strong><span>Đến đúng giờ đã hẹn để xe được tiếp nhận.</span></div></li>
                    </ol>
                </div>
                @if ($site['has_contact'])
                <div class="aside-info">
                    <h2>Liên hệ {{ $garage['name'] }}</h2>
                    @include('public.partials.contact-info')
                </div>
                @endif
            </aside>
        </div>
    </main>

    @include('public.partials.footer')

    <script>
        // Mốc giờ hẹn tính theo phút từ 00:00. Đổi giờ mở cửa ở config/garage.php, mục appointments.
        const minutes = hhmm => hhmm.split(':').reduce((h, m) => h * 60 + Number(m), 0);
        const firstSlot = minutes(@js(config('garage.appointments.booking_from')));
        const lastSlot = minutes(@js(config('garage.appointments.booking_to')));
        const start = document.getElementById('f-time');
        if (start) {
            const dateWarning = document.getElementById('booking-date-warning');
            const garageDay = new Intl.DateTimeFormat('sv-SE', {timeZone: @js(config('garage.timezone'))});
            const [isoDay, hour] = start.value.split('T');
            const date = document.createElement('input');
            // Giờ hẹn: danh sách khung 30 phút dạng 24 giờ (tránh ô giờ AM/PM theo máy người dùng).
            const time = document.createElement('select');
            start.type = 'hidden';
            start.removeAttribute('id');
            date.id = 'f-time';
            date.placeholder = 'dd/mm/yyyy';
            date.inputMode = 'numeric';
            date.maxLength = 10;
            date.value = isoDay.split('-').reverse().join('/');
            time.setAttribute('aria-label', 'Giờ hẹn');
            time.add(new Option('Chọn giờ', ''));
            for (let m = firstSlot; m <= lastSlot; m += 30) {
                const hhmm = String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
                time.add(new Option(hhmm, hhmm));
            }
            time.value = [...time.options].some(o => o.value === hour) ? hour : '';
            const pair = document.createElement('div');
            pair.className = 'date-pair';
            start.after(pair);
            for (const input of [date, time]) {
                input.className = 'input';
                input.required = true;
                input.setAttribute('aria-describedby', start.getAttribute('aria-describedby'));
                pair.append(input);
                input.addEventListener('input', syncTime);
                input.addEventListener('change', syncTime);
            }
            date.setAttribute('aria-describedby', date.getAttribute('aria-describedby') + ' booking-date-warning');
            function syncTime(event) {
                if (event?.target === date && event.inputType !== 'deleteContentBackward') {
                    date.value = date.value.replace(/\D/g, '').slice(0, 8).replace(/^(\d{2})(\d)/, '$1/$2').replace(/^(\d{2}\/\d{2})(\d)/, '$1/$2');
                }
                const iso = date.value.split('/').reverse().join('-');
                const parsed = new Date(iso + 'T00:00:00Z');
                const valid = !isNaN(parsed) && parsed.toISOString().slice(0, 10) === iso;
                date.setCustomValidity(valid ? '' : 'Nhập ngày hợp lệ theo dạng dd/mm/yyyy.');
                start.value = valid && time.value ? iso + 'T' + time.value : '';
                const warning = valid && iso < garageDay.format(new Date()) ? 'Ngày này đã qua, vui lòng chọn ngày khác.' : '';
                if (dateWarning.textContent !== warning) dateWarning.textContent = warning;
            }
            syncTime();
            @if (\App\Support\PublicTheme::current() === 'velocity')
                @include('public.themes.velocity.shortcuts')
            @endif
            start.form.addEventListener('submit', () => syncTime());
            start.form.addEventListener('invalid', event => {
                const input = event.target;
                if (input.validity.valueMissing) {
                    input.setCustomValidity('Vui lòng điền thông tin này.');
                    input.addEventListener('input', () => {
                        input.setCustomValidity('');
                        syncTime();
                    }, {once: true});
                }
            }, true);
        }
        // Sao chép mã lịch hẹn.
        document.querySelectorAll('[data-copy]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!navigator.clipboard) return;
                navigator.clipboard.writeText(btn.dataset.copy).then(function () {
                    btn.textContent = 'Đã sao chép';
                    setTimeout(function () { btn.textContent = 'Sao chép mã'; }, 2000);
                });
            });
        });
        // Có lỗi nhập liệu: đưa người dùng tới ô tóm tắt lỗi.
        var summary = document.getElementById('error-summary');
        if (summary) { summary.focus(); }
    </script>
</body>
</html>
