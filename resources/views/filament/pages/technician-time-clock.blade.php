<x-filament-panels::page>
    @php
        $tz = config('garage.timezone');
    @endphp

    <style>
        .tc-card { border: 1px solid var(--gv-line); border-radius: 12px; padding: 14px 16px; margin-bottom: 10px; }
        .tc-open { background: color-mix(in srgb, var(--gv-ok) 8%, transparent); border-color: color-mix(in srgb, var(--gv-ok) 35%, transparent); }
        .tc-row { display: flex; justify-content: space-between; gap: 12px; align-items: center; flex-wrap: wrap; }
        .tc-muted { opacity: .7; font-size: 13px; }
        .tc-code { font-weight: 700; }
        .tc-items { margin-top: 10px; padding-top: 10px; border-top: 1px dashed var(--gv-line); display: flex; flex-direction: column; gap: 6px; }
        .tc-item-row { display: flex; justify-content: space-between; gap: 10px; align-items: center; flex-wrap: wrap; font-size: 13px; }
        .tc-warn { margin-top: 6px; color: #c2570c; font-weight: 700; font-size: 14px; }
        .tc-pending { display: inline-block; border-radius: 6px; padding: 1px 8px; background: #fff1e0; color: #9a3d06; font-size: 12px; font-weight: 700; }
        /* Thợ bấm bằng ngón tay, nhiều khi đeo găng: nút cao từ 44px. */
        .tc-card .fi-btn { min-height: 44px; padding-inline: 16px; }
        .tc-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .tc-table th, .tc-table td { padding: 8px 10px; border-bottom: 1px solid var(--gv-line); text-align: left; }
        .tc-table .num { text-align: right; white-space: nowrap; }
    </style>

    @if (! \App\Models\User::current()->isTechnician())
        @php
            $logs = $this->teamLogs();
            $recentLogs = $logs->whereNotNull('minutes')->sortByDesc('ended_at')->take(20);
            $needsReview = $logs->filter(fn ($log): bool => $log->isPendingReview() || ($log->isOpen() && $log->looksForgotten()));
        @endphp
        @if ($needsReview->isNotEmpty())
            <x-filament::section>
                <x-slot name="heading">Cần duyệt giờ ({{ $needsReview->count() }})</x-slot>
                <p class="tc-muted">Các phiên quên bấm dừng. Chưa duyệt thì chưa tính vào giờ công.</p>
                @foreach ($needsReview as $log)
                    <div class="tc-card" wire:key="review-{{ $log->id }}">
                        <div class="tc-row">
                            <div>
                                <div class="tc-code">{{ $log->technician?->name }}</div>
                                <div class="tc-muted">{{ $log->workOrder?->code }} · {{ $log->workOrder?->vehicle?->license_plate }} · {{ $log->workOrderItem?->service?->name ?? 'Cả lệnh sửa chữa' }}</div>
                                <div>
                                    {{ $log->started_at->timezone($tz)->format('H:i d/m/Y') }} →
                                    @if ($log->ended_at)
                                        {{ $log->ended_at->timezone($tz)->format('H:i d/m/Y') }} ({{ \App\Services\TimeClockService::formatMinutes((int) $log->started_at->diffInMinutes($log->ended_at)) }})
                                    @else
                                        <span class="tc-pending">Vẫn đang chạy, thợ chưa khai</span>
                                    @endif
                                </div>
                                @if ($log->note)<div class="tc-muted">{{ $log->note }}</div>@endif
                            </div>
                            {{ ($this->reviewLogAction)(['log' => $log->id]) }}
                        </div>
                    </div>
                @endforeach
            </x-filament::section>
        @endif
        <x-filament::section>
            <x-slot name="heading">Chấm công toàn xưởng · {{ now($tz)->format('m/Y') }}</x-slot>
            <p class="tc-muted">Tổng giờ theo ngày bắt đầu phiên. Bảng lương tính theo tháng bàn giao xe.</p>
            <div style="overflow-x:auto">
                <table class="tc-table">
                    <thead><tr><th>Kỹ thuật viên</th><th>Phiên đã xong</th><th>Đang làm</th><th class="num">Giờ đã ghi nhận</th></tr></thead>
                    <tbody>
                    @forelse ($logs->groupBy('technician_id') as $group)
                        <tr>
                            <td>{{ $group->first()->technician?->name }}</td>
                            <td>{{ $group->whereNotNull('ended_at')->count() }}</td>
                            <td>{{ $group->firstWhere('ended_at', null)?->workOrder?->code ?? '—' }}</td>
                            <td class="num">{{ \App\Services\TimeClockService::formatMinutes($group->sum('minutes')) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">Chưa có phiên chấm công trong tháng.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @else
    @php
        $open = $this->getOpenLog();
        $orders = $this->getAvailableOrders();
        $recentLogs = $this->getRecentLogs();
        $monthlyMinutes = $this->getMonthlyMinutes();
    @endphp
    @if ($open)
        <div class="tc-card tc-open">
            <div class="tc-row">
                <div>
                    <div class="tc-code">
                        Đang làm: {{ $open->workOrder?->code }}
                        @if ($open->workOrderItem?->service)
                            · {{ $open->workOrderItem->service->name }}
                        @endif
                    </div>
                    <div class="tc-muted">
                        Xe {{ $open->workOrder?->vehicle?->license_plate }} —
                        bắt đầu {{ $open->started_at?->timezone($tz)->format('H:i d/m/Y') }}
                    </div>
                    @if ($open->looksForgotten())
                        <div class="tc-warn">Phiên này đã chạy {{ \App\Services\TimeClockService::formatMinutes((int) $open->started_at->diffInMinutes(now())) }}. Có phải bạn quên bấm dừng?</div>
                    @endif
                </div>
                @if ($open->looksForgotten())
                    {{ $this->declareStopAction }}
                @else
                    <x-filament::button color="danger" wire:click="stopClock" wire:confirm="Dừng chấm công lệnh này?">
                        Dừng chấm công
                    </x-filament::button>
                @endif
            </div>
        </div>
    @else
        <x-filament::section>
            <x-slot name="heading">Chưa có phiên đang chạy</x-slot>
            <p class="tc-muted">
                Chọn lệnh hoặc hạng mục bên dưới để bắt đầu đếm giờ thực tế.
                Tháng này bạn đã chấm công: <strong>{{ \App\Services\TimeClockService::formatMinutes($monthlyMinutes) }}</strong>.
            </p>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Lệnh có thể chấm công</x-slot>
        @forelse ($orders as $order)
            @php($items = $this->clockableItemsFor($order))
            <div class="tc-card">
                <div class="tc-row">
                    <div>
                        <div class="tc-code">{{ $order->code }} — {{ $order->vehicle?->license_plate }}</div>
                        <div class="tc-muted">
                            {{ $order->status->getLabel() }}
                            @if ($order->lift_bay)
                                · {{ $order->lift_bay }}
                            @endif
                            @if ($order->promised_at)
                                · hẹn {{ $order->promised_at->timezone($tz)->format('H:i d/m/Y') }}
                            @endif
                            · {{ $order->vehicle?->customer?->name }}
                        </div>
                    </div>
                    @if (! $open)
                        <x-filament::button wire:click="startClock({{ $order->id }})">
                            Bắt đầu cả lệnh
                        </x-filament::button>
                    @endif
                </div>

                @if ($items->isNotEmpty())
                    <div class="tc-items">
                        @foreach ($items as $item)
                            <div class="tc-item-row">
                                <span>
                                    {{ $item->service?->name ?? 'Dịch vụ #'.$item->item_id }}
                                    @if ($item->actual_minutes)
                                        <span class="tc-muted">· thực tế {{ $item->actual_minutes }} phút</span>
                                    @endif
                                    @unless ($agreed = \App\Services\TimeClockService::customerAgreed($order, $item))
                                        <span class="tc-pending">Phát sinh, chờ khách duyệt</span>
                                    @endunless
                                </span>
                                @if (! $open && $agreed)
                                    <x-filament::button color="gray" wire:click="startClock({{ $order->id }}, {{ $item->id }})">
                                        Chấm hạng mục
                                    </x-filament::button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @empty
            <p class="tc-muted">Không có lệnh đang sửa / đã duyệt để chấm công.</p>
        @endforelse
    </x-filament::section>

    @endif
    <x-filament::section>
        <x-slot name="heading">Lịch sử chấm công gần đây</x-slot>
        <div style="overflow-x:auto">
            <table class="tc-table">
                <thead>
                <tr>
                    <th>Lệnh</th>
                    <th>Hạng mục</th>
                    <th class="hide-phone">Bắt đầu</th>
                    <th class="hide-phone">Kết thúc</th>
                    <th class="num">Thời gian</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($recentLogs as $log)
                    <tr>
                        <td>
                            <span style="font-weight:600">{{ $log->workOrder?->code ?? '—' }}</span>
                            <div class="tc-muted">{{ $log->workOrder?->vehicle?->license_plate }} · {{ $log->technician?->name }}</div>
                        </td>
                        <td>{{ $log->workOrderItem?->service?->name ?? 'Cả lệnh sửa chữa' }}</td>
                        <td class="hide-phone">{{ $log->started_at?->timezone($tz)->format('H:i d/m/Y') }}</td>
                        <td class="hide-phone">{{ $log->ended_at?->timezone($tz)->format('H:i d/m/Y') }}</td>
                        <td class="num">
                            @if ($log->isPendingReview())
                                <span class="tc-pending">Chờ duyệt</span>
                            @else
                                {{ $log->minutes }} phút
                            @endif
                            @unless (\App\Models\User::current()->isTechnician())
                                {{ ($this->reviewLogAction)(['log' => $log->id]) }}
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="tc-muted">Chưa có phiên chấm công nào hoàn tất.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
