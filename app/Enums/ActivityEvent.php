<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ActivityEvent: string implements HasColor, HasLabel
{
    case BelowCatalog = 'below_catalog';
    case PriceChanged = 'price_changed';
    case DiscountChanged = 'discount_changed';
    case ItemDeclined = 'item_declined';
    case ItemDeleted = 'item_deleted';
    case OrderDeleted = 'order_deleted';
    case StatusChanged = 'status_changed';
    case InvoiceIssued = 'invoice_issued';
    case PaymentRecorded = 'payment_recorded';
    case PaymentReduced = 'payment_reduced';
    case InvoiceDeleted = 'invoice_deleted';
    case StockAdjusted = 'stock_adjusted';
    case CatalogPriceChanged = 'catalog_price_changed';
    case GoodsReceived = 'goods_received';
    case GoodsReceiptCancelled = 'goods_receipt_cancelled';
    case StocktakeApplied = 'stocktake_applied';
    case EInvoiceIssued = 'einvoice_issued';
    case EInvoiceCanceled = 'einvoice_canceled';
    case TimeLogReviewed = 'time_log_reviewed';
    case BankMatchUndone = 'bank_match_undone';
    case ExpenseDeleted = 'expense_deleted';

    public function getLabel(): string
    {
        return match ($this) {
            self::BelowCatalog => 'Bán dưới bảng giá',
            self::PriceChanged => 'Sửa đơn giá',
            self::DiscountChanged => 'Đổi giảm giá',
            self::ItemDeclined => 'Khách từ chối hạng mục',
            self::ItemDeleted => 'Xóa hạng mục',
            self::OrderDeleted => 'Xóa lệnh sửa chữa',
            self::StatusChanged => 'Đổi trạng thái lệnh',
            self::InvoiceIssued => 'Lập hóa đơn',
            self::PaymentRecorded => 'Thu tiền',
            self::PaymentReduced => 'Giảm tiền đã thu',
            self::InvoiceDeleted => 'Xóa hóa đơn',
            self::StockAdjusted => 'Chỉnh tồn kho tay',
            self::CatalogPriceChanged => 'Sửa bảng giá',
            self::GoodsReceived => 'Nhập kho từ NCC',
            self::GoodsReceiptCancelled => 'Hủy phiếu nhập kho',
            self::StocktakeApplied => 'Áp dụng phiếu kiểm kê',
            self::EInvoiceIssued => 'Xuất HĐĐT',
            self::EInvoiceCanceled => 'Hủy HĐĐT',
            self::TimeLogReviewed => 'Duyệt / sửa giờ công',
            self::BankMatchUndone => 'Gỡ chuyển khoản khỏi hóa đơn',
            self::ExpenseDeleted => 'Xóa chi phí vận hành',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::BelowCatalog, self::ItemDeleted, self::OrderDeleted, self::InvoiceDeleted, self::StockAdjusted, self::StocktakeApplied, self::EInvoiceCanceled, self::BankMatchUndone, self::PaymentReduced, self::ExpenseDeleted, self::GoodsReceiptCancelled => 'danger',
            self::PriceChanged, self::DiscountChanged, self::CatalogPriceChanged, self::TimeLogReviewed => 'warning',
            self::ItemDeclined => 'purple',
            self::InvoiceIssued, self::PaymentRecorded, self::GoodsReceived, self::EInvoiceIssued => 'success',
            self::StatusChanged => 'gray',
        };
    }

    /**
     * Sự kiện chủ gara cần soi khi nghi thất thoát.
     *
     * @return list<self>
     */
    public static function leakageSignals(): array
    {
        return [self::PriceChanged, self::ItemDeleted, self::OrderDeleted, self::InvoiceDeleted];
    }
}
