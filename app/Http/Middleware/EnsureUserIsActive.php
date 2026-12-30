<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nhân viên vừa được ghi nghỉ việc: máy còn đăng nhập của người đó bị đăng xuất ngay ở lần bấm kế tiếp.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->hasSession() ? Auth::user() : null;

        if (! $user instanceof User || $user->is_active !== false) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Livewire không theo được chuyển trang: báo hết phiên để màn hình tự hỏi tải lại.
        abort_if($request->hasHeader('X-Livewire'), 419);

        return redirect()->route('filament.admin.auth.login');
    }
}
