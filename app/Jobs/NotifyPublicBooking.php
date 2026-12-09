<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NotifyPublicBooking implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public string $code, public string $scheduledTime) {}

    public function handle(): void
    {
        $token = config('services.telegram_booking.token');
        $chatId = config('services.telegram_booking.chat_id');

        if (! $token || ! $chatId) {
            return;
        }

        try {
            $response = Http::timeout(8)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => "Lịch hẹn online {$this->code}\nGiờ mong muốn: {$this->scheduledTime}\n".url('/admin/appointments'),
            ]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new RuntimeException('Không kết nối được Telegram để báo lịch hẹn.');
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException('Telegram từ chối tin báo lịch hẹn (HTTP '.$response->status().').');
        }
    }
}
