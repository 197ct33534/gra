<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\BankTransactionStatus;
use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Enums\EInvoiceStatus;
use App\Enums\InvoicePayer;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\BankTransaction;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\CustomerWalletTransaction;
use App\Models\Invoice;
use App\Support\VietnameseMoney;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Đối soát chuyển khoản: tiền về tài khoản → tìm mã lệnh/hóa đơn trong nội dung → ghi nhận thu tiền.
 *
 * Nội dung VietQR in trên hóa đơn là "TT <mã lệnh>"; ngân hàng hay bỏ dấu gạch/khoảng trắng nên so khớp
 * trên chuỗi đã bỏ hết ký tự đặc biệt.
 */
class BankReconciliationService
{
    public const PROVIDER_SEPAY = 'sepay';

    public const PROVIDER_COUNTER = 'counter';

    public function __construct(
        private readonly WorkOrderService $workOrders,
        private readonly MessagingService $messaging,
        private readonly WalletService $wallet,
    ) {}

    /**
     * Nhận một giao dịch theo định dạng webhook của SePay. Gửi lại cùng mã giao dịch không ghi nhận lần hai.
     *
     * @param  array<string, mixed>  $payload
     */
    public function ingestSepay(array $payload): BankTransaction
    {
        $providerId = (string) ($payload['id'] ?? '');
        $amount = (float) ($payload['transferAmount'] ?? 0);

        if ($providerId === '' || $amount <= 0) {
            throw new DomainException('Thiếu mã giao dịch hoặc số tiền.');
        }

        $existing = BankTransaction::query()->where('provider', self::PROVIDER_SEPAY)->where('provider_id', $providerId)->first();

        if ($existing instanceof BankTransaction) {
            return $existing;
        }

        $incoming = ($payload['transferType'] ?? 'in') === 'in';
        $transaction = BankTransaction::query()->create([
            'provider' => self::PROVIDER_SEPAY,
            'provider_id' => $providerId,
            'bank' => $payload['gateway'] ?? null,
            'account_number' => $payload['accountNumber'] ?? null,
            'amount' => $amount,
            'content' => $payload['content'] ?? ($payload['description'] ?? null),
            'reference_code' => $payload['referenceCode'] ?? null,
            'transacted_at' => $this->parseTime($payload['transactionDate'] ?? null),
            'status' => $incoming ? BankTransactionStatus::Unmatched : BankTransactionStatus::Ignored,
            'note' => $incoming ? null : 'Tiền ra khỏi tài khoản, không đối soát.',
            'payload' => $payload,
        ]);

        if ($incoming) {
            $this->autoMatch($transaction);
        }

        return $transaction->refresh();
    }

    public function autoMatch(BankTransaction $transaction): void
    {
        $candidates = $this->candidateInvoices($transaction);

        if ($candidates->count() === 1) {
            $this->matchToInvoice($transaction, $candidates->first(), automatic: true);

            return;
        }

        $transaction->note = $candidates->isEmpty()
            ? $this->unmatchedNote($transaction)
            : 'Nội dung khớp nhiều hóa đơn: '.$candidates->pluck('invoice_number')->implode(', ');
        $transaction->save();
    }

    /**
     * Hóa đơn khách còn nợ có mã lệnh hoặc số hóa đơn nằm trong nội dung chuyển khoản (ưu tiên mã dài nhất).
     *
     * @return Collection<int, Invoice>
     */
    public function candidateInvoices(BankTransaction $transaction): Collection
    {
        return $this->invoicesNamedIn($transaction, Invoice::query()->outstanding());
    }

