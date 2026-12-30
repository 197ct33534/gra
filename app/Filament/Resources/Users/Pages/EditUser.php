<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    public function getSubheading(): ?string
    {
        /** @var User $user */
        $user = $this->getRecord();

        // Nút Xóa bị ẩn (UserPolicy) thì nói rõ lý do và cách ghi người đã nghỉ.
        return $user->is_active && ! $user->is(User::current()) && $user->hasWorkHistory()
            ? 'Đã có tên trên lệnh, thẻ kho hoặc nhật ký nên không xóa được. Khi người này nghỉ, tắt "Đang làm việc".'
            : null;
    }

    protected function afterSave(): void
    {
        /** @var User $user */
        $user = $this->getRecord();

        // Đổi mật khẩu của chính mình: ghi lại vào phiên, nếu không thao tác sau bị đẩy ra trang đăng nhập.
        if ($user->is(User::current()) && $user->wasChanged('password')) {
            session()->put('password_hash_'.Filament::getAuthGuard(), $user->getAuthPassword());
        }
    }
}
