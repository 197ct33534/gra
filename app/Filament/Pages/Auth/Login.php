<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Filament\Auth\Pages\Login as BaseLogin;
use SensitiveParameter;

class Login extends BaseLogin
{
    /**
     * Gõ email chữ hoa hay chữ thường đều được (SQLite so khớp phân biệt hoa thường). Mật khẩu vẫn kiểm tra như cũ.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $credentials = parent::getCredentialsFromFormData($data);
        $typed = trim((string) $credentials['email']);

        // Tài khoản cũ có thể còn lưu chữ hoa: lấy đúng email đã lưu, trùng khít thì ưu tiên.
        $credentials['email'] = User::query()
            ->whereEmailIs($typed)
            ->orderByRaw('case when email = ? then 0 else 1 end', [$typed])
            ->value('email') ?? $typed;

        return $credentials;
    }
}
