<!doctype html>
<html lang="vi"><head><meta charset="utf-8">
<style>
@@page {size:A4;margin:15mm}
body {font-family:"DejaVu Sans",sans-serif;font-size:12px;color:#25201e}
h1 {font-size:22px;color:#a71c2a} h2 {font-size:15px;margin-top:24px}
table {width:100%;border-collapse:collapse} td,th {padding:8px;border-bottom:1px solid #ddd;text-align:left}
td:last-child,th:last-child {text-align:right}
</style></head><body>
<strong>{{ config('garage.name') }}</strong>
<h1>Báo cáo tuổi nợ và lãi gộp tháng {{ \Illuminate\Support\Carbon::parse($month.'-01')->format('m/Y') }}</h1>
<p>Ngày xuất {{ $date->format('d/m/Y') }}</p>
<h2>Lãi gộp &amp; kết quả tháng (xe đã bàn giao)</h2><table>
<tr><td>Số xe đã bàn giao</td><td>{{ $report['pnl']['cars'] }}</td></tr>
@foreach ([
    'delivered_revenue' => 'Doanh thu xe đã bàn giao (chưa gồm VAT)',
    'delivered_labor' => 'Tiền công',
    'delivered_parts' => 'Tiền phụ tùng',
    'delivered_cogs' => 'Giá vốn',
    'refunded' => 'Đã hoàn lại khách (chưa gồm VAT)',
    'delivered_gross_profit' => 'Lãi gộp (đã trừ tiền hoàn)',
    'payroll_cost' => 'Chi phí lương',
    'operating_expenses' => 'Chi phí vận hành',
    'petty_cash' => '— trong đó chi phí nhỏ ghi ở Sổ quỹ',
    'total_operating_cost' => 'Tổng chi phí lương & vận hành',
    'net_profit' => 'Lợi nhuận ròng ước tính',
    'invoice_billed' => 'Hóa đơn lập trong tháng',
    'invoice_collected' => 'Đã thu trên hóa đơn lập trong tháng',
] as $key => $label)
<tr><td>{{ $label }}</td><td>{{ \App\Support\VietnameseMoney::format($report['pnl'][$key]) }}</td></tr>
@endforeach
</table>
@if (! empty($report['expenses']) && $report['expenses']->isNotEmpty())
<h2>Chi phí vận hành trong tháng</h2><table>
<thead><tr><th>Ngày chi</th><th>Nhóm</th><th>Nội dung</th><th>Số tiền</th></tr></thead>
<tbody>
@foreach ($report['expenses'] as $expense)
<tr>
    <td>{{ $expense->expense_date?->format('d/m/Y') }}</td>
    <td>{{ $expense->category }}</td>
    <td>{{ $expense->description }}</td>
    <td>{{ \App\Support\VietnameseMoney::format((float) $expense->amount) }}</td>
</tr>
@endforeach
</tbody>
</table>
@endif
<h2>Công nợ tại ngày xuất</h2><table>
@foreach (['aging' => 'Phải thu', 'ap' => 'Phải trả nhà cung cấp'] as $key => $label)
<tr><td>{{ $label }}</td><td>{{ \App\Support\VietnameseMoney::format($report[$key]['total']) }}</td></tr>
@endforeach
</table>@foreach (['aging' => 'Phải thu', 'ap' => 'Phải trả'] as $key => $label)
<h2>{{ $label }}</h2>
<table><tr><th>Chứng từ</th><th>Hạn thanh toán</th><th>Quá hạn</th><th>Còn nợ</th></tr>
@foreach ($report[$key]['rows'] as $row)
<tr>
<td>{{ $row['invoice']->invoice_number ?? $row['bill']->bill_number ?? '—' }}</td>
<td>{{ $row['due_date'] ? \Illuminate\Support\Carbon::parse($row['due_date'])->format('d/m/Y') : '—' }}</td>
<td>{{ $row['overdue_days'] === null ? '—' : $row['overdue_days'].' ngày' }}</td>
<td>{{ \App\Support\VietnameseMoney::format($row['outstanding']) }}</td></tr>
@endforeach
</table>
@endforeach
</body></html>
