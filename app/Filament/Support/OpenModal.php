<?php

namespace App\Filament\Support;

use Livewire\Component;

final class OpenModal
{
    /**
     * Hộp của thao tác này đang mở trên trang hay không.
     *
     * Dùng trong visible(): dữ liệu vừa bị người khác xử lý thì nút phải ẩn, nhưng nếu hộp đang mở mà ẩn luôn nút
     * thì Filament bỏ qua lần bấm gửi, người dùng không biết là chưa lưu. Giữ lại để thao tác chạy tới đoạn báo lỗi.
     */
    public static function isFilling(Component $livewire, ?string $action): bool
    {
        return $action !== null && collect($livewire->mountedActions ?? [])->contains('name', $action);
    }
}
