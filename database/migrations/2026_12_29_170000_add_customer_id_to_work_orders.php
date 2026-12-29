<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Khách tại lúc tiếp nhận. Xe bán cho người khác thì hóa đơn và công nợ cũ vẫn của chủ cũ.
     */
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('vehicle_id')->constrained('customers')->restrictOnDelete();
        });

        // Trước đây không lưu chủ cũ nên chỉ lấy được chủ xe hiện tại.
        DB::statement('update work_orders set customer_id = (select vehicles.customer_id from vehicles where vehicles.id = work_orders.vehicle_id)');
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
