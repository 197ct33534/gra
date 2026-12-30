<x-filament-panels::page>
    @php
        $stats = $this->getStats();
        $trend = $this->getTrend();
        $entries = $this->getFeedbackEntries();
        $tz = (string) config('garage.timezone');
    @endphp

    <style>
        .nps-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin: 12px 0; }
        .nps-stat { border: 1px solid var(--gv-line); border-radius: 10px; padding: 12px; }
        .nps-stat .lbl { font-size: 12px; opacity: .7; }
        .nps-stat .val { font-size: 22px; font-weight: 700; margin-top: 4px; }
        .nps-bar { display: flex; gap: 6px; align-items: flex-end; height: 120px; margin-top: 16px; }
        .nps-col { flex: 1; text-align: center; }
        .nps-col .fill { background: var(--gv-pick); border-radius: 6px 6px 0 0; min-height: 4px; }
        .nps-toolbar { display: flex; gap: 12px; align-items: center; justify-content: space-between; flex-wrap: wrap; }
        .nps-filter { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .nps-table { width: 100%; border-collapse: collapse; font-size: 14px; font-variant-numeric: tabular-nums; }
        .nps-table th, .nps-table td { padding: 8px 10px; border-bottom: 1px solid var(--gv-line); text-align: left; }
        .nps-table .num { text-align: right; white-space: nowrap; }
        @media (max-width: 767px) { .nps-table th, .nps-table td { padding: 8px 4px; } }
        .nps-muted { opacity: .65; font-size: 12px; }
    </style>

    <div class="nps-toolbar report-filter">
        <div class="nps-filter">
            <label for="nps-month" style="font-weight:600">Tháng</label>
            <x-filament::input.wrapper style="min-width:160px">
                <x-filament::input.select id="nps-month" wire:model.live="month">
                    @foreach (\App\Filament\Pages\NpsReport::monthOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <span class="nps-muted">Tính theo ngày khách gửi phản hồi; có thể bao gồm xe bàn giao tháng trước mới đánh giá trong tháng này.</span>
        </div>
        @include('filament.pages.report-actions')
    </div>

    <div class="nps-grid">
        <div class="nps-stat"><div class="lbl">Số đánh giá</div><div class="val">{{ $stats['count'] }}</div></div>
        <div class="nps-stat"><div class="lbl">Điểm TB</div><div class="val">{{ \App\Filament\Pages\NpsReport::display($stats['avg'], $stats['count'], 2) }}</div></div>
        <div class="nps-stat"><div class="lbl">NPS*</div><div class="val">{{ \App\Filament\Pages\NpsReport::display($stats['nps'], $stats['count'], 1) }}</div></div>
        <div class="nps-stat"><div class="lbl">5★ / ≤2★</div><div class="val">{{ $stats['promoters'] }} / {{ $stats['detractors'] }}</div></div>
    </div>

    @php
        $max = max(1, max($stats['distribution']));
    @endphp
    <div class="nps-bar">
        @foreach ($stats['distribution'] as $score => $qty)
            <div class="nps-col">
                <div class="fill" style="height: {{ (int) round(($qty / $max) * 100) }}px"></div>
                <div style="font-size:12px;margin-top:4px">{{ $score }}★</div>
                <div style="font-weight:600">{{ $qty }}</div>
            </div>
        @endforeach
    </div>
    <p class="nps-muted" style="margin-top:12px">* NPS gần đúng thang 1–5: (5★ − ≤2★) / tổng × 100.</p>

    <x-filament::section icon="heroicon-o-arrow-trending-up" class="mt-6">
        <x-slot name="heading">Xu hướng NPS 6 tháng gần nhất</x-slot>
        <div class="report-scroll">
            <table class="nps-table">
                <thead>
                <tr>
                    <th>Tháng</th>
                    <th class="num">Số đánh giá</th>
                    <th class="num">Điểm TB</th>
                    <th class="num hide-phone">5★ / ≤2★</th>
                    <th class="num">NPS</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($trend as $point)
                    <tr style="{{ $point['month'] === $month ? 'font-weight:700' : '' }}">
                        <td>{{ $point['label'] }}</td>
                        <td class="num">{{ $point['count'] }}</td>
                        <td class="num">{{ \App\Filament\Pages\NpsReport::display($point['avg'], $point['count'], 2) }}</td>
                        <td class="num hide-phone">{{ $point['promoters'] }} / {{ $point['detractors'] }}</td>
                        <td class="num">{{ \App\Filament\Pages\NpsReport::display($point['nps'], $point['count'], 1) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-chat-bubble-bottom-center-text" class="mt-6">
        <x-slot name="heading">Chi tiết đánh giá trong tháng ({{ $entries->count() }})</x-slot>
        <div class="report-scroll">
            <table class="nps-table">
                <thead>
                <tr>
                    <th>Ngày phản hồi</th>
                    <th class="hide-phone">Bàn giao</th>
                    <th>Xe / Lệnh</th>
                    <th class="hide-phone">Cố vấn</th>
                    <th class="num">Điểm</th>
                    <th class="hide-phone">Nhận xét</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($entries as $order)
                    @php
                        $feedbackMonth = $order->feedback_at?->timezone($tz)->format('Y-m');
                        $deliveredMonth = $order->delivered_at?->timezone($tz)->format('Y-m');
                        $crossMonth = $deliveredMonth !== null && $deliveredMonth !== $feedbackMonth;
                    @endphp
                    <tr>
                        <td>{{ $order->feedback_at?->timezone($tz)->format('d/m/Y H:i') }}</td>
                        <td class="hide-phone">
                            {{ $order->delivered_at?->timezone($tz)->format('d/m/Y') ?? '—' }}
                            @if ($crossMonth)
                                <div class="nps-muted">Giao tháng trước</div>
                            @endif
                        </td>
                        <td>
                            <div style="font-weight:600">{{ $order->vehicle?->license_plate }} · {{ $order->code }}</div>
                            <div class="nps-muted">{{ $order->customer?->name }}</div>
                            {{-- Điện thoại: cột Nhận xét bị ẩn nên ghi ở đây. --}}
                            @if (filled($order->feedback_comment))
                                <div class="phone-only" style="min-width:0;overflow-wrap:anywhere">“{{ $order->feedback_comment }}”</div>
                            @endif
                        </td>
                        <td class="hide-phone">{{ $order->serviceAdvisor?->name ?? '—' }}</td>
                        <td class="num" style="font-weight:700">{{ $order->feedback_score }}★</td>
                        <td class="hide-phone">{{ $order->feedback_comment ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="nps-muted">Chưa có đánh giá nào trong tháng này.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
