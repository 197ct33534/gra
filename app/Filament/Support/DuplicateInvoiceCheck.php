<?php

namespace App\Filament\Support;

use App\Models\GoodsReceipt;
use App\Models\User;
use App\Services\PurchasingService;
use App\Support\VietnameseMoney;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Số hóa đơn nhà cung cấp đã nhập rồi: hỏi lại trước khi lưu, vì nhập hai lần là nợ và tồn ghi gấp đôi.
 */
class DuplicateInvoiceCheck
{
    /**
     * @param  Closure  $supplierId  trả về id nhà cung cấp của phiếu đang nhập
     * @param  Closure|null  $purchaseOrderId  đơn mua đang nhận hàng; cùng đơn mua thì một hóa đơn giao nhiều đợt là bình thường
     */
    public static function confirm(Closure $supplierId, ?Closure $purchaseOrderId = null): Checkbox
    {
        $find = fn (Get $get, Checkbox $component): ?GoodsReceipt => app(PurchasingService::class)->duplicateInvoice(
            (int) $component->evaluate($supplierId),
            $get('invoice_no_supplier'),
            $purchaseOrderId === null ? null : (int) $component->evaluate($purchaseOrderId),
        );

        return Checkbox::make('duplicate_confirmed')
            ->label('Đúng, đây là đợt giao khác của cùng hóa đơn')
            ->helperText(fn (Get $get, Checkbox $component): ?string => ($receipt = $find($get, $component)) instanceof GoodsReceipt ? self::message($receipt).' Nhập lại là nợ ghi hai lần.' : null)
            // Gara chọn chặn hẳn thì không có ô này, PurchasingService báo lỗi khi lưu.
            ->visible(fn (Get $get, Checkbox $component): bool => config('garage.policies.duplicate_supplier_invoice') !== 'block' && $find($get, $component) instanceof GoodsReceipt)
            ->accepted()
            ->validationMessages(['accepted' => 'Số hóa đơn này đã nhập rồi. Nếu đúng là đợt giao khác thì tích vào ô này.'])
            ->dehydrated(false)
            ->columnSpanFull();
    }

    public static function message(GoodsReceipt $receipt): string
    {
        return 'Số hóa đơn '.$receipt->invoice_no_supplier.' đã nhập ở phiếu '.$receipt->code.' ngày '
            .$receipt->received_at?->copy()->timezone((string) config('garage.timezone'))->format('d/m/Y')
            .(User::currentCanSeeCosts() ? ' ('.VietnameseMoney::format($receipt->total_amount).')' : '').'.';
    }
}
