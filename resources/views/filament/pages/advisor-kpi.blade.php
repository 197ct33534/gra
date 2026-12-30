<x-filament-panels::page>
    @php
        $rows = $this->getRows();
        $totalDelivered = collect($rows)->sum('delivered');
        $totalFeedback = collect($rows)->sum('feedback_count');
    @endphp

    <style>
        .ak-table { width: 100%; border-collapse: collapse; font-size: 14px; font-variant-numeric: tabular-nums; }
        .ak-table th, .ak-table td { padding: 8px 10px; border-bottom: 1px solid var(--gv-line); text-align: left; }
        .ak-table .num { text-align: right; white-space: nowrap; }
        .ak-toolbar { display: flex; gap: 12px; align-items: center; justify-content: space-between; flex-wrap: wrap; margin-bottom: 12px; }
        .ak-filter { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .ak-muted { opacity: .65; font-size: 12px; }
    </style>

    <div class="ak-toolbar report-filter">
        <div class="ak-filter">
            <label for="ak-month" style="font-weight:600">Tháng</label>
            <x-filament::input.wrapper style="min-width:160px">
                <x-filament::input.select id="ak-month" wire:model.live="month">
                    @foreach (\App\Filament\Pages\AdvisorKpi::monthOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <span class="ak-muted">
                Tỷ lệ duyệt = Đã duyệt / Đã báo giá theo tháng tạo lệnh{{ config('garage.policies.warranty_in_approval_rate') ? '' : ', không tính lệnh bảo hành' }}. Doanh thu &amp; điểm TB ({{ $totalFeedback }} đánh giá / {{ $totalDelivered }} xe giao) tính theo ngày bàn giao xe, doanh thu gồm VAT và đã trừ tiền hoàn cho khách (trừ vào {{ config('garage.policies.refund_month') === 'delivery' ? 'tháng giao xe' : 'tháng hoàn tiền' }}); Báo cáo NPS tính theo ngày khách gửi phản hồi.
            </span>
        </div>
        @include('filament.pages.report-actions')
    </div>

    <x-filament::section>
        {{-- Điện thoại (< 768px): chỉ giữ Cố vấn · Tỷ lệ duyệt · Doanh thu; cột khác có class hide-phone. --}}
        <div style="overflow-x:auto">
            <table class="ak-table">
                <thead>
                <tr>
                    <th>Cố vấn</th>
                    <th class="num hide-phone">RO tạo</th>
                    <th class="num hide-phone">Đã báo giá</th>
                    <th class="num hide-phone">Đã duyệt</th>
                    <th class="num">Tỷ lệ duyệt</th>
                    <th class="num hide-phone">Đã bàn giao</th>
                    <th class="num">Doanh thu</th>
                    <th class="num hide-phone">Điểm TB</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>
                            <div style="font-weight:600">{{ $row['advisor']->name }}</div>
                            <div class="ak-muted hide-phone">{{ $row['advisor']->email }}</div>
                        </td>
                        <td class="num hide-phone">{{ $row['ros'] }}</td>
                        <td class="num hide-phone">{{ $row['quoted'] }}</td>
                        <td class="num hide-phone">{{ $row['approved'] }}</td>
                        <td class="num">{{ number_format($row['conversion'], 1, ',', '.') }}%</td>
                        <td class="num hide-phone">{{ $row['delivered'] }}</td>
                        <td class="num">{{ \App\Filament\Pages\AdvisorKpi::money($row['revenue']) }}</td>
                        <td class="num hide-phone">
                            @if ($row['avg_feedback'] !== null)
                                {{ number_format($row['avg_feedback'], 2, ',', '.') }}
                                <span class="ak-muted">({{ $row['feedback_count'] }})</span>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="ak-muted">Chưa có cố vấn.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
