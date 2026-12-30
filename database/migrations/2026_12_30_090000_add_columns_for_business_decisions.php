<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cột cho các quyết định trong docs/quyet-dinh-nghiep-vu.md (câu 6, 8, 31, 32, 34).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table): void {
            // Để trống = lệnh lập trước khi có cột này: cố vấn đã tự nhập giảm giá, máy không trừ thêm.
            $table->decimal('contract_discount_percent', 5, 2)->nullable();
            $table->decimal('contract_discount_amount', 15, 2)->nullable();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });

        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
        });

        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('close_reason')->nullable();
        });

        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', fn (Blueprint $table) => $table->dropColumn(['contract_discount_percent', 'contract_discount_amount']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_active'));

        foreach (['credit_notes' => ['voided_by', ['voided_at', 'void_reason']], 'purchase_orders' => ['closed_by', ['closed_at', 'close_reason']], 'goods_receipts' => ['cancelled_by', ['cancelled_at', 'cancel_reason']]] as $name => [$user, $columns]) {
            Schema::table($name, function (Blueprint $table) use ($user, $columns): void {
                $table->dropConstrainedForeignId($user);
                $table->dropColumn($columns);
            });
        }
    }
};
