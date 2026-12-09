<!doctype html>
<html lang="vi"><head><meta charset="utf-8">
<style>
body {font:12px DejaVu Sans,sans-serif;color:#25201e}
h1 {font-size:22px;color:#a71c2a} h2 {font-size:15px;margin-top:24px}
table {width:100%;border-collapse:collapse} td,th {padding:8px;border-bottom:1px solid #ddd;text-align:left}
td:last-child {text-align:right}
</style></head><body>
<strong>{{ config('garage.name') }}</strong>
<h1>Báo cáo tài chính tháng {{ \Illuminate\Support\Carbon::parse($month.'-01')->format('m/Y') }}</h1>
<p>Ngày xuất {{ $date->format('d/m/Y') }}</p>
<h2>Hoạt động trong tháng</h2><table>
<tr><td>Số xe đã bàn giao</td><td>{{ $report['pnl']['cars'] }}</td></tr>
@foreach (['delivered_revenue' => 'Doanh thu xe đã bàn giao', 'delivered_labor' => 'Tiền công', 'delivered_parts' => 'Tiền phụ tùng', 'delivered_cogs' => 'Giá vốn', 'delivered_gross_profit' => 'Lãi gộp', 'invoice_billed' => 'Giá trị hóa đơn', 'invoice_collected' => 'Đã thu trên hóa đơn trong kỳ'] as $key => $label)
<tr><td>{{ $label }}</td><td>{{ \App\Support\VietnameseMoney::format($report['pnl'][$key]) }}</td></tr>
@endforeach
</table>
<h2>Công nợ tại ngày xuất</h2><table>
@foreach (['aging' => 'Phải thu', 'ap' => 'Phải trả nhà cung cấp'] as $key => $label)
<tr><td>{{ $label }}</td><td>{{ \App\Support\VietnameseMoney::format($report[$key]['total']) }}</td></tr>
@endforeach
</table></body></html>
