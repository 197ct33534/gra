<?php

use App\Support\VietnameseMoney;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LABELS = ['cash' => 'Tiền mặt', 'bank_transfer' => 'Chuyển khoản', 'card' => 'Thẻ', 'insurance' => 'Bảo hiểm'];

    public function up(): void
    {
        Schema::table('credit_notes', function (Blueprint $table) {
            $table->string('refund_method', 20)->nullable()->after('amount');
        });

        $this->backfill();
    }

    /**
     * Phiếu cũ không lưu cách trả tiền, chỉ có trong ghi chú hóa đơn. Không chắc thì để trống, không đoán.
     */
    public function backfill(): void
    {
        $slips = DB::table('credit_notes')
            ->join('invoices', 'invoices.id', '=', 'credit_notes.invoice_id')
            ->whereNull('credit_notes.refund_method')
            ->get(['credit_notes.id', 'credit_notes.amount', 'credit_notes.reason', 'invoices.notes']);

        foreach ($slips as $slip) {
            $methods = array_keys(array_filter(
                self::LABELS,
                fn (string $label): bool => str_contains((string) $slip->notes, 'Credit note: -'.VietnameseMoney::format($slip->amount).' ('.$label.') — '.$slip->reason),
            ));

            if (count($methods) === 1) {
                DB::table('credit_notes')->where('id', $slip->id)->update(['refund_method' => $methods[0]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropColumn('refund_method');
        });
    }
};
