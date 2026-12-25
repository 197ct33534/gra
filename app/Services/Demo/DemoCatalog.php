<?php

namespace App\Services\Demo;

use App\Enums\CustomerType;
use App\Enums\SupplierPaymentMethod;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\OperatingExpense;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchasingService;
use App\Services\ReorderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class DemoCatalog
{
    private const CARS = [
        ['Toyota', 'Vios'], ['Honda', 'City'], ['Mazda', 'CX-5'], ['Ford', 'Ranger'],
        ['Kia', 'Seltos'], ['Hyundai', 'Accent'], ['Mitsubishi', 'Xpander'],
        ['Suzuki', 'Ertiga'], ['Toyota', 'Innova'], ['Honda', 'CR-V'],
    ];

    // Tên, giá vốn, nhóm hàng. Chỉ nhập/xuất các mã do bản demo tạo.
    private const PARTS = [
        ['Lọc dầu', 95000, 'Hệ thống lọc'],
        ['Má phanh trước', 510000, 'Gầm & Phanh'],
        ['Lọc gió điều hòa', 155000, 'Hệ thống lọc'],
        ['Cao su cân bằng', 185000, 'Gầm & Phanh'],
        ['Ắc quy', 1450000, 'Lốp & Ắc quy'],
        ['Lọc gió động cơ', 145000, 'Hệ thống lọc'],
        ['Càng A trái', 790000, 'Gầm & Phanh'],
        ['Gạt mưa trước', 270000, 'Thân vỏ & Phụ kiện'],
        ['Dây đai phụ', 360000, 'Làm mát & Động cơ'],
        ['Cảm biến ABS', 530000, 'Điện & Đánh lửa'],
        ['Bơm nước', 860000, 'Làm mát & Động cơ'],
        ['Giảm xóc trước', 980000, 'Gầm & Phanh'],
        ['Lọc nhiên liệu', 210000, 'Hệ thống lọc'],
        ['Cao su chân máy', 480000, 'Làm mát & Động cơ'],
        ['Đèn hậu trái', 1210000, 'Thân vỏ & Phụ kiện'],
    ];

    public function __construct(private PurchasingService $purchases, private ReorderService $reorder) {}

    public function staff(): array
    {
        // Không tạo quản trị viên và không thay thông tin đăng nhập của bất kỳ ai.
        $staff = ['admin' => User::where('role', UserRole::Admin)->orderBy('id')->firstOrFail()->id];
        foreach ([
            'sa1' => ['Lê Hoàng', null], 'sa2' => ['Trần Minh', null],
            'tech1' => ['Trần Văn Toàn', 35], 'tech2' => ['Phạm Văn Nam', 30],
            'tech3' => ['Lê Văn Hùng', 30], 'tech4' => ['Đỗ Tuấn', 20],
        ] as $key => [$name, $rate]) {
            $role = $rate === null ? UserRole::ServiceAdvisor : UserRole::Technician;
            $user = User::where('email', $key.'@gara.vn')->where('role', $role)->first();
            $staff[$key] = ($user ?? User::create([
                'name' => $name.' (Demo)', 'email' => $key.'@demo.invalid', 'role' => $role,
                'commission_rate' => $rate, 'branch_id' => Branch::defaultId(),
                'password' => Str::random(48),
            ]))->id;
        }

        return $staff;
    }

    public function create(): array
    {
        $surnames = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Võ', 'Huỳnh', 'Đặng', 'Bùi', 'Đỗ', 'Hoàng', 'Vũ', 'Hồ', 'Phan', 'Dương'];
        $names = ['Minh Anh', 'Quang Huy', 'Hải Yến', 'Hoàng Nam', 'Hữu Lộc', 'Thanh Hà', 'Thúy An', 'Minh Quân', 'Ngọc Bích', 'Đức Anh',
            'Quỳnh Chi', 'Xuân Tùng', 'Nhật Linh', 'Gia Bảo', 'Thành Đạt', 'Bảo Trâm', 'Anh Tuấn', 'Thu Thảo', 'Đình Khang', 'Tấn Phát'];
        foreach ([
            ['BD-5K', 'Bảo dưỡng 5.000 km', 150000, 30],
            ['TH-PHANH', 'Thay má phanh', 200000, 45],
            ['VS-DANGIA', 'Vệ sinh dàn lạnh', 450000, 60],
            ['THAY-ROTUYN', 'Thay cao su cân bằng', 250000, 45],
            ['THAY-AC-QUY', 'Thay ắc quy', 50000, 15],
            ['BD-20K', 'Bảo dưỡng 20.000 km', 350000, 60],
            ['THAY-CANG-A', 'Thay càng A và cân chỉnh lái', 350000, 60],
            ['SCAN-LOI', 'Kiểm tra lỗi động cơ', 150000, 30],
            ['KT-TIENGKEU', 'Kiểm tra tiếng kêu động cơ', 300000, 60],
        ] as [$code, $name, $cost, $minutes]) {
            Service::firstOrCreate(['code' => $code], [
                'name' => $name, 'labor_cost' => $cost, 'standard_time_minutes' => $minutes,
            ]);
        }
        $vehicles = [];
        for ($i = 0; $i < 300; $i++) {
            $customer = Customer::create([
                'name' => $surnames[$i % 14].($i >= 280 ? ' Văn ' : ' ').$names[(intdiv($i, 14) + $i % 14) % 20],
                'phone' => sprintf('000700%04d', $i),
                'customer_type' => CustomerType::Individual,
                'messaging_opt_in' => false, 'reminder_opt_out' => true,
            ]);
            foreach ($i < 50 ? [$i, $i + 300] : [$i] as $index) {
                [$brand, $model] = self::CARS[$index % 10];
                $number = 10000 + ($index * 937 % 89000);
                $vehicles[] = $customer->vehicles()->create([
                    'license_plate' => sprintf('51Z-%03d.%02d', intdiv($number, 100), $number % 100),
                    'brand' => $brand, 'model' => $model, 'year' => 2017 + $index % 7,
                    'current_odo' => 12000 + $index * 1237 % 85000,
                ])->id;
            }
        }

        $categories = [];
        foreach (array_unique(array_column(self::PARTS, 2)) as $name) {
            $categories[$name] = PartCategory::firstOrCreate(['name' => $name])->id;
        }
        $parts = [];
        foreach (self::CARS as $i => [$brand, $model]) {
            foreach (self::PARTS as $j => [$name, $cost, $category]) {
                $price = $cost + $i * 5000;
                $parts[$model][] = Part::create([
                    'branch_id' => Branch::defaultId(), 'category_id' => $categories[$category],
                    'name' => "$name $brand $model", 'sku' => sprintf('DEMO-%02d-%02d', $i, $j),
                    'unit' => 'Bộ', 'cost_price' => $price, 'selling_price' => round($price * 1.45, -3),
                    'stock_quantity' => 0, 'min_stock_alert' => 2, 'shelf_location' => sprintf('K%02d-%02d', $i + 1, $j + 1),
                ])->id;
            }
        }
        $suppliers = [];
        foreach (['Phụ tùng Đông Phương', 'Kho phụ tùng Minh An', 'Phân phối ô tô Nam Việt'] as $i => $name) {
            $suppliers[] = Supplier::create(['name' => $name, 'code' => 'NCC-DEMO-'.$i, 'payment_terms_days' => 30, 'is_active' => true])->id;
        }

        return compact('vehicles', 'parts', 'suppliers');
    }

    public function buy(array $data, int $admin, int $sequence, bool $paid): void
    {
        $supplier = Supplier::findOrFail($data['suppliers'][$sequence % 3]);
        $parts = Part::whereIn('id', array_merge(...array_values($data['parts'])))
            ->orderBy('stock_quantity')->orderBy('id')
            ->when($sequence > 0, fn ($query) => $query->limit(5))->get();
        $lines = $parts->map(fn (Part $part) => [
            'part_id' => $part->id, 'quantity' => $sequence === 0 ? 6 : max(2, 9 - $part->availableQuantity()),
        ])->all();
        $po = $this->reorder->createDraftPurchaseOrder($supplier, $lines, $admin, 'Bổ sung kho xưởng · Demo');
        $receipt = $this->purchases->receiveFromPurchaseOrder(
            $this->purchases->markOrdered($po), $admin, invoiceNo: 'DEMO-'.$po->code, invoiceDate: now()
        );
        if ($paid) {
            $bill = $receipt->bill;
            $this->purchases->recordSupplierPayment($bill, $bill->outstandingAmount(), SupplierPaymentMethod::BankTransfer, $admin);
        }
    }

    public function expense(Carbon $day, int $admin, int $index): void
    {
        [$category, $description, $amount] = [
            ['Mặt bằng', 'Thuê nhà xưởng', 12000000], ['Điện nước', 'Điện ba pha và nước rửa xe', 2200000],
            ['Dụng cụ', 'Găng tay, khẩu trang và giẻ lau', 430000], ['Marketing', 'Quảng cáo dịch vụ bảo dưỡng', 980000],
            ['Khác', 'Thu gom dầu thải', 320000], ['Dụng cụ', 'Dung dịch vệ sinh khoang máy', 720000],
            ['Khác', 'Bảo trì thiết bị xưởng', 1150000], ['Dụng cụ', 'Đầu khẩu và phụ kiện súng hơi', 850000],
        ][$index % 8];
        OperatingExpense::create([
            'branch_id' => Branch::defaultId(), 'expense_date' => $day->toDateString(),
            'category' => $category, 'description' => $description, 'note' => 'Demo',
            'amount' => $amount, 'created_by' => $admin,
        ]);
    }
}
