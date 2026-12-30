<?php

namespace App\Services;

use App\Enums\CashMovementCategory;
use App\Enums\CashMovementDirection;
use App\Enums\CashSessionStatus;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerWalletTransaction;
use App\Models\Invoice;
use App\Models\SupplierPayment;
use App\Support\VietnameseMoney;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CashService
{
    public function currentOpenSession(): ?CashSession
    {
        return CashSession::query()->open()->latest('id')->first();
    }

    public function requireOpenSession(): CashSession
    {
        $session = $this->currentOpenSession();

        if (! $session instanceof CashSession) {
            throw new DomainException('Chưa mở ca quỹ tiền mặt. Vào Thu ngân → Sổ quỹ để mở ca.');
        }

        return $session;
    }

    /**
     * Tiền ca gần nhất đã đếm lúc đóng, để đối chiếu khi mở ca mới.
     */
    public function lastCounted(): ?CashSession
    {
        return config('garage.policies.check_opening_cash')
            ? CashSession::query()->where('status', CashSessionStatus::Closed)->whereNotNull('closing_counted')->latest('closed_at')->latest('id')->first()
            : null;
    }

    public function openSession(int $userId, int|float|string $openingBalance, ?string $note = null): CashSession
    {
        return DB::transaction(function () use ($userId, $openingBalance, $note): CashSession {
            $existing = CashSession::query()->open()->lockForUpdate()->first();

            if ($existing instanceof CashSession) {
                throw new DomainException('Đang có ca quỹ mở (từ '.$existing->opened_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i').'). Hãy đóng ca trước.');
            }

            $balance = round((float) $openingBalance, 2);

            if ($balance < 0) {
                throw new DomainException('Số dư đầu ca không được âm.');
            }

            return CashSession::query()->create([
                'opened_at' => now(),
                'opened_by' => $userId,
                'opening_balance' => $balance,
                'status' => CashSessionStatus::Open,
                'note' => filled($note) ? $note : null,
            ]);
        });
    }

    public function closeSession(CashSession $session, int $userId, int|float|string $closingCounted, ?string $note = null): CashSession
    {
        return DB::transaction(function () use ($session, $userId, $closingCounted, $note): CashSession {
            /** @var CashSession $locked */
            $locked = CashSession::query()->whereKey($session->id)->lockForUpdate()->with('movements')->firstOrFail();

            if ($locked->status !== CashSessionStatus::Open) {
                throw new DomainException('Ca đã đóng.');
            }

            $counted = round((float) $closingCounted, 2);

            if ($counted < 0) {
                throw new DomainException('Tiền đếm thực tế không được âm.');
            }

            $expected = $locked->computedExpectedBalance();

            $locked->closing_counted = $counted;
            $locked->expected_balance = $expected;
            $locked->difference = round($counted - $expected, 2);
            $locked->closed_at = now();
            $locked->closed_by = $userId;
            $locked->status = CashSessionStatus::Closed;

            if (filled($note)) {
                $locked->note = trim(($locked->note ? $locked->note."\n" : '').'Đóng ca: '.$note);
            }

            $locked->save();

            return $locked;
        });
    }

    public function recordMovement(
        CashSession $session,
        CashMovementDirection $direction,
        int|float|string $amount,
        CashMovementCategory $category,
        int $userId,
        ?Model $reference = null,
        ?string $note = null,
    ): CashMovement {
        $value = round((float) $amount, 2);

        if ($value <= 0) {
            throw new DomainException('Số tiền quỹ phải lớn hơn 0.');
        }

        return DB::transaction(function () use ($session, $direction, $value, $category, $userId, $reference, $note): CashMovement {
            /** @var CashSession $locked */
            $locked = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CashSessionStatus::Open) {
                throw new DomainException('Không ghi quỹ trên ca đã đóng.');
            }

            // Khoản đã ghi không sửa được, nên chặn từ đầu nếu gõ quá số tiền đang có.
            if ($direction === CashMovementDirection::Out && $value - $locked->computedExpectedBalance() > 0.001) {
                throw new DomainException('Trong két chỉ còn '.VietnameseMoney::format($locked->computedExpectedBalance()).', không chi được '.VietnameseMoney::format($value).'.');
            }

            return CashMovement::query()->create([
                'cash_session_id' => $locked->id,
                'direction' => $direction,
                'amount' => $value,
                'category' => $category,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'occurred_at' => now(),
                'created_by' => $userId,
                'note' => filled($note) ? $note : null,
            ]);
        });
    }

    /**
     * Ghi thu tiền mặt vào ca đang mở (bắt buộc có ca).
     */
    public function recordInvoiceCashPayment(Invoice $invoice, float $amount, int $userId): CashMovement
    {
        $session = $this->requireOpenSession();

        return $this->recordMovement(
            $session,
            CashMovementDirection::In,
            $amount,
            CashMovementCategory::InvoicePayment,
            $userId,
            $invoice,
            'Thu HĐ '.$invoice->invoice_number.' — '.VietnameseMoney::format($amount),
        );
    }

    /**
     * Trả lại tiền mặt cho khách: chi ra từ ca đang mở, để cuối ngày két khớp.
     */
    public function recordInvoiceCashRefund(Invoice $invoice, float $amount, int $userId): CashMovement
    {
        return $this->recordMovement(
            $this->requireOpenSession(),
            CashMovementDirection::Out,
            $amount,
            CashMovementCategory::InvoiceRefund,
            $userId,
            $invoice,
            'Hoàn tiền HĐ '.$invoice->invoice_number.' — '.VietnameseMoney::format($amount),
        );
    }

    /**
     * Khách đưa tiền mặt nạp ví: thu vào ca đang mở.
     */
    public function recordWalletCashDeposit(CustomerWalletTransaction $deposit, Customer $customer, int $userId): ?CashMovement
    {
        if (! config('garage.cash.require_open_session_for_cash', true)) {
            return null;
        }

        return $this->recordMovement(
            $this->requireOpenSession(),
            CashMovementDirection::In,
            (float) $deposit->amount,
            CashMovementCategory::WalletDeposit,
            $userId,
            $deposit,
            'Nạp ví khách '.$customer->name,
        );
    }

    /**
     * Trả nhà cung cấp bằng tiền mặt: chi ra từ ca đang mở.
     * Khoản đã trả từ trước lúc mở ca (ghi bổ sung) không nằm trong két hiện tại nên không trừ, trả về null.
     */
    public function recordSupplierCashPayment(SupplierPayment $payment, int $userId): ?CashMovement
    {
        if (! config('garage.cash.require_open_session_for_cash', true)) {
            return null;
        }

        $session = $this->requireOpenSession();

        if ($payment->paid_at?->lt($session->opened_at->copy()->startOfMinute())) {
            return null;
        }

        return $this->recordMovement(
            $session,
            CashMovementDirection::Out,
            (float) $payment->amount,
            CashMovementCategory::SupplierPayment,
            $userId,
            $payment,
            'Trả NCC '.$payment->bill?->supplier?->name.' — '.(filled($payment->bill?->bill_number)
                ? 'HĐ '.$payment->bill->bill_number
                : $payment->bill?->goodsReceipt?->code),
        );
    }
}
