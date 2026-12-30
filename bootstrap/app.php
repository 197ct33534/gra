<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ShowDemoGarage;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));
        $middleware->web(append: [EnsureUserIsActive::class, ShowDemoGarage::class]);
        // Phải chạy trước bước kiểm tra đăng nhập, nếu không người đã nghỉ chỉ thấy trang 403.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnsureUserIsActive::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Trang công khai: khách để trang mở quá lâu (419) hoặc bấm quá nhiều lần (429) thì quay lại trang cũ,
        // giữ phần đã điền và báo bằng tiếng Việt, thay cho trang lỗi tiếng Anh của Laravel.
        $exceptions->render(function (HttpException $exception, Request $request) {
            $message = match ($exception->getStatusCode()) {
                419 => 'Trang đã mở quá lâu nên chưa gửi được. Vui lòng bấm gửi lại lần nữa.',
                429 => 'Bạn gửi quá nhiều lần. Vui lòng đợi một phút rồi gửi lại.',
                default => null,
            };

            if ($message === null || ! $request->isMethod('post') || ! $request->routeIs('public.*')) {
                return null;
            }

            return back()->withInput($request->except('_token'))->with('error', $message);
        });
    })->create();
