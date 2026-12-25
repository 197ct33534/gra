<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Demo\GarageActivity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoActivity extends Command
{
    protected $signature = 'garage:demo-activity {--initialize : Khởi tạo trên database dùng thử đã xác nhận}';

    protected $description = 'Bổ sung lịch sử xưởng và xử lý các lịch mẫu đã đến giờ trên bản dùng thử';

    public function handle(GarageActivity $activity): int
    {
        if (config('garage.demo_activity') !== true) {
            $this->error('Chỉ chạy khi GARAGE_DEMO_ACTIVITY=true trên database dùng thử.');

            return self::FAILURE;
        }

        if (config('garage.messaging.driver') !== 'log' || config('garage.einvoice.driver') !== 'log'
            || filled(config('garage.webhooks.delivered_url'))) {
            $this->error('Bản demo cần tắt webhook bàn giao và dùng driver log cho tin nhắn, hóa đơn điện tử.');

            return self::FAILURE;
        }

        if (! $this->option('initialize') && ! DB::table('demo_activity_state')->whereNotNull('last_day')->exists()) {
            $this->error('Cần chạy với --initialize một lần sau khi xác nhận đúng database demo.');

            return self::FAILURE;
        }
        if (! User::where('role', UserRole::Admin)->exists()) {
            $this->error('Không tìm thấy tài khoản quản trị. Kiểm tra lại database demo.');

            return self::FAILURE;
        }

        // Không phát hàng trăm sự kiện làm mới bảng điều phối khi dựng lịch sử.
        $broadcast = config('broadcasting.default');
        try {
            config(['broadcasting.default' => 'null']);
            $first = $activity->run();
        } finally {
            config(['broadcasting.default' => $broadcast]);
        }
        $this->info($first ? 'Đã bổ sung lịch sử và hoạt động demo.' : 'Đã kiểm tra và cập nhật các lượt demo đến hạn.');

        return self::SUCCESS;
    }
}
