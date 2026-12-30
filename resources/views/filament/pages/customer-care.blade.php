<x-filament-panels::page>
    @php
        $due = $this->getDueVehicles();
        $counts = $this->getMessageCounts();
        $messages = $this->getMessages();
        $timezone = (string) config('garage.timezone');
    @endphp

    <style>
        .cc-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .cc-table th { text-align: left; font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--gv-line); white-space: nowrap; }
        .cc-table td { padding: 8px 10px; border-bottom: 1px solid var(--gv-line); vertical-align: top; }
        .cc-wrap { overflow-x: auto; }
        .cc-muted { color: var(--gv-muted); font-size: 12px; }
        .cc-plate { font-weight: 800; letter-spacing: .5px; }
        .cc-body { max-width: 520px; white-space: normal; }
        .cc-toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; margin-bottom: 12px; }
        .cc-tabs { display: flex; flex-wrap: wrap; gap: 6px; }
        .cc-filters { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .cc-pager { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-top: 12px; flex-wrap: wrap; font-size: 13px; }
    </style>

    <x-filament::section icon="heroicon-o-bell-alert">
        <x-slot name="heading">Xe đến hạn / sắp đến hạn bảo dưỡng ({{ $due->count() }})</x-slot>
        <x-slot name="description">Theo chu kỳ riêng từng xe và số km/ngày ước từ các lần vào xưởng. Không gồm xe đang nằm xưởng.</x-slot>
        <div class="cc-wrap">
            <table class="cc-table">
                <thead>
                    <tr>
                        <th>Xe</th>
                        <th class="hide-phone">Khách</th>
                        <th class="hide-phone">Tình trạng</th>
                        <th class="hide-phone">Dự kiến đến hạn</th>
                        <th class="hide-phone">Lần nhắc gần nhất</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($due as $row)
                        <tr wire:key="due-{{ $row['vehicle']->id }}">
                            <td>
                                <div class="cc-plate">{{ $row['vehicle']->license_plate }}</div>
                                <div class="cc-muted">{{ \App\Models\Vehicle::nameOf($row['vehicle'], false) ?: \App\Services\QuickReceptionService::UNKNOWN }} · {{ number_format($row['vehicle']->current_odo, 0, ',', '.') }} km</div>
                                {{-- Điện thoại: các cột Khách / Tình trạng / Dự kiến bị ẩn nên ghi gọn ở đây. --}}
                                <div class="phone-only">
                                    <span style="color:{{ $row['status'] === 'overdue' ? 'var(--gv-danger)' : 'color-mix(in srgb, var(--gv-warn) 85%, var(--gv-ink))' }};font-weight:600">{{ $row['label'] }}</span>@if ($row['due']) · {{ $row['due'] }}@endif
                                    <br>{{ $row['last_reminder'] ? 'Nhắc gần nhất '.$row['last_reminder']->created_at->timezone($timezone)->format('d/m/Y').': '.$row['last_reminder']->status->getLabel() : 'Chưa nhắc' }}
                                    <br>{{ $row['vehicle']->customer?->name }} · {{ $row['vehicle']->customer?->phone }}@if ($row['vehicle']->customer?->reminder_opt_out) · không nhận tin @elseif (! $row['vehicle']->customer?->messaging_opt_in) · chưa đồng ý nhận tin @endif
                                </div>
                            </td>
                            <td class="hide-phone">
                                {{ $row['vehicle']->customer?->name }}
                                <div class="cc-muted">{{ $row['vehicle']->customer?->phone }}@if ($row['vehicle']->customer?->reminder_opt_out) · không nhận tin @elseif (! $row['vehicle']->customer?->messaging_opt_in) · chưa đồng ý nhận tin @endif</div>
                            </td>
                            <td class="hide-phone">
                                <x-filament::badge :color="$row['status'] === 'overdue' ? 'danger' : 'warning'">
                                    {{ $row['label'] }}
                                </x-filament::badge>
                            </td>
                            <td class="hide-phone">{{ $row['due'] ?? '—' }}</td>
                            <td class="hide-phone">
                                @if ($row['last_reminder'])
                                    {{ $row['last_reminder']->created_at->timezone($timezone)->format('d/m/Y') }}
                                    <div class="cc-muted">{{ $row['last_reminder']->status->getLabel() }}</div>
                                @else
                                    <span class="cc-muted">Chưa nhắc</span>
                                @endif
                            </td>
                            <td>
                                <x-filament::button size="sm" color="gray" icon="heroicon-o-bell" wire:click="queueReminder({{ $row['vehicle']->id }})">
                                    <span class="hide-phone">Tạo tin nhắc</span><span class="phone-only" style="min-width:max-content">Nhắc</span>
                                </x-filament::button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="cc-muted">Chưa có xe nào đến hạn.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-chat-bubble-left-right">
        <x-slot name="heading">Tin nhắn gửi khách ({{ $messages->total() }})</x-slot>
        <x-slot name="description">Toàn bộ hàng đợi và lịch sử tin nhắn: chờ gửi ({{ $counts['pending'] }}), đã gửi ({{ $counts['sent'] }}), lỗi ({{ $counts['failed'] }}), bỏ qua ({{ $counts['skipped'] }}).</x-slot>

        <div class="cc-toolbar">
            <div class="cc-tabs">
                <x-filament::button size="sm" :color="$statusFilter === 'all' ? 'primary' : 'gray'" wire:click="setStatusFilter('all')">
                    Tất cả ({{ $counts['all'] }})
                </x-filament::button>
                <x-filament::button size="sm" :color="$statusFilter === 'pending' ? 'warning' : 'gray'" wire:click="setStatusFilter('pending')">
                    Chờ gửi ({{ $counts['pending'] }})
                </x-filament::button>
                <x-filament::button size="sm" :color="$statusFilter === 'sent' ? 'success' : 'gray'" wire:click="setStatusFilter('sent')">
                    Đã gửi ({{ $counts['sent'] }})
                </x-filament::button>
                <x-filament::button size="sm" :color="$statusFilter === 'failed' ? 'danger' : 'gray'" wire:click="setStatusFilter('failed')">
                    Lỗi ({{ $counts['failed'] }})
                </x-filament::button>
                <x-filament::button size="sm" :color="$statusFilter === 'skipped' ? 'primary' : 'gray'" wire:click="setStatusFilter('skipped')">
                    Bỏ qua ({{ $counts['skipped'] }})
                </x-filament::button>
            </div>

            <div class="cc-filters">
                <x-filament::input.wrapper style="min-width: 180px;">
                    <x-filament::input.select wire:model.live="typeFilter" aria-label="Lọc loại tin">
                        @foreach (\App\Filament\Pages\CustomerCare::typeOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>

                <x-filament::input.wrapper style="min-width: 220px;">
                    <x-filament::input type="search" wire:model.live.debounce.300ms="search" placeholder="Tìm khách, SĐT, biển số…" />
                </x-filament::input.wrapper>
            </div>
        </div>

        <div class="cc-wrap">
            <table class="cc-table">
                <thead>
                    <tr>
                        <th class="hide-phone">Thời gian</th>
                        <th>Khách</th>
                        <th class="hide-phone">Loại</th>
                        <th class="hide-phone">Nội dung</th>
                        <th>Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($messages as $message)
                        @php($displayError = \App\Filament\Pages\CustomerCare::displayError($message->error))
                        <tr wire:key="msg-{{ $message->id }}">
                            <td class="hide-phone">{{ $message->created_at->timezone($timezone)->format('H:i d/m/Y') }}</td>
                            <td>
                                {{ $message->customer?->name }}
                                <div class="cc-muted">
                                    {{ $message->phone }} · {{ strtoupper($message->channel) }}
                                    @if ($message->vehicle)
                                        · {{ $message->vehicle->license_plate }}
                                    @endif
                                </div>
                                {{-- Điện thoại: các cột Thời gian / Loại / Nội dung bị ẩn nên ghi gọn ở đây. --}}
                                <div class="phone-only cc-muted">
                                    {{ $message->created_at->timezone($timezone)->format('H:i d/m/Y') }} · {{ $message->type->getLabel() }}
                                    <div>{{ \App\Filament\Pages\CustomerCare::displayBody($message) }}</div>
                                </div>
                            </td>
                            <td class="hide-phone">{{ $message->type->getLabel() }}</td>
                            <td class="cc-body hide-phone">
                                {{ \App\Filament\Pages\CustomerCare::displayBody($message) }}
                            </td>
                            <td>
                                <x-filament::badge :color="$message->status->getColor()">{{ $message->status->getLabel() }}</x-filament::badge>
                                @if ($displayError)
                                    <div class="cc-muted" style="color:var(--gv-danger)">{{ $displayError }}</div>
                                @endif
                                @if (in_array($message->status, [\App\Enums\CustomerMessageStatus::Failed, \App\Enums\CustomerMessageStatus::Pending], true))
                                    <div style="margin-top:4px">
                                        <x-filament::link tag="button" size="sm" wire:click="retry({{ $message->id }})">
                                            {{ $message->status === \App\Enums\CustomerMessageStatus::Pending ? 'Gửi ngay' : 'Gửi lại' }}
                                        </x-filament::link>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="cc-muted">Không có tin nhắn phù hợp bộ lọc.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($messages->hasPages())
            <div class="cc-pager">
                <span class="cc-muted">Trang {{ $messages->currentPage() }} / {{ $messages->lastPage() }} ({{ $messages->total() }} tin)</span>
                <div style="display:flex;gap:8px">
                    <x-filament::button size="sm" color="gray" :disabled="$messages->onFirstPage()" wire:click="gotoMessagePage({{ $messages->currentPage() - 1 }})">
                        Trước
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" :disabled="! $messages->hasMorePages()" wire:click="gotoMessagePage({{ $messages->currentPage() + 1 }})">
                        Sau
                    </x-filament::button>
                </div>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
