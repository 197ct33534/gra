{{-- Tên gara dạng bảng hiệu. Tên dài thu nhỏ và xuống tối đa 2 dòng để không đẩy nút Đặt lịch ra khỏi màn hình. --}}
@php($nameLength = mb_strlen($garage['name']))
<span @class(['wordmark-box', 'is-long' => $nameLength > 16, 'is-longer' => $nameLength > 28])><span>{{ $garage['name'] }}</span></span>
