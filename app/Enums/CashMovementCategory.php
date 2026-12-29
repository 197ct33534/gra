<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CashMovementCategory: string implements HasLabel
{
    case InvoicePayment = 'invoice_payment';
    case InvoiceRefund = 'invoice_refund';
    case WalletDeposit = 'wallet_deposit';
    case PettyExpense = 'petty_expense';
    case SupplierPayment = 'supplier_payment';
    case Adjustment = 'adjustment';

    public function getLabel(): string
    {
        return match ($this) {
            self::InvoicePayment => 'Thu hóa đơn',
            self::InvoiceRefund => 'Hoàn tiền hóa đơn',
            self::WalletDeposit => 'Khách nạp ví',
            self::PettyExpense => 'Chi phí nhỏ',
            self::SupplierPayment => 'Trả NCC',
            self::Adjustment => 'Điều chỉnh',
        };
    }
}
