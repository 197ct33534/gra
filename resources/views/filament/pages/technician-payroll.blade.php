<x-filament-panels::page>
    @php($report = $this->getReport())

    <style>
        .pr-table { width: 100%; border-collapse: collapse; font-size: 14px; font-variant-numeric: tabular-nums; }
        .pr-table th { text-align: left; font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--gv-line); white-space: nowrap; }
        .pr-table td { padding: 8px 10px; border-bottom: 1px solid var(--gv-line); vertical-align: top; }
        .pr-table .num { text-align: right; white-space: nowrap; }
        .pr-table tfoot td { font-weight: 700; border-top: 2px solid var(--gv-line); }
        .pr-wrap { overflow-x: auto; }
        /* Cột tên không bị các cột số ép còn mỗi dòng một chữ. */
        .pr-staff { min-width: 180px; }
        .pr-staff-table > * > tr > th, .pr-staff-table > * > tr > td { padding-left: 7px; padding-right: 7px; }
        .pr-table.pr-staff-table > thead > tr > th { white-space: normal; vertical-align: bottom; }
        /* Bảng rộng hơn màn hình thì cột Tổng nhận vẫn đứng yên ở mép phải. */
        .pr-staff-table > * > tr > :last-child { position: sticky; right: 0; background: var(--gv-panel); }
        @media (max-width: 767px) { .pr-staff { min-width: 110px; } .pr-staff-table > * > tr > th, .pr-staff-table > * > tr > td { padding-left: 4px; padding-right: 4px; } }
        .pr-muted { opacity: .65; font-size: 12px; }
        .pr-payout { font-weight: 700; color: color-mix(in srgb, var(--gv-ok) 80%, var(--gv-ink)); }
        @media (min-width: 768px) { .pr-mobile-time { display: none; } }
        .pr-detail summary { cursor: pointer; font-size: 13px; opacity: .8; margin-top: 4px; }
        .pr-detail table { margin-top: 6px; font-size: 13px; }
        .pr-toolbar { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; justify-content: space-between; }
        .pr-filter { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .pr-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; }
        .pr-stat { border: 1px solid var(--gv-line); border-radius: 10px; padding: 12px; }
        .pr-stat .lbl { font-size: 12px; opacity: .7; }
        .pr-stat .val { font-size: 18px; font-weight: 700; margin-top: 4px; }
    </style>

    <div class="pr-toolbar report-filter">
        <div class="pr-filter">
            <label for="pr-month" style="font-weight: 600;">Kỳ lương</label>
            <x-filament::input.wrapper style="min-width: 200px;">
                <x-filament::input.select id="pr-month" wire:model.live="month">
                    @foreach (\App\Filament\Pages\TechnicianPayroll::monthOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <span class="pr-muted">Khoán tính trên xe bàn giao trong tháng (mặc định {{ \App\Services\PayrollService::defaultRate() }}% tiền công). Tổng thực nhận = Lương cứng + Phụ cấp + Tiền khoán − Khấu trừ.</span>
        </div>
        @include('filament.pages.report-actions')
    </div>

    <div class="pr-grid">
        <div class="pr-stat"><div class="lbl">Tổng lương cứng</div><div class="val">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total_base_salary']) }}</div></div>
        <div class="pr-stat"><div class="lbl">Tổng phụ cấp</div><div class="val">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total_allowances']) }}</div></div>
        <div class="pr-stat"><div class="lbl">Tổng lương khoán</div><div class="val">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total']) }}</div></div>
        <div class="pr-stat"><div class="lbl">Tổng khấu trừ</div><div class="val">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total_deductions']) }}</div></div>
        <div class="pr-stat"><div class="lbl">Tổng quỹ lương thực nhận</div><div class="val pr-payout">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total_payroll']) }}</div></div>
    </div>

    <x-filament::section icon="heroicon-o-banknotes">
        <x-slot name="heading">Lương khoán thợ — tổng {{ \App\Filament\Pages\TechnicianPayroll::money($report['total']) }}</x-slot>
        {{-- Điện thoại (< 768px): chỉ giữ Thợ · Tiền khoán · Tổng nhận; cột khác có class hide-phone. --}}
        <div class="pr-wrap">
            <table class="pr-table pr-staff-table">
                <thead>
                    <tr>
                        <th>Thợ</th>
                        <th class="num hide-phone">Hạng mục</th>
                        <th class="num hide-phone">Số xe</th>
                        <th class="num hide-phone">Tiền công</th>
                        <th class="num hide-phone">Giờ chuẩn</th>
                        <th class="num hide-phone">Giờ thực tế</th>
                        <th class="num hide-phone">Làm lại (BH)</th>
                        <th class="num">Tiền khoán</th>
                        <th class="num hide-phone">Lương cứng</th>
                        <th class="num hide-phone">Phụ cấp</th>
                        <th class="num hide-phone">Khấu trừ</th>
                        <th class="num">Tổng nhận</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['technicians'] as $row)
                        <tr>
                            <td class="pr-staff">
                                <div style="font-weight: 600;">{{ $row['technician']->name }}</div>
                                <div class="pr-muted">Hưởng {{ rtrim(rtrim(number_format($row['rate'], 2, ',', '.'), '0'), ',') }}% tiền công</div>
                                <div class="pr-muted pr-mobile-time">Thực tế {{ \App\Services\TimeClockService::formatMinutes($row['actual_minutes'] ?? 0) }}</div>
                                {{-- Nút nằm dưới tên, không thành cột riêng: cột cuối bị đẩy khỏi màn hình trên điện thoại. --}}
                                <div class="report-edit" style="margin-top: 6px;">
                                    <x-filament::button
                                        size="xs"
                                        color="gray"
                                        icon="heroicon-o-pencil-square"
                                        wire:click="mountAction('editAdjustment', { technician_id: {{ $row['technician']->id }} })"
                                    >
                                        Chỉnh
                                    </x-filament::button>
                                </div>
                                @if (! empty($report['details'][$row['technician']->id]))
                                    <details class="pr-detail">
                                        <summary>Xem {{ count($report['details'][$row['technician']->id]) }} hạng mục</summary>
                                        <table class="pr-table">
                                            @foreach ($report['details'][$row['technician']->id] as $line)
                                                <tr>
                                                    <td class="hide-phone">{{ $line['date'] }}</td>
                                                    <td>{{ $line['code'] }}<div class="pr-muted">{{ $line['plate'] }}</div></td>
                                                    <td>{{ $line['job'] }}</td>
                                                    <td class="num hide-phone">{{ $line['labor'] }}</td>
                                                    <td class="num">{{ $line['payout'] }} <span class="pr-muted">{{ $line['estimated'] }}</span></td>
                                                </tr>
                                            @endforeach
                                        </table>
                                    </details>
                                @endif
                            </td>
                            <td class="num hide-phone">{{ $row['jobs'] }}</td>
                            <td class="num hide-phone">{{ $row['cars'] }}</td>
                            <td class="num hide-phone">{{ \App\Filament\Pages\TechnicianPayroll::money($row['labor']) }}</td>
                            <td class="num hide-phone">{{ \App\Services\TimeClockService::formatMinutes($row['minutes']) }}</td>
                            <td class="num hide-phone">{{ \App\Services\TimeClockService::formatMinutes($row['actual_minutes'] ?? 0) }}</td>
                            <td class="num hide-phone" style="{{ $row['redo'] > 0 ? 'color:var(--gv-danger);font-weight:700' : '' }}">{{ $row['redo'] }}</td>
                            <td class="num">{{ \App\Filament\Pages\TechnicianPayroll::money($row['payout']) }}</td>
                            <td class="num hide-phone">{{ \App\Filament\Pages\TechnicianPayroll::money($row['base_salary']) }}</td>
                            <td class="num hide-phone">{{ \App\Filament\Pages\TechnicianPayroll::money($row['allowances']) }}</td>
                            <td class="num hide-phone">{{ \App\Filament\Pages\TechnicianPayroll::money($row['deductions']) }}</td>
                            <td class="num pr-payout">{{ \App\Filament\Pages\TechnicianPayroll::money($row['total_pay']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="12" class="pr-muted">Chưa có kỹ thuật viên.</td></tr>
                    @endforelse
                </tbody>
                @if ($report['technicians'] !== [])
                    <tfoot>
                        <tr>
                            <td>Tổng cộng</td>
                            <td class="num hide-phone">{{ collect($report['technicians'])->sum('jobs') }}</td>
                            <td class="num hide-phone"></td>
                            <td class="num hide-phone">{{ \App\Filament\Pages\TechnicianPayroll::money(collect($report['technicians'])->sum('labor')) }}</td>
                            <td class="num hide-phone">{{ \App\Services\TimeClockService::formatMinutes(collect($report['technicians'])->sum('minutes')) }}</td>
                            <td class="num hide-phone">{{ \App\Services\TimeClockService::formatMinutes(collect($report['technicians'])->sum('actual_minutes')) }}</td>
                            <td class="num hide-phone">{{ collect($report['technicians'])->sum('redo') }}</td>
                            <td class="num">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total']) }}</td>
                            <td class="num hide-phone">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total_base_salary']) }}</td>
                            <td class="num hide-phone">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total_allowances']) }}</td>
                            <td class="num hide-phone">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total_deductions']) }}</td>
                            <td class="num pr-payout">{{ \App\Filament\Pages\TechnicianPayroll::money($report['total_payroll']) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-wrench-screwdriver">
        <x-slot name="heading">Năng suất cầu nâng</x-slot>
        {{-- Điện thoại: chỉ giữ Cầu · Xe đã giao · Tiền công. --}}
        <div class="pr-wrap">
            <table class="pr-table">
                <thead>
                    <tr>
                        <th>Cầu</th>
                        <th class="num">Xe đã giao</th>
                        <th class="num">Tiền công</th>
                        <th class="num hide-phone">Tiền phụ tùng</th>
                        <th class="num hide-phone">Xe nằm xưởng TB</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['lifts'] as $row)
                        <tr>
                            <td style="font-weight: 600;">{{ $row['lift'] }}</td>
                            <td class="num">{{ $row['cars'] }}</td>
                            <td class="num">{{ \App\Filament\Pages\TechnicianPayroll::money($row['labor']) }}</td>
                            <td class="num hide-phone">{{ \App\Filament\Pages\TechnicianPayroll::money($row['parts']) }}</td>
                            <td class="num hide-phone">{{ number_format($row['avg_hours'], 1, ',', '.') }} giờ</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="pr-muted">Chưa có xe bàn giao trong tháng.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-panels::page>
