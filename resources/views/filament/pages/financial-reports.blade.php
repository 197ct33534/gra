<x-filament-panels::page>
    @php($report = $this->getReport())
    @php($aging = $report['aging'])
    @php($ap = $report['ap'])
    @php($pnl = $report['pnl'])
    @php($expenses = $report['expenses'])

    <div class="fr-top-actions">
        @include('filament.pages.report-actions')
        <x-filament::button icon="heroicon-o-document-arrow-down" color="gray" wire:click="exportPdf">
            Xuất báo cáo PDF
        </x-filament::button>
    </div>

    <style>
        .fr-top-actions { display: flex; flex-wrap: wrap; gap: .65rem; align-items: center; }
        .fr-table { width: 100%; border-collapse: collapse; font-size: 14px; font-variant-numeric: tabular-nums; }
        .fr-table th, .fr-table td { padding: 8px 10px; border-bottom: 1px solid var(--gv-line); text-align: left; vertical-align: top; }
        .fr-table .num { text-align: right; white-space: nowrap; }
        .fr-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-bottom: 12px; }
        .fr-stat { border: 1px solid var(--gv-line); border-radius: 10px; padding: 12px; }
        .fr-stat .lbl { font-size: 12px; opacity: .7; }
        .fr-stat .val { font-size: 18px; font-weight: 700; margin-top: 4px; font-variant-numeric: tabular-nums; }
        .fr-toolbar { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-bottom: 12px; }
        .fr-net-pos { color: color-mix(in srgb, var(--gv-ok) 80%, var(--gv-ink)); }
        .fr-net-neg { color: var(--gv-danger); }
        @@media (max-width: 767px) {
            .fr-table { font-size: 13px; }
            .fr-table th, .fr-table td { padding: 8px 5px; }
            .fr-table .phone-only { min-width: 0; overflow-wrap: anywhere; }
        }
    </style>

    <x-filament::section icon="heroicon-o-clock">
        <x-slot name="heading">Tuổi nợ phải thu — tổng {{ \App\Filament\Pages\FinancialReports::money($aging['total']) }}</x-slot>
        <div class="fr-grid">
            @foreach ($aging['buckets'] as $bucket)
                <div class="fr-stat">
                    <div class="lbl">{{ $bucket['label'] }} ({{ $bucket['count'] }} HĐ)</div>
                    <div class="val">{{ \App\Filament\Pages\FinancialReports::money($bucket['amount']) }}</div>
                </div>
            @endforeach
        </div>
        <div class="report-scroll">
            <table class="fr-table">
                <thead>
                <tr>
                    {{-- Điện thoại (< 768px): ẩn số hóa đơn, giữ Khách / xe · Tuổi nợ · Còn phải thu. --}}
                    <th class="hide-phone">Hóa đơn</th>
                    <th>Khách / xe</th>
                    <th class="num">Tuổi nợ</th>
                    <th class="hide-phone">Hạn thanh toán</th>
                    <th class="num hide-phone">Quá hạn</th>
                    <th class="num">Còn phải thu</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($aging['rows'] as $row)
                    @php($due = $row['due_date'] ? \Illuminate\Support\Carbon::parse($row['due_date'])->format('d/m/Y') : null)
                    <tr>
                        <td class="hide-phone">{{ $row['invoice']->invoice_number }}</td>
                        <td>
                            {{ $row['invoice']->payer_name ?: ($row['invoice']->workOrder?->customer?->name ?? '—') }}
                            <div style="opacity:.65;font-size:12px">{{ $row['invoice']->workOrder?->vehicle?->license_plate }}</div>
                            <div class="phone-only">
                                {{ $row['invoice']->invoice_number }} · {{ $due ? 'Hạn '.$due : 'Chưa có hạn' }}
                                @if ($row['overdue_days'] > 0)<span class="fr-net-neg">· quá {{ $row['overdue_days'] }} ngày</span>@endif
                                <x-filament::link tag="button" wire:click="mountAction('editDueDate', { id: {{ $row['invoice']->id }} })">Sửa hạn</x-filament::link>
                            </div>
                        </td>
                        <td class="num">{{ $row['days'] }} ngày</td>
                        <td class="hide-phone">
                            {{ $due ?? '—' }}
                            <x-filament::link tag="button" class="print-hidden" wire:click="mountAction('editDueDate', { id: {{ $row['invoice']->id }} })">Sửa hạn</x-filament::link>
                        </td>
                        <td @class(['num hide-phone', 'fr-net-neg' => $row['overdue_days'] > 0])>{{ $row['overdue_days'] === null ? '—' : $row['overdue_days'].' ngày' }}</td>
                        <td class="num">{{ \App\Filament\Pages\FinancialReports::money($row['outstanding']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="opacity:.65">Không còn công nợ phải thu.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-truck">
        <x-slot name="heading">Tuổi nợ phải trả NCC — tổng {{ \App\Filament\Pages\FinancialReports::money($ap['total']) }}</x-slot>
        <div class="fr-grid">
            @foreach ($ap['buckets'] as $bucket)
                <div class="fr-stat">
                    <div class="lbl">{{ $bucket['label'] }} ({{ $bucket['count'] }} phiếu)</div>
                    <div class="val">{{ \App\Filament\Pages\FinancialReports::money($bucket['amount']) }}</div>
                </div>
            @endforeach
        </div>
        <div class="report-scroll">
            <table class="fr-table">
                <thead>
                <tr>
                    {{-- Điện thoại: ẩn số phiếu, giữ NCC · Tuổi nợ · Còn phải trả. --}}
                    <th class="hide-phone">Phiếu nợ</th>
                    <th>NCC</th>
                    <th class="num">Tuổi nợ</th>
                    <th class="hide-phone">Hạn thanh toán</th>
                    <th class="num hide-phone">Quá hạn</th>
                    <th class="num">Còn phải trả</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($ap['rows'] as $row)
                    @php($due = $row['due_date'] ? \Illuminate\Support\Carbon::parse($row['due_date'])->format('d/m/Y') : null)
                    <tr>
                        <td class="hide-phone">{{ $row['bill']->bill_number ?? ('#'.$row['bill']->id) }}</td>
                        <td>
                            {{ $row['bill']->supplier?->name ?? '—' }}
                            <div class="phone-only">
                                {{ $row['bill']->bill_number ?? ('#'.$row['bill']->id) }} · {{ $due ? 'Hạn '.$due : 'Chưa có hạn' }}
                                @if ($row['overdue_days'] > 0)<span class="fr-net-neg">· quá {{ $row['overdue_days'] }} ngày</span>@endif
                            </div>
                        </td>
                        <td class="num">{{ $row['days'] }} ngày</td>
                        <td class="hide-phone">{{ $due ?? '—' }}</td>
                        <td @class(['num hide-phone', 'fr-net-neg' => $row['overdue_days'] > 0])>{{ $row['overdue_days'] === null ? '—' : $row['overdue_days'].' ngày' }}</td>
                        <td class="num">{{ \App\Filament\Pages\FinancialReports::money($row['outstanding']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="opacity:.65">Không còn công nợ NCC.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-chart-bar">
        <x-slot name="heading">Lãi gộp & kết quả tháng (xe đã bàn giao)</x-slot>
        <div class="fr-toolbar report-filter">
            <label for="fr-month" style="font-weight:600">Tháng</label>
            <x-filament::input.wrapper style="min-width:160px">
                <x-filament::input.select id="fr-month" wire:model.live="month">
                    @foreach (\App\Filament\Pages\FinancialReports::monthOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <x-filament::button wire:click="exportSalesCsv" icon="heroicon-o-arrow-down-tray">
                CSV bán hàng
            </x-filament::button>
            <x-filament::button wire:click="exportPurchaseCsv" icon="heroicon-o-arrow-down-tray">
                CSV mua hàng
            </x-filament::button>
        </div>
        <div class="fr-grid">
            <div class="fr-stat"><div class="lbl">Số xe giao</div><div class="val">{{ $pnl['cars'] }}</div></div>
            <div class="fr-stat"><div class="lbl">Doanh thu lệnh sửa chữa (chưa gồm VAT)</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['delivered_revenue']) }}</div></div>
            <div class="fr-stat"><div class="lbl">Tiền công</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['delivered_labor']) }}</div></div>
            <div class="fr-stat"><div class="lbl">Tiền phụ tùng</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['delivered_parts']) }}</div></div>
            <div class="fr-stat"><div class="lbl">Giá vốn</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['delivered_cogs']) }}</div></div>
            <div class="fr-stat"><div class="lbl">Đã hoàn lại khách (chưa gồm VAT)</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['refunded']) }}</div></div>
            <div class="fr-stat"><div class="lbl">Lãi gộp (đã trừ tiền hoàn)</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['delivered_gross_profit']) }}</div></div>
            <div class="fr-stat"><div class="lbl">Chi phí lương</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['payroll_cost']) }}</div></div>
            <div class="fr-stat"><div class="lbl">Chi phí vận hành</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['operating_expenses']) }}</div></div>
            <div class="fr-stat">
                <div class="lbl">Lợi nhuận ròng ước tính</div>
                <div class="val {{ $pnl['net_profit'] >= 0 ? 'fr-net-pos' : 'fr-net-neg' }}">
                    {{ \App\Filament\Pages\FinancialReports::money($pnl['net_profit']) }}
                </div>
            </div>
            <div class="fr-stat"><div class="lbl">Hóa đơn lập trong tháng</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['invoice_billed']) }}</div></div>
            <div class="fr-stat"><div class="lbl">Đã thu trên hóa đơn lập trong tháng</div><div class="val">{{ \App\Filament\Pages\FinancialReports::money($pnl['invoice_collected']) }}</div></div>
        </div>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-receipt-percent">
        <x-slot name="heading">Chi phí vận hành — tổng {{ \App\Filament\Pages\FinancialReports::money($pnl['operating_expenses']) }}</x-slot>
        <x-slot name="description">Các khoản chi vận hành ghi nhận trong tháng (mặt bằng, điện nước, marketing, dụng cụ, khác). {{ config('garage.policies.petty_cash_in_expenses') ? '"Chi phí nhỏ" ở Sổ quỹ tự cộng vào đây, không ghi lại lần nữa.' : 'Khoản chi ghi ở Sổ quỹ không tự cộng vào đây.' }}</x-slot>

        <div class="fr-toolbar report-edit">
            <x-filament::button icon="heroicon-o-plus" wire:click="mountAction('addExpense')">
                Thêm chi phí vận hành
            </x-filament::button>
        </div>

        <div class="report-scroll">
            <table class="fr-table">
                <thead>
                <tr>
                    <th class="hide-phone">Ngày chi</th>
                    <th class="hide-phone">Nhóm chi phí</th>
                    <th>Nội dung</th>
                    <th class="hide-phone">Chi nhánh</th>
                    <th class="num">Số tiền</th>
                    <th class="hide-phone">Ghi chú</th>
                    <th class="num report-edit">Thao tác</th>
                </tr>
                </thead>
                <tbody>
                @if ($pnl['petty_cash'] > 0)
                    <tr>
                        <td class="hide-phone">Cả tháng</td>
                        <td class="hide-phone">Chi phí nhỏ</td>
                        <td><div style="font-weight:600">Chi phí nhỏ ghi ở Sổ quỹ</div></td>
                        <td class="hide-phone">—</td>
                        <td class="num">{{ \App\Filament\Pages\FinancialReports::money($pnl['petty_cash']) }}</td>
                        <td class="hide-phone">Tự cộng từ Sổ quỹ</td>
                        <td class="report-edit"></td>
                    </tr>
                @endif
                @forelse ($expenses as $expense)
                    <tr>
                        <td class="hide-phone">{{ $expense->expense_date?->format('d/m/Y') }}</td>
                        <td class="hide-phone">{{ $expense->category }}</td>
                        <td>
                            <div style="font-weight:600">{{ $expense->description }}</div>
                            <div class="phone-only" style="opacity:.7">
                                {{ collect([$expense->expense_date?->format('d/m/Y'), $expense->category, $expense->branch?->name])->filter()->implode(' · ') }}
                            </div>
                        </td>
                        <td class="hide-phone">{{ $expense->branch?->name ?? '—' }}</td>
                        <td class="num">{{ \App\Filament\Pages\FinancialReports::money((float) $expense->amount) }}</td>
                        <td class="hide-phone">{{ $expense->note ?: '—' }}</td>
                        <td class="num report-edit">
                            <button
                                type="button"
                                class="text-xs font-medium text-danger-600 hover:underline"
                                wire:click="mountAction('deleteExpense', { id: {{ $expense->id }} })"
                            >
                                Xóa
                            </button>
                        </td>
                    </tr>
                @empty
                    @if ($pnl['petty_cash'] <= 0)
                        <tr><td colspan="7" style="opacity:.65">Chưa có chi phí vận hành nào trong tháng này.</td></tr>
                    @endif
                @endforelse
                </tbody>
                @if ($expenses->isNotEmpty() || $pnl['petty_cash'] > 0)
                    <tfoot>
                    <tr style="font-weight:700">
                        <td class="hide-phone">Tổng ({{ $expenses->count() + ($pnl['petty_cash'] > 0 ? 1 : 0) }})</td>
                        <td class="hide-phone"></td>
                        <td><span class="phone-only">Tổng ({{ $expenses->count() + ($pnl['petty_cash'] > 0 ? 1 : 0) }})</span></td>
                        <td class="hide-phone"></td>
                        <td class="num">{{ \App\Filament\Pages\FinancialReports::money($pnl['operating_expenses']) }}</td>
                        <td class="hide-phone"></td>
                        <td class="report-edit"></td>
                    </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-panels::page>
