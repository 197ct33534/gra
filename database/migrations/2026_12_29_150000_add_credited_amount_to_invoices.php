<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('credited_amount', 15, 2)->default(0)->after('loyalty_discount_amount');
        });

        $this->backfill();
    }

    /**
     * Phiếu hoàn tiền trước đây chỉ giảm số đã thu, làm khách bị ghi còn nợ đúng số vừa được hoàn.
     */
    public function backfill(): void
    {
        $credits = DB::table('credit_notes')
            ->where('status', 'issued')
            ->groupBy('invoice_id')
            ->selectRaw('invoice_id, sum(amount) as total')
            ->pluck('total', 'invoice_id');

        foreach ($credits as $invoiceId => $credited) {
            $invoice = DB::table('invoices')->where('id', $invoiceId)->first(['total_amount', 'loyalty_discount_amount', 'paid_amount']);

            if ($invoice === null) {
                continue;
            }

            $due = round((float) $invoice->total_amount - (float) $invoice->loyalty_discount_amount - (float) $credited, 2);
            $paid = (float) $invoice->paid_amount;

            DB::table('invoices')->where('id', $invoiceId)->update([
                'credited_amount' => $credited,
                'payment_status' => $paid + 0.001 >= $due ? 'paid' : ($paid > 0 ? 'partially_paid' : 'unpaid'),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('credited_amount');
        });
    }
};