    /**
     * Không còn hóa đơn nợ nào khớp: phân biệt "không có mã" với "có mã nhưng quầy đã thu đủ", để thu ngân không gán nhầm cho khách khác.
     */
    private function unmatchedNote(BankTransaction $transaction): string
    {
        $paid = $this->invoicesNamedIn($transaction, Invoice::query()->where('payment_status', PaymentStatus::Paid)->latest('id')->limit(500))->first();

        if (! $paid instanceof Invoice) {
            return 'Không thấy mã lệnh/hóa đơn còn nợ trong nội dung chuyển khoản.';
        }

        return $this->hasSameCounterPayment($paid, $transaction)
            ? $this->duplicateNote($paid)
            : 'Hóa đơn '.$paid->invoice_number.' trong nội dung đã thu đủ. Đối chiếu sao kê: trùng thì Bỏ qua, khách chuyển thêm thì nạp vào ví khách.';
    }

    private function hasSameCounterPayment(Invoice $invoice, BankTransaction $transaction): bool
    {
        return BankTransaction::query()
            ->where('invoice_id', $invoice->id)
            ->where('provider', self::PROVIDER_COUNTER)
            ->where('status', BankTransactionStatus::Matched)
            ->where('amount', $transaction->amount)
            ->lockForUpdate()
            ->exists();
    }

    private function duplicateNote(Invoice $invoice): string
    {
        return 'Có khoản thu cùng số tiền tại quầy cho '.$invoice->invoice_number
            .'. Đối chiếu sao kê trước khi gán. Nếu trùng, chọn Bỏ qua.';
    }

    /**
     * @param  Builder<Invoice>  $invoices
     * @return Collection<int, Invoice>
     */
    private function invoicesNamedIn(BankTransaction $transaction, Builder $invoices): Collection
    {
        $content = self::clean($transaction->content);

        if ($content === '') {
            return collect();
        }

        $matches = $invoices
            ->forPayer(InvoicePayer::Customer)
            ->with('workOrder')
            ->get()
            ->map(function (Invoice $invoice) use ($content): ?array {
                $keys = array_filter([self::clean($invoice->workOrder?->code), self::clean($invoice->invoice_number)]);
                $hits = array_filter($keys, fn (string $key): bool => strlen($key) >= 6 && str_contains($content, $key));

                return $hits === [] ? null : ['invoice' => $invoice, 'length' => max(array_map('strlen', $hits))];
            })
            ->filter();

        if ($matches->isEmpty()) {
            return collect();
        }

        $longest = $matches->max('length');

        return $matches->where('length', $longest)->pluck('invoice')->values();
    }

