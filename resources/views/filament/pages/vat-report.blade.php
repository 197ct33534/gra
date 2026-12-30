<x-filament-panels::page>
    <form wire:submit.prevent="applyPeriod" class="report-filter space-y-4">
        {{ $this->form }}

        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:12px">
            <x-filament::button type="submit" color="primary">
                Xem báo cáo
            </x-filament::button>
        </div>
    </form>

    @php
        $report = $this->report();
        $outRows = $report['sections']['Đầu ra']['rows'];
        $inRows = $report['sections']['Đầu vào']['rows'];
        $outVat = (float) $outRows->sum('vat');
        $inVat = (float) $inRows->sum('vat');
    @endphp

    @include('filament.pages.report-actions')

    <style>
        .vat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; }
        .vat-card { border: 1px solid var(--gv-line); border-radius: 10px; padding: 12px 14px; background: var(--gv-panel); }
        .vat-card .lbl { font-size: 12px; opacity: .75; }
        .vat-card .val { font-size: 20px; font-weight: 700; margin-top: 4px; font-variant-numeric: tabular-nums; }
        .vat-card .sub { font-size: 12px; opacity: .7; margin-top: 4px; }
    </style>

    <div class="vat-grid">
        <div class="vat-card">
            <div class="lbl">VAT đầu ra (hóa đơn bán)</div>
            <div class="val">{{ $this->money($outVat) }}</div>
            <div class="sub">Trước thuế: {{ $this->money($outRows->sum('before')) }} · {{ $outRows->count() }} hóa đơn</div>
        </div>
        <div class="vat-card">
            <div class="lbl">VAT đầu vào (hóa đơn NCC)</div>
            <div class="val">{{ $this->money($inVat) }}</div>
            <div class="sub">Trước thuế: {{ $this->money($inRows->sum('before')) }} · {{ $inRows->count() }} hóa đơn</div>
        </div>
        <div class="vat-card">
            <div class="lbl">Chênh lệch tạm tính</div>
            <div class="val" style="color: {{ $report['net'] >= 0 ? 'var(--gv-danger)' : 'color-mix(in srgb, var(--gv-ok) 80%, var(--gv-ink))' }}">
                {{ $this->money($report['net']) }}
            </div>
            <div class="sub">Kỳ {{ $report['period'] }} · nếu đủ điều kiện khấu trừ</div>
        </div>
    </div>

    @if ($report['refunded'] > 0)
        <p style="font-size:14px">Đã hoàn lại khách trong kỳ {{ $this->money($report['refunded']) }}, chưa trừ vào VAT đầu ra. Hỏi kế toán trước khi kê khai.</p>
    @endif

    @foreach ($report['sections'] as $sectionName => $section)
        @php
            $rows = $section['rows'];
            $isOutput = $sectionName === 'Đầu ra';
        @endphp
        <x-filament::section :icon="$isOutput ? 'heroicon-o-arrow-up-right' : 'heroicon-o-arrow-down-left'">
            <x-slot name="heading">VAT {{ mb_strtolower($sectionName) }} ({{ $report['period'] }})</x-slot>
            <x-slot name="description">
                Trước thuế: {{ $this->money($rows->sum('before')) }}
                · VAT: {{ $this->money($rows->sum('vat')) }}
                · Tổng: {{ $this->money($rows->sum('total')) }}
            </x-slot>

            <div class="report-scroll">
                <table class="report-table">
                    <thead>
                        <tr>
                            {{-- Điện thoại (< 768px): chỉ giữ Số HĐ · VAT · Tổng; thông tin khác thu gọn vào dòng phụ. --}}
                            <th>Số HĐ</th>
                            <th class="hide-phone">Ngày</th>
                            <th class="hide-phone">{{ $section['party'] }}</th>
                            <th class="hide-phone">MST</th>
                            <th class="num hide-phone">VAT%</th>
                            <th class="num hide-phone">Trước thuế</th>
                            <th class="num">VAT</th>
                            <th class="num">Tổng</th>
                            <th class="hide-phone">Lý do 0%</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td>
                                    <div style="font-weight:600">{{ $row['code'] ?? '—' }}</div>
                                    <div class="phone-only">
                                        <small>
                                            {{ collect([$row['date'], $row['date_source'], $row['name'], $row['tax'] ? 'MST '.$row['tax'] : null])->filter()->implode(' · ') }}
                                        </small>
                                        @if ($isOutput && $row['rate'] === 0)
                                            <small>{{ $row['reason'] }}</small>
                                            <button
                                                type="button"
                                                class="report-edit text-xs text-primary-600 hover:underline mt-1"
                                                wire:click="mountAction('editReason', { id: {{ $row['id'] }} })"
                                            >
                                                Ghi lý do 0%
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="hide-phone">{{ $row['date'] ?? '—' }}
                                    @if ($isOutput)<small style="display:block">{{ $row['date_source'] }}</small>@endif
                                </td>
                                <td class="hide-phone">{{ $row['name'] ?: '—' }}</td>
                                <td class="hide-phone">{{ $row['tax'] ?: '—' }}</td>
                                <td class="num hide-phone">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                                <td class="num hide-phone">{{ $this->money($row['before']) }}</td>
                                <td class="num">{{ $this->money($row['vat']) }}</td>
                                <td class="num">{{ $this->money($row['total']) }}</td>
                                <td class="hide-phone">
                                    @if ($isOutput && $row['rate'] === 0)
                                        <div>{{ $row['reason'] }}</div>
                                        <button
                                            type="button"
                                            class="report-edit text-xs font-medium text-primary-600 hover:underline mt-1"
                                            wire:click="mountAction('editReason', { id: {{ $row['id'] }} })"
                                        >
                                            Ghi / sửa lý do
                                        </button>
                                    @else
                                        {{ $row['reason'] ?: '—' }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" style="opacity:.65">
                                    {{ $isOutput ? 'Không có hóa đơn trong kỳ.' : 'Không có hóa đơn NCC trong kỳ.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($rows->isNotEmpty())
                        <tfoot>
                            <tr style="font-weight:700">
                                <td>Tổng ({{ $rows->count() }})</td>
                                <td class="hide-phone"></td>
                                <td class="hide-phone"></td>
                                <td class="hide-phone"></td>
                                <td class="num hide-phone"></td>
                                <td class="num hide-phone">{{ $this->money($rows->sum('before')) }}</td>
                                <td class="num">{{ $this->money($rows->sum('vat')) }}</td>
                                <td class="num">{{ $this->money($rows->sum('total')) }}</td>
                                <td class="hide-phone"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </x-filament::section>
    @endforeach

    <x-filament-actions::modals />
</x-filament-panels::page>
