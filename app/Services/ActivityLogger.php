<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\Service;
use App\Models\Stocktake;
use App\Models\WarrantyCard;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public static function log(ActivityEvent $event, ?Model $subject, string $description, array $properties = []): ActivityLog
    {
        // Khách tự bấm trên link báo giá, đánh giá: không có người đăng nhập nhưng cũng không phải máy tự làm.
        if (! auth()->check() && request()->routeIs('public.*')) {
            $properties['actor'] = ActivityLog::ACTOR_CUSTOMER;
        }

        return ActivityLog::query()->create([
            'user_id' => auth()->id(),
            'event' => $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'subject_label' => self::label($subject),
            'description' => $description,
            'properties' => $properties === [] ? null : $properties,
        ]);
    }

    private static function label(?Model $subject): ?string
    {
        return match (true) {
            $subject instanceof WorkOrder => $subject->code,
            $subject instanceof Invoice => $subject->einvoice_number
                ? trim((string) $subject->einvoice_series.(string) $subject->einvoice_number)
                : $subject->invoice_number,
            $subject instanceof Part => $subject->sku,
            $subject instanceof Service => $subject->code,
            $subject instanceof PurchaseOrder, $subject instanceof GoodsReceipt, $subject instanceof Stocktake, $subject instanceof WarrantyCard => $subject->code,
            default => null,
        };
    }
}
