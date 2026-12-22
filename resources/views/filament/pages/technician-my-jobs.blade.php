<x-filament-panels::page>
    @php
        $jobs = $this->getJobs();
        $tz = config('garage.timezone');
    @endphp

    <style>
        .mj-card { border: 1px solid var(--gv-line); border-radius: 12px; padding: 14px 16px; margin-bottom: 10px; }
        .mj-row { display: flex; justify-content: space-between; gap: 12px; align-items: center; flex-wrap: wrap; }
        .mj-code { font-weight: 700; font-size: 1.05rem; }
        .mj-muted { color: var(--gv-muted); font-size: 13px; }
        .mj-late { color: var(--gv-danger); font-weight: 700; }
        .mj-bay { display: inline-block; border: 1px solid var(--gv-line); border-radius: 6px; padding: 2px 8px; font-size: 12px; }
    </style>

    @include('filament.partials.workshop-realtime')
    <div wire:poll.60s style="display: none"></div>

    @forelse ($jobs as $order)
        @php($late = $order->promised_at && $order->promised_at->isPast())
        <div class="mj-card">
            <div class="mj-row">
                <div>
                    <div class="mj-code">{{ $order->code }} — {{ $order->vehicle?->license_plate }}</div>
                    <div class="mj-muted">
                        {{ $order->status->getLabel() }}
                        @if($order->lift_bay)
                            · <span class="mj-bay">{{ $order->lift_bay }}</span>
                        @endif
                        @if($order->promised_at)
                            · hẹn
                            <span class="{{ $late ? 'mj-late' : '' }}">
                                {{ $order->promised_at->timezone($tz)->format('H:i d/m/Y') }}
                            </span>
                        @endif
                    </div>
                    <div class="mj-muted">{{ $order->vehicle?->customer?->name }} · {{ \Illuminate\Support\Str::limit($order->customer_request, 80) }}</div>
                </div>
                <x-filament::button tag="a" :href="$this->orderUrl($order)" size="sm">
                    Mở lệnh
                </x-filament::button>
            </div>
            <p class="mj-muted">ODO {{ number_format($order->reception_odo, 0, ',', '.') }} km · {{ $order->lift_bay ?: 'Chưa xếp cầu' }}</p>
            <ul>
                @foreach ($order->items as $item)
                    @if ($item->is_approved && (! auth()->user()->isTechnician() || $item->technician_id == auth()->id()))
                        <li>{{ $item->item_type === \App\Enums\WorkOrderItemType::Part ? $item->part?->name : $item->service?->name }}</li>
                    @endif
                @endforeach
            </ul>
            @if (in_array($order->status, [\App\Enums\WorkOrderStatus::InProgress, \App\Enums\WorkOrderStatus::Qc], true))
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
                    @foreach (['in_progress' => 'Đang sửa', 'waiting_parts' => 'Chờ phụ tùng', 'qc' => 'Kiểm tra chất lượng'] as $column => $label)
                        @if (\App\Services\WorkshopBoardService::columnFor($order) !== $column)
                            <x-filament::button color="gray" size="sm" wire:click="moveJob({{ $order->id }}, '{{ $column }}')" wire:confirm="Chuyển lệnh sang {{ $label }}?">{{ $label }}</x-filament::button>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    @empty
        <x-filament::section>
            <p class="mj-muted">Không có việc đang mở.</p>
        </x-filament::section>
    @endforelse
</x-filament-panels::page>