    /**
     * Chốt giao dịch, thu công nợ và cộng tiền thừa vào ví trong cùng một giao dịch DB.
     */
    public function matchToInvoice(BankTransaction $transaction, Invoice $invoice, ?int $userId = null, bool $automatic = false): BankTransaction
    {
        $result = DB::transaction(function () use ($transaction, $invoice, $automatic, $userId): array {
            $locked = BankTransaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== BankTransactionStatus::Unmatched) {
                throw new DomainException('Giao dịch này đã được xử lý.');
            }

            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->isInsurancePayer()) {
                throw new DomainException('Chỉ đối soát chuyển khoản cho hóa đơn khách hàng.');
            }
            // Hai nguồn không có chung mã giao dịch. Giữ lại để thu ngân xác minh.
            if ($automatic && $this->hasSameCounterPayment($invoice, $locked)) {
                $locked->note = $this->duplicateNote($invoice);
                $locked->save();

                return ['transaction' => $locked, 'applied' => 0];
            }

            $outstanding = $invoice->outstandingAmount();

            if ($outstanding <= 0) {
                throw new DomainException("Hóa đơn {$invoice->invoice_number} đã thu đủ.");
            }

            $applied = min((float) $locked->amount, $outstanding);
            $this->workOrders->recordPayment(
                $invoice,
                $applied,
                'Chuyển khoản '.($locked->bank ?? '').' '.($locked->reference_code ?? $locked->provider_id),
                recordBankTransaction: false,
                method: PaymentMethod::BankTransfer,
                receivedAt: $locked->transacted_at,
            );

            $over = round((float) $locked->amount - $applied, 2);
            $locked->note = null;
            if ($over > 0) {
                $customer = $invoice->workOrder?->customer;
                if ($customer === null) {
                    throw new DomainException('Không xác định được khách hàng để cộng tiền thừa vào ví.');
                }

                $this->wallet->deposit(
                    $customer,
                    $over,
                    "Chuyển thừa HĐ {$invoice->invoice_number}, giao dịch ngân hàng #{$locked->id}",
                    $userId,
                    $invoice->id,
                );
                $locked->note = 'Khách chuyển thừa '.VietnameseMoney::format($over).' — đã cộng vào ví khách hàng.';
            }
            $locked->status = BankTransactionStatus::Matched;
            $locked->invoice_id = $invoice->id;
            $locked->matched_amount = $applied;
            $locked->save();

            return ['transaction' => $locked, 'applied' => $applied];
        });

        if ($result['applied'] > 0) {
            $this->messaging->queuePaymentReceipt($invoice->refresh(), $result['applied']);
        }

        return $result['transaction'];
    }

    /**
     * Gỡ một khoản gán nhầm: hóa đơn nợ lại như trước, phần chuyển thừa rút khỏi ví, giao dịch về "Chưa gán".
     */
    public function unmatch(BankTransaction $transaction, string $reason, int $userId): BankTransaction
    {
        if (blank($reason)) {
            throw new DomainException('Cần nhập lý do gỡ.');
        }

        return DB::transaction(function () use ($transaction, $reason, $userId): BankTransaction {
            $locked = BankTransaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== BankTransactionStatus::Matched || $locked->invoice_id === null) {
                throw new DomainException('Giao dịch này không còn gán vào hóa đơn nào.');
            }

            if ($locked->provider !== self::PROVIDER_SEPAY) {
                throw new DomainException('Khoản này do quầy ghi khi thu tiền, không phải ngân hàng báo về. Muốn trả lại, dùng Điều chỉnh giảm / hoàn tiền ở hóa đơn.');
            }

            $invoice = Invoice::query()->whereKey($locked->invoice_id)->lockForUpdate()->with('workOrder.customer', 'workOrder.vehicle')->firstOrFail();
            $applied = (float) $locked->matched_amount;

            if ($invoice->einvoice_status === EInvoiceStatus::Issued) {
                throw new DomainException('Hóa đơn '.$invoice->invoice_number.' đã xuất hóa đơn điện tử. Hủy hóa đơn điện tử trước rồi gỡ.');
            }

            if ($applied - (float) $invoice->paid_amount > 0.001) {
                throw new DomainException('Hóa đơn '.$invoice->invoice_number.' đã hoàn tiền cho khách nên không gỡ được.');
            }

            $over = round((float) $locked->amount - $applied, 2);

            if ($over > 0) {
                $this->takeOverpaymentBack($locked, $invoice, $over, $userId);
            }

            $invoice->paid_amount = round((float) $invoice->paid_amount - $applied, 2);
            // Gỡ khỏi đúng ngày tiền về, để doanh thu ngày đó hết bị cộng nhầm.
            $invoice->receivedAt = $locked->transacted_at;
            $invoice->syncPaymentStatus();
            $line = now()->timezone((string) config('garage.timezone'))->format('d/m/Y').' — gỡ chuyển khoản '.VietnameseMoney::format($applied).': '.trim($reason);
            $invoice->notes = filled($invoice->notes) ? $invoice->notes."\n".$line : $line;
            $invoice->save();

            $locked->status = BankTransactionStatus::Unmatched;
            $locked->invoice_id = null;
            $locked->matched_amount = 0;
            $locked->note = Str::limit('Đã gỡ khỏi '.$invoice->invoice_number.': '.trim($reason), 250);
            $locked->save();

            // Tin "đã nhận tiền" còn chờ thì đừng gửi cho nhầm khách.
            CustomerMessage::query()
                ->where('invoice_id', $invoice->id)
                ->where('type', CustomerMessageType::PaymentReceipt)
                ->where('status', CustomerMessageStatus::Pending)
                ->update(['status' => CustomerMessageStatus::Skipped, 'error' => 'Khoản chuyển khoản đã được gỡ khỏi hóa đơn.']);

            ActivityLogger::log(
                ActivityEvent::BankMatchUndone,
                $invoice,
                'Gỡ chuyển khoản '.VietnameseMoney::format($locked->amount).' khỏi '.$invoice->invoice_number.': '.trim($reason),
                ['reason' => trim($reason), 'bank_transaction_id' => $locked->id, 'amount' => (float) $locked->amount],
            );

            return $locked;
        });
    }

    private function takeOverpaymentBack(BankTransaction $transaction, Invoice $invoice, float $over, int $userId): void
    {
        $deposit = CustomerWalletTransaction::query()
            ->where('invoice_id', $invoice->id)
            ->where('amount', $over)
            ->where('reason', 'like', '%giao dịch ngân hàng #'.$transaction->id)
            ->latest('id')
            ->first();
        $customer = Customer::query()->find($deposit?->customer_id ?? $invoice->workOrder?->customer_id);

        if (! $customer instanceof Customer || $over - (float) $customer->wallet_balance > 0.001) {
            throw new DomainException('Phần chuyển thừa '.VietnameseMoney::format($over).' đã cộng vào ví và khách đã dùng, nên không gỡ được.');
        }

        $this->wallet->takeBack($customer, $over, 'Gỡ chuyển khoản gán nhầm, giao dịch ngân hàng #'.$transaction->id, $userId, $invoice->id);
    }

    public function ignore(BankTransaction $transaction, ?string $reason = null): void
    {
        $this->changeStatus($transaction, BankTransactionStatus::Unmatched, BankTransactionStatus::Ignored, filled($reason) ? $reason : 'Không phải tiền sửa xe.');
    }

    /**
     * Lấy lại khoản bấm nhầm "Bỏ qua". Tiền ra khỏi tài khoản thì không đối soát nên không lấy lại.
     */
    public function restore(BankTransaction $transaction): void
    {
        if ($transaction->isOutgoing()) {
            throw new DomainException('Tiền ra khỏi tài khoản, không đối soát với hóa đơn.');
        }

        $this->changeStatus($transaction, BankTransactionStatus::Ignored, BankTransactionStatus::Unmatched, Str::limit('Lấy lại để gán. Lý do bỏ qua trước đó: '.$transaction->note, 250));
    }

    private function changeStatus(BankTransaction $transaction, BankTransactionStatus $from, BankTransactionStatus $to, string $note): void
    {
        DB::transaction(function () use ($transaction, $from, $to, $note): void {
            $locked = BankTransaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== $from) {
                throw new DomainException('Giao dịch này đã được xử lý.');
            }

            $locked->status = $to;
            $locked->note = $note;
            $locked->save();
        });

        $transaction->refresh();
    }

    /**
     * Payload giả lập đúng định dạng SePay, để chạy thử khi chưa nối ngân hàng.
     *
     * @return array<string, mixed>
     */
    public static function fakeSepayPayload(float $amount, string $content): array
    {
        return [
            'id' => 'sim-'.Str::lower(Str::random(10)),
            'gateway' => 'GiaLap',
            'transactionDate' => now((string) config('garage.timezone'))->format('Y-m-d H:i:s'),
            'accountNumber' => (string) config('garage.account_no'),
            'content' => $content,
            'transferType' => 'in',
            'transferAmount' => $amount,
            'referenceCode' => 'SIM'.Str::upper(Str::random(6)),
        ];
    }

    public static function clean(?string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $value)) ?? '';
    }

    private function parseTime(mixed $value): Carbon
    {
        try {
            return is_string($value) && $value !== ''
                ? Carbon::parse($value, (string) config('garage.timezone'))->utc()
                : now();
        } catch (Throwable) {
            return now();
        }
    }
}
