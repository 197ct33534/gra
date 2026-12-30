<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ngày của từng lần thu tiền (câu 15 trong docs/quyet-dinh-nghiep-vu.md). Trước đây hóa đơn chỉ lưu tổng đã thu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            // Âm = hoàn tiền hoặc gỡ chuyển khoản gán nhầm.
            $table->decimal('amount', 15, 2);
            $table->timestamp('paid_at')->index();
            $table->timestamps();
        });

        $this->backfill();
        $this->reopenWarrantyCards();
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
    }

    /**
     * Dựng lại từ sổ quỹ, sao kê và phiếu hoàn tiền; phần không có dấu vết thì coi như thu lúc lập hóa đơn.
     */
    private function backfill(): void
    {
        DB::table('invoices')->orderBy('id')->each(function (object $invoice): void {
            $rows = [];

            foreach (DB::table('cash_movements')->where('reference_type', 'App\Models\Invoice')->where('reference_id', $invoice->id)->get() as $cash) {
                $rows[] = [$cash->direction === 'in' ? (float) $cash->amount : -(float) $cash->amount, $cash->occurred_at];
            }

            foreach (DB::table('bank_transactions')->where('invoice_id', $invoice->id)->where('status', 'matched')->where('matched_amount', '>', 0)->get() as $transfer) {
                $rows[] = [(float) $transfer->matched_amount, $transfer->transacted_at ?? $transfer->created_at];
            }

            $refunds = DB::table('credit_notes')->where('invoice_id', $invoice->id)->where('status', 'issued')
                ->where(fn ($query) => $query->whereNull('refund_method')->orWhere('refund_method', '!=', 'cash'))
                ->get();

            foreach ($refunds as $refund) {
                $rows[] = [-(float) $refund->amount, $refund->issued_at];
            }

            $rest = round((float) $invoice->paid_amount - array_sum(array_column($rows, 0)), 2);

            if (abs($rest) > 0.001) {
                $rows[] = [$rest, $invoice->created_at];
            }

            foreach ($rows as [$amount, $paidAt]) {
                DB::table('invoice_payments')->insert([
                    'invoice_id' => $invoice->id,
                    'amount' => $amount,
                    'paid_at' => $paidAt ?? $invoice->created_at,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    /**
     * Thẻ đã làm lại xong và giao xe từ trước: khách dùng tiếp tới hết hạn cũ (câu 21).
     */
    private function reopenWarrantyCards(): void
    {
        if (! config('garage.policies.warranty_reusable')) {
            return;
        }

        $open = DB::table('warranty_claims')
            ->join('work_orders', 'work_orders.id', '=', 'warranty_claims.work_order_id')
            ->where('work_orders.status', '!=', 'delivered')
            ->pluck('warranty_claims.warranty_card_id');

        DB::table('warranty_cards')
            ->where('status', 'claimed')
            ->whereIn('id', DB::table('warranty_claims')->select('warranty_card_id'))
            ->whereNotIn('id', $open)
            ->update(['status' => 'active']);
    }
};
