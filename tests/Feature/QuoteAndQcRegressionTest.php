<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrders\Pages\EditWorkOrder;
use App\Filament\Resources\WorkOrders\Pages\ViewWorkOrder;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkshopBoardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuoteAndQcRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_qc_can_be_invoiced_directly_from_the_order(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $order = WorkOrder::where('code', 'RO-20261019-002')->firstOrFail();
        $this->actingAs($admin);
        app(WorkshopBoardService::class)->move($order, WorkshopBoardService::QC, $admin->id);
        $this->assertSame(WorkOrderStatus::Qc, $order->refresh()->status);

        Livewire::test(ViewWorkOrder::class, ['record' => $order->id])
            ->assertActionVisible('createInvoice')
            ->callAction('createInvoice', [
                'payment_method' => PaymentMethod::Card->value,
                'paid_amount' => $order->final_amount,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(WorkOrderStatus::Completed, $order->refresh()->status);
        $this->assertSame($order->final_amount, $order->invoices()->sole()->paid_amount);
    }

    public function test_edit_preview_updates_before_save_and_matches_saved_total(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $order = WorkOrder::where('code', 'RO-20261019-002')->firstOrFail();
        Livewire::actingAs($admin)->test(EditWorkOrder::class, ['record' => $order->id])
            ->assertSee('1.026.000 đ')
            ->set('data.vat_rate', 10)
            ->assertSee('1.045.000 đ')
            ->set('data.discount_amount', 50000)
            ->assertSee('900.000 đ')
            ->assertSee('990.000 đ')
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSee('990.000 đ');

        $this->assertSame('990000.00', $order->refresh()->final_amount);
    }
}
