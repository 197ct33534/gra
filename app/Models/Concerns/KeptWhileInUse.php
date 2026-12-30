<?php

namespace App\Models\Concerns;

use App\Enums\WorkOrderItemType;
use App\Models\ServicePackageItem;
use App\Models\VehicleRecommendation;
use App\Models\WorkOrderItem;

/**
 * Phụ tùng / dịch vụ đang nằm trong lệnh, gói hoặc khuyến cáo thì không cho xóa.
 * Các bảng đó chỉ ghi item_id, không có khóa ngoại, nên database không tự chặn: xóa là lệnh cũ mất tên hạng mục, gói mất tiền.
 */
trait KeptWhileInUse
{
    public function deleteBlocker(): ?string
    {
        $type = $this->catalogItemType();
        $line = fn (string $model) => $model::query()->where('item_type', $type->value)->where('item_id', $this->getKey());

        $item = $line(WorkOrderItem::class)->with('workOrder')->latest('id')->first();
        if ($item !== null) {
            return "{$this->name} đang có trong lệnh sửa chữa {$item->workOrder?->code} nên phải giữ lại để đối chiếu.";
        }

        $package = $line(ServicePackageItem::class)->with('package')->first();
        if ($package !== null) {
            return "{$this->name} đang có trong gói dịch vụ \"{$package->package?->name}\". Bỏ khỏi gói rồi mới xóa được.";
        }

        return $line(VehicleRecommendation::class)->exists() ? "{$this->name} đang có trong khuyến cáo cho xe của khách." : null;
    }

    abstract protected function catalogItemType(): WorkOrderItemType;
}
